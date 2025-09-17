<?php

/*
 * Copyright (C) 2017 Maarch
 *
 * This file is part of bundle recordsManagement.
 *
 * Bundle recordsManagement is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle recordsManagement is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle recordsManagement.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace bundle\recordsManagement\Controller;

/**
 * Trait for archives compliance
 */
trait archiveComplianceTrait
{
    //Params
    private $limit;
    private $delayDate;


    /**
     * Check the integrity of archives by a process of sampling
     * @param string $serviceLevelReference The service level reference
     * @return boolean
     *
     * @throws \Exception
     */
    public function sampling($serviceLevelReference = null)
    {
        $currentOrganization = \laabs::getToken("ORGANIZATION");

        if (!$currentOrganization) {
            throw \laabs::newException("recordsManagement/logException", "An organization is required to check an archive integrity");
        }

        if (!empty($serviceLevelReference)) {
            $serviceLevels = [];
            $serviceLevels[] = $this->serviceLevelController->getByReference($serviceLevelReference);
        } else {
            $serviceLevels = $this->serviceLevelController->index();
        }

        $queryPart = [];
        $queryPart["status"] = "status!='error' AND status!='disposed'";
        $queryPart["parentArchiveId"] = "parentArchiveId=null";

        $totalNbArchivesToCheck = 0;
        $totalNbArchivesInSample = 0;
        $totalArchivesChecked = 0;

        foreach ($serviceLevels as $serviceLevel) {
            if (($serviceLevel->samplingFrequency <= 0) || ($serviceLevel->samplingRate <= 0)) {
                continue;
            }

            $eventInfo = [];
            $eventInfo['startDatetime'] = \laabs::newTimestamp();

            $events = $this->lifeCycleJournalController->getObjectEvents($serviceLevel->serviceLevelId, 'recordsManagement/serviceLevel', 'recordsManagement/periodicIntegrityCheck');
            $lastEvent = end($events);

            if (!empty($lastEvent)) {
                $diffWithLastEvent = \laabs::newTimestamp()->getTimestamp() - $lastEvent->timestamp->getTimestamp();
                $reminder = $lastEvent->nbArchivesToCheck - $lastEvent->archivesChecked;
                if ($reminder < 0) {
                    $reminder = 0;
                }
            } else {
                $diffWithLastEvent = 3600 * 24;
                $reminder = 0;
            }

            $queryPart["serviceLevelReference"] = "serviceLevelReference='" . $serviceLevel->reference . "'";
            $nbArchives = $this->sdoFactory->count("recordsManagement/archive", \laabs\implode(" AND ", $queryPart));
            // nb minutes dans journee divisé par fréquence d'échantillonage (nb de fois par jour à passer le sampling)
            $percentage = $diffWithLastEvent / ($serviceLevel->samplingFrequency * 3600 * 24);

            if ($percentage > 1) {
                $percentage = 1;
            }

            $nbArchivesToCheck = ($nbArchives * $percentage) + $reminder ;
            $nbArchivesInSample = $nbArchivesToCheck * ($serviceLevel->samplingRate / 100);

            $nbArchivesToCheck = ceil($nbArchivesToCheck);
            $nbArchivesInSample = ceil($nbArchivesInSample);

            $archives = $this->sdoFactory->find(
                className: "recordsManagement/archive",
                queryString: \laabs\implode(
                    " AND ",
                    $queryPart
                ),
                queryParams: [],
                sortingString: "<lastCheckDate, <depositDate",
                offset: null,
                length: $nbArchivesToCheck
            );
            shuffle($archives);

            $success = true;
            $archivesChecked = 0;

            if (count($archives) < $nbArchivesInSample) {
                $nbArchivesInSample = count($archives);
            }
            for ($i = 0; $i < $nbArchivesInSample; $i++) {
                $archive = array_pop($archives);
                $success = $this->checkArchiveIntegrity($archive);

                if (!$success) {
                    $logMessage = ["message" => "Error on integrity check"];
                    \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

                    break;
                } else {
                    $archivesChecked++;
                }
            }

            if ($success) {
                for ($i = 0, $count = count($archives); $i < $count; $i++) {
                    $this->setValidatedArchiveWithoutCheck($archives[$i]);
                    $archivesChecked++;
                }
            }

            $eventInfo['endDatetime'] = \laabs::newTimestamp();
            $eventInfo['nbArchivesToCheck'] = $nbArchivesToCheck;
            $eventInfo['nbArchivesInSample'] = $nbArchivesInSample;
            $eventInfo['archivesChecked'] = $archivesChecked;

            $this->lifeCycleJournalController->logEvent(
                'recordsManagement/periodicIntegrityCheck',
                'recordsManagement/serviceLevel',
                $serviceLevel->serviceLevelId,
                $eventInfo,
                $success
            );

            $totalNbArchivesToCheck += $nbArchivesToCheck;
            $totalNbArchivesInSample += $nbArchivesInSample;
            $totalArchivesChecked += $archivesChecked;
        }

        $logMessage = ["message" => "%s archive(s) to check", "variables" => $totalNbArchivesToCheck];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        $logMessage = ["message" => "%s archive(s) in sample", "variables" => $totalNbArchivesInSample];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        $logMessage = ["message" => "%s archive(s) checked", "variables" => $totalArchivesChecked];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        return true;
    }

    /**
     * Set a validated archive with it's children without check
     * @param recordsManagement/archive $archive The archive object
     */
    private function setValidatedArchiveWithoutCheck($archive)
    {
        $archive->lastCheckDate = \laabs::newTimestamp();

        $this->sdoFactory->update($archive);

        $this->logIntegrityCheck($archive, "Without check");

        $children = $this->sdoFactory->find('recordsManagement/archive', "parentArchiveId = '$archive->archiveId' AND status!='error' AND status!='disposed'");

        for ($i = 0, $count = count($children); $i < $count; $i++) {
            $this->setValidatedArchiveWithoutCheck($children[$i]);
        }
    }
    /**
     * Check integrity of one or several archives giving their identifiers
     * @param object  $archiveIds An array of archive identifier or an archive identifier
     * @param bool    $checkRight Check right for originator or archiver. if false, caller MUST control access before or after
     *
     * @return recordsManagement/archive[] Array of archive object
     */
    public function verifyIntegrity($archiveIds, $checkRight = true)
    {
        if (!is_array($archiveIds)) {
            $archiveIds = array($archiveIds);
        }

        $res = array('success' => [], 'error' => []);

        $archives = $this->sdoFactory->find(
            "recordsManagement/archive",
            "archiveId=['" . implode("', '", $archiveIds) . "']"
        );

        foreach ($archives as $archive) {
            if ($this->checkArchiveIntegrity($archive, $checkRight)) {
                $res['success'][] = (string) $archive->archiveId;
            } else {
                $res['error'][] = (string) $archive->archiveId;
            }
        }

        $logMessage = ["message" => "%s archives checked", "variables" => count($archives)];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        $logMessage = ["message" => "%s archives are valid", "variables" => count($res['success'])];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        $logMessage = ["message" => "%s archives are not valid", "variables" => count($res['error'])];
        \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);

        if (count($res['error'])) {
            $logMessage = ["message" => "Invalid archive identifier : %s", "variables" => implode(', ', $res['error'])];
            \laabs::notify(\bundle\audit\AUDIT_ENTRY_OUTPUT, $logMessage);
        }

        return $res;
    }

    /**
     * Verify archives integrity
     * @param archive $archive The archive object
     * @param boolean $checkRight Check right for originator or archiver. if false, caller MUST control access before or after
     *
     * @return bool The result of the integrity check
     */
    protected function checkArchiveIntegrity($archive, $checkRights = true)
    {
        $valid = true;
        $info = 'Checking succeeded';

        $currentOrganization = \laabs::getToken("ORGANIZATION");

        if (!$currentOrganization) {
            throw \laabs::newException(
                "recordsManagement/logException",
                "An organization is required to check an archive integrity"
            );
        }

        if ($checkRights) {
            $this->checkRights($archive, true);
        }

        $errors = $this->checkArchiveResourcesIntegrity($archive);

        // Recusrively check archive objects
        $children = $this->sdoFactory->find('recordsManagement/archive', "parentArchiveId = '$archive->archiveId'");
        if (count($children)) {
            foreach ($children as $child) {
                $valid = $this->checkArchiveIntegrity($child);

                if (!$valid) {
                    $errors[] = "Error on the archive $child->archiveId";
                }
            }
        }

        if (!empty($errors)) {
            $valid = false;
            $info = \laabs\implode(", ", $errors);
        }


        if ($valid && $archive->status == "error") {
            $archive->status = "preserved";
        } elseif (!$valid) {
            $archive->status = "error";
        }

        $archive->lastCheckDate = \laabs::newTimestamp();

        $this->sdoFactory->update($archive);

        $this->logIntegrityCheck($archive, $info, null, $valid);

        return $valid;
    }

    /**
     * Verify archives resources integrity
     * @param archive $archive The archive object
     *
     * @return bool The result of the integrity check
     */
    protected function checkArchiveResourcesIntegrity($archive)
    {
        $archive->digitalResources = $this->getDigitalResources($archive->archiveId, $checkAccess = false);

        $errors = [];
        if (!empty($archive->digitalResources)) {
            foreach ($archive->digitalResources as $digitalResource) {
                try {
                    if ($this->checkResourceIntegrity($digitalResource)) {
                        $this->logIntegrityCheck($archive, "Checking succeeded", $digitalResource, true);
                    } else {
                        $errors[] = "Integrity check failed for resource " . (string) $digitalResource->resId;
                        $this->logIntegrityCheck($archive, "Integrity check failed", $digitalResource, false);
                    }
                } catch (\Exception $e) {
                    $errors[] = $e->getMessage();
                    $this->logIntegrityCheck($archive, $e->getMessage(), $digitalResource, false);
                }

                foreach ($digitalResource->relatedResource as $relatedResource) {
                    try {
                        if ($this->checkResourceIntegrity($archive, $relatedResource)) {
                            $this->logIntegrityCheck($archive, "Checking succeeded", $relatedResource, true);
                        } else {
                            $errors[] = "Integrity check failed for resource " . (string) $relatedResource->resId;
                            $this->logIntegrityCheck($archive, "Integrity check failed", $relatedResource, false);
                        }
                    } catch (\Exception $e) {
                        $errors[] = $e->getMessage();
                        $this->logIntegrityCheck($archive, $e->getMessage(), $relatedResource, false);
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Verify resource integrity
     *
     * @param object $digitalResource   The resource object
     * @param bool   $checkForLastEvent Retrieve Last event in journal instead of creation
     *
     * @return bool The result of the integrity check
     */
    protected function checkResourceIntegrity($digitalResource, $checkForLastEvent = false)
    {
        // Retrieve resource creation event
        $integrityEvents = $this->lifeCycleJournalController->matchEvent(
            (string) $digitalResource->created,
            $digitalResource->resId
        );

        if (!empty($integrityEvents)) {
            $cleanedIntegrityEvents = $this->cleanIntegrityEvents($integrityEvents, $digitalResource);

            // sort cleanedIntegrityEvents by date
            usort($cleanedIntegrityEvents, function ($a, $b) {
                return $a->timestamp->format() <=> $b->timestamp->format();
            });

            $mostRecentIntegrityEvent = end($cleanedIntegrityEvents);
            if ($mostRecentIntegrityEvent && $digitalResource->hash == $mostRecentIntegrityEvent->hash) {
                return true;
            }

            return false;
        }

        // No event found
        return $this->digitalResourceController->verifyResource(
            $digitalResource,
            \bundle\digitalResource\Controller\cluster::MODE_WRITE
        );
    }

    private function cleanIntegrityEvents(array $integrityEvents, $digitalResource): array
    {
        $eventTypesToCheckForIntegrityCheck = [
            'recordsManagement/deposit',
            'recordsManagement/conversion',
            'recordsManagement/depositNewResource',
            'recordsManagement/hashMigration'
        ];
        $cleanedIntegrityEvents = [];
        foreach ($integrityEvents as $integrityEvent) {
            // Keep only deposit or conversion events, that create resources
            if (!in_array($integrityEvent->eventType, $eventTypesToCheckForIntegrityCheck)) {
                continue;
            }

            // Discard events when resId is not current resource identifier (avoid id collisions with other objetcs)
            if (!isset($integrityEvent->resId) || $integrityEvent->resId != $digitalResource->resId) {
                continue;
            }

            $cleanedIntegrityEvents[] = $integrityEvent;
        }

        return $cleanedIntegrityEvents;
    }
}
