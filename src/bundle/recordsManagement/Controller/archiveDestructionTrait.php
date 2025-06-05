<?php

/*
 * Copyright (C) 2015 Maarch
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
 * Trait for archives destruction
 */
trait archiveDestructionTrait
{
    /**
     * Flag for disposal
     *
     * @param array $archiveIds  The archives ids
     * @param string $identifier
     * @param string $comment
     * @param string $format    The message format
     *
     * @return mixed
     * @throws \bundle\recordsManagement\Exception\notDisposableArchiveException
     */
    public function dispose($archiveIds, $identifier = null, $comment = null, $format = null)
    {
        $toDestructArchives = [];
        $toRequestArchives = [];
        $archiveChildrenIds = [];
        foreach ($archiveIds as $archiveId) {
            // Parent archive Id is also returned
            $archiveChildrenIds[$archiveId] = $this->listChildrenArchiveId($archiveId);
        }

        // Remove duplicates, when request made on a content and its ancestor
        foreach ($archiveIds as $i => $archiveId) {
            foreach ($archiveChildrenIds as $archiveParentId => $childrenArchiveIds) {
                // Requested archive id is in the list of another archive children, discard it
                if ($archiveId != $archiveParentId && in_array($archiveId, $childrenArchiveIds)) {
                    unset($archiveChildrenIds[$archiveId]);
                }
            }
        }

        $res = [];
        $res['success'] = [];
        $res['error'] = [];

        // Check rights and disposal rights on children archive units
        foreach ($archiveChildrenIds as $archiveParentId => $childrenArchiveIds) {
            foreach ($childrenArchiveIds as $childrenArchiveId) {               
                // Read all archive units to allow validation
                $childrenArchive = $this->sdoFactory->read('recordsManagement/archive', $childrenArchiveId);                

                $this->checkRights($childrenArchive);
                if ($this->checkDisposalRights($childrenArchive)) {
                    $res['error'][] = $archiveParentId;
                    continue 2;
                } else {
                    $res['success'][] = $archiveParentId;
                }

                $this->listChildrenArchive($childrenArchive, true);
                $toDestructArchives[] = $childrenArchive;

                if ($childrenArchiveId == $archiveParentId) {
                    $toRequestArchives[] = $childrenArchive;
                }
            }
        }
        $archiveList = $this->setStatus($res['success'], 'disposable');

        foreach ($toDestructArchives as $toDestructArchive) {
            $this->logDestructionRequest($toDestructArchive);
        }

        if (isset(\laabs::configuration("medona")['transaction']) && \laabs::configuration("medona")['transaction']) {
            $this->sendDestructionRequest($toRequestArchives, $identifier, $comment, $format);
        }

        return $res;
    }


    /**
     * @param string  $archiveId
     * @param string  $profileReference
     * @param string  $status
     * @param string  $archiveName
     * @param string  $agreementReference
     * @param string  $archiveExpired
     * @param string  $finalDisposition
     * @param string  $originatorOrgRegNumber
     * @param string  $description
     * @param string  $text
     * @param string  $archiverArchiveId
     * @param integer $maxResults
     * @param string  $retentionRuleCode
     * @param string  $originatorOwnerOrgId
     * @param string  $depositStartDate
     * @param string  $depositEndDate
     * @param string  $partialRetentionRule
     * @param string  $depositorOrgRegNumber
     * @param string  $originatorOwnerOrgName
     * @param string  $identifier
     * @param string  $comment
     * @param string  $format
     */
    public function disposeBatch(
        ?string $archiveId = null,
        ?string $profileReference = null,
        ?string $status = null,
        ?string $archiveName = null,
        ?string $agreementReference = null,
        ?string $archiveExpired = null,
        ?string $finalDisposition = null,
        ?string $originatorOrgRegNumber = null,
        ?string $description = null,
        ?string $text = null,
        ?string $archiverArchiveId = null,
        ?int $maxResults = null,
        ?string $retentionRuleCode = null,
        ?string $originatorOwnerOrgId = null,
        ?string $depositStartDate = null,
        ?string $depositEndDate = null,
        ?bool $partialRetentionRule = null,
        ?string $depositorOrgRegNumber = null,
        ?string $originatorOwnerOrgName = null,
        ?string $identifier = null,
        ?string $comment = null,
        ?string $format = null
    ): array {
        $originatorArchiveId = $archiverArchiveId;

        $toDeleteArchives = $this->search(
            $archiveId,
            $profileReference,
            $status,
            $archiveName,
            $agreementReference,
            $archiveExpired,
            $finalDisposition,
            $originatorOrgRegNumber,
            $originatorOwnerOrgId,
            $originatorArchiveId,
            $originatingDate = null,
            $filePlanPosition = null,
            $hasParent = null,
            $description,
            $text,
            $partialRetentionRule,
            $retentionRuleCode,
            $depositStartDate,
            $depositEndDate,
            $originatingStartDate = null,
            $originatingEndDate = null,
            $archiverArchiveId
        );

        $toDeleteArchiveIds = [];
        foreach ($toDeleteArchives as $toDeleteArchive) {
            $toDeleteArchiveIds[] = (string) $toDeleteArchive->archiveId;
        }

        $response = $this->dispose($toDeleteArchiveIds, $identifier, $comment, $format);

        return $response;
    }

    /**
     *
     * Send destruction request
     *
     * @param $archives
     * @param null $identifier
     * @param null $comment
     * @param string $format
     *
     * @return mixed
     * @throws \Exception
     */
    protected function sendDestructionRequest($archives, $identifier = null, $comment = null, $format = null)
    {
        $archiveDestructionRequestController = \laabs::newController("medona/ArchiveDestructionRequest");

        // Créez un tableau associatif pour regrouper les archives par originatorOrgRegNumber
        $archivesByOriginators = [];
        foreach ($archives as $archive) {
            $originatorOrgRegNumber = $archive->originatorOrgRegNumber;
            if (!isset($archivesByOriginators[$originatorOrgRegNumber])) {
                $archivesByOriginators[$originatorOrgRegNumber] = [];
            }

            $archivesByOriginators[$originatorOrgRegNumber][] = $archive;
        }

        $requesterOrg = \laabs::getToken('ORGANIZATION');
        if (!$requesterOrg) {
            throw \laabs::newException('medona/invalidMessageException', "No current organization chosen");
        }
        $requesterOrgRegNumber = $requesterOrg->registrationNumber;

        if (!$identifier) {
            $identifier = "archiveDestructionRequest_" . date("Y-m-d-H-i-s");
        }

        $reference = $identifier;
        $idCount = 0;

        foreach ($archivesByOriginators as $originatorOrgRegNumber => $archives) {
            $recipientOrgRegNumber = $archives[0]->archiverOrgRegNumber;
            if (
                isset(\laabs::configuration("recordsManagement")['destructionRequestSentToOrganizationOwner'])
                && !empty(\laabs::configuration("recordsManagement")['destructionRequestSentToOrganizationOwner'])
                && \laabs::configuration("recordsManagement")['destructionRequestSentToOrganizationOwner']
            ) {
                $ownerOrgs = $this->organizationController->getOrgsByRole('owner');
                $recipientOrgRegNumber = $ownerOrgs[0]->registrationNumber;
            }

            $unique = array(
                'type' => 'ArchiveDestructionRequest',
                'senderOrgRegNumber' => $requesterOrgRegNumber,
                'reference' => $reference,
            );

            $i = 1;
            while ($this->sdoFactory->exists("medona/message", $unique)) {
                $i++;
                $unique['reference'] = $reference = $identifier . '_' . $i;
            }

            $batchSize = null;
            $archivesGroups = [$archives];
            if (
                isset(\laabs::configuration("recordsManagement")['batchSize'])
                && !empty(\laabs::configuration("recordsManagement")['batchSize'])
            ) {
                $batchSize = \laabs::configuration("recordsManagement")['batchSize'];
                $batchSize = intval($batchSize);
                $archivesGroups = array_chunk($archives, $batchSize);
            }

            // Create batchSize number of message
            foreach ($archivesGroups as $archivesSplit) {
                $archiveDestructionRequestController->send(
                    reference: $reference . $i,
                    archives: $archivesSplit,
                    comment: $comment,
                    requesterOrgRegNumber: $requesterOrgRegNumber,
                    recipientOrgRegNumber: $recipientOrgRegNumber,
                    originatorOrgRegNumber: $originatorOrgRegNumber,
                    format: $format
                );
                $idCount++;
            }
        }

        return $archives;
    }

    /**
     * Eliminate archive
     * @param string $archiveId The archive identifier
     *
     * @return bool The result of the operation
     */
    public function eliminate($archiveId)
    {
        $archive = $this->retrieve((string)$archiveId);

        $result = $this->setStatus($archiveId, 'disposed');

        $this->logElimination($archive);

        return $result;
    }

    /**
     * Cancel destruction
     * @param array $archiveIds Array of archive identifier
     *
     * @return bool The result of the operation
     */
    public function cancelDestruction($archiveIds)
    {
        $archiveIdsWithChildren = $archiveIds;
        foreach ($archiveIds as $archiveId) {
            $archiveIdsWithChildren = array_merge($archiveIdsWithChildren, $this->getChildrenArchives($archiveId));
        }

        foreach ($archiveIdsWithChildren as $archiveId) {
            $archive = $this->sdoFactory->read('recordsManagement/archive', $archiveId);
            $this->logDestructionRequestCancel($archive);
        }

        return $this->setStatus($archiveIds, 'preserved');
    }

    /**
     * Delete archive and his related archive
     * @param id $archiveIds The archive identifier or an identifier list
     *
     * @return recordsManagement/archive[] The destroyed archives
     */
    public function destructDisposableArchives()
    {
        $archiveIds = $this->sdoFactory->index('recordsManagement/archive', "archiveId", "status = 'disposable'");
        $this->setStatus($archiveIds, 'disposed');

        $destructResult = $this->destruct($archiveIds);
        $res = [];
        $res['success'] = [];
        $res['error'] = [];

        foreach ($destructResult['success'] as $archive) {
            $res['success'][] = $archive->archiveId;
        }

        foreach ($destructResult['error'] as $key => $error) {
            $res['error'][$key]['archiveId'] = $error['archiveId'];
            $res['error'][$key]['message'] = $error['message'];
        }

        return $res;
    }

    /**
     * Delete archive and his related archive
     * @param id $archiveIds The archive identifier or an identifier list
     *
     * @return recordsManagement/archive[] The destroyed archives
     */
    public function destruct($archiveIds)
    {
        if (!is_array($archiveIds)) {
            $archiveIds = array($archiveIds);
        }

        $archives = $this->verifyIntegrity($archiveIds);
        $destructArchives = [];
        $destructArchives['error'] = $archives['error'];
        $destructArchives['success'] = [];

        foreach ($archives['success'] as $key => $archiveId) {
            $archive = $this->retrieve((string)$archiveId);

            if (
                $archive->status != 'disposed'
                && $archive->status != 'restituted'
                && $archive->status != 'transfered'
            ) {
                $destructArchives['error'][] = $archive;
                continue;
            }

            try {
                $this->destructArchive($archive);

                $destructionResult = true;
            } catch (\Exception $e) {
                $destructionResult = false;
                $destructArchives['error'][$key]['archiveId'] = $archiveId;
                $destructArchives['error'][$key]['message'] = $e->getMessage();
            }

            if ($destructionResult) {
                $this->logDestruction($archive);
                $destructArchives['success'][] = $archive;
            } else {
                $this->logDestruction($archive, $destructionResult, $destructArchives['error'][$key]['message']);
            }
        }

        return $destructArchives;
    }

    /**
     * Destruct an archive
     * @param recordsManagement/archive $archive The archive
     *
     * @return array the destroyed archives identifiers
     **/
    private function destructArchive($archive)
    {
        $destroyedArchiveIds = array();

        // Load agreement, profile and service level
        $this->useReferences($archive, 'destruction');

        $transactionControl = !$this->sdoFactory->inTransaction();

        if ($transactionControl) {
            $this->sdoFactory->beginTransaction();
        }

        try {
            // Delete description
            if ($archive->descriptionClass) {
                $this->currentDescriptionController->delete($archive->archiveId, $this->deleteDescription);
            }

            // Children archives
            $childrenArchives = $this->sdoFactory->readChildren('recordsManagement/archive', $archive);
            if (!empty($childrenArchives)) {
                foreach ($childrenArchives as $archive) {
                    $destroyedArchiveIds = array_merge($this->destructArchive($archive), $destroyedArchiveIds);
                }
            }

            if (empty($archive->digitalResources)) {
                $archive->digitalResources = $this->digitalResourceController->getResourcesByArchiveId($archive->archiveId);
            }

            foreach ($archive->digitalResources as $digitalResource) {
                $this->digitalResourceController->delete($digitalResource->resId);
            }

            if ($this->deleteDescription) {
                // Relationship
                $relationships = $this->sdoFactory->readChildren('recordsManagement/archiveRelationship', $archive);
                foreach ($relationships as $relationship) {
                    $this->sdoFactory->delete($relationship);
                }
                $relationships = $this->sdoFactory->find(
                    'recordsManagement/archiveRelationship',
                    'relatedArchiveId= :relatedArchiveId',
                    ['relatedArchiveId' => $archive->archiveId]
                );
                foreach ($relationships as $relationship) {
                    $this->sdoFactory->delete($relationship);
                }

                $this->sdoFactory->delete($archive);
            }

            $destroyedArchiveIds[] = $archive->archiveId;
        } catch (\Exception $exception) {
            if ($transactionControl) {
                $this->sdoFactory->rollback();
            }
            throw $exception;
        }

        if ($transactionControl) {
            $this->sdoFactory->commit();
        }

        return $destroyedArchiveIds;
    }

    protected function checkChildren($archivesChildren)
    {
        $archiveIds = [];

        foreach ($archivesChildren as $archive) {
            $this->checkDisposalRights($archive, true);

            if ($archive->contents) {
                $archiveChildrenIds = $this->checkChildren($archive->contents);
                $archiveIds = array_merge($archiveIds, $archiveChildrenIds);
            }

            $archiveIds[] = (string) $archive->archiveId;
        }

        return $archiveIds;
    }

    /**
     * @param $archive
     * @param bool $isChild
     * @return array
     * @throws \bundle\recordsManagement\Exception\notDisposableArchiveException
     */
    public function checkDisposalRights($archive, $isChild = false)
    {
        $error = "";

        $this->checkRights($archive);
        $currentDate = \laabs::newTimestamp();

        $beforeError = ($isChild) ? "Children archives : " : "";

        if (isset(\laabs::configuration("recordsManagement")['actionWithoutRetentionRule'])) {
            $actionWithoutRetentionRule = \laabs::configuration("recordsManagement")['actionWithoutRetentionRule'];
        } else {
            $actionWithoutRetentionRule = "preserve";
        }

        if (isset($archive->finalDisposition) && $archive->finalDisposition != "destruction") {
            // throw new \bundle\recordsManagement\Exception\notDisposableArchiveException(
            //     $beforeError."Archive not set for destruction."
            // );
            return new \bundle\recordsManagement\Exception\notDisposableArchiveException(
                $beforeError . "Archive not set for destruction."
            );
        }
        if (isset($archive->disposalDate) && $archive->disposalDate > $currentDate) {
            // throw new \bundle\recordsManagement\Exception\notDisposableArchiveException(
            //     $beforeError."Disposal date not reached."
            // );
            return new \bundle\recordsManagement\Exception\notDisposableArchiveException(
                $beforeError . "Disposal date not reached."
            );
        }

        if ($archive->status === "frozen") {
            // throw new \bundle\recordsManagement\Exception\notDisposableArchiveException(
            //     $beforeError."Archive not set for destruction."
            // );
            return new \bundle\recordsManagement\Exception\notDisposableArchiveException(
                $beforeError . "Archive not set for destruction."
            );
        }

        if (
            (
                !isset($archive->finalDisposition)
                || empty($archive->finalDisposition)
                || empty($archive->disposalDate)
            )
            && $actionWithoutRetentionRule == "preserve"
        ) {
            // throw new \bundle\recordsManagement\Exception\notDisposableArchiveException(
            //     $beforeError."There is a missing management information (date or retention rule)."
            // );
            return new \bundle\recordsManagement\Exception\notDisposableArchiveException(
                $beforeError . "There is a missing management information (date or retention rule)."
            );
        }
    }

    /**
     * remove resources from an archive
     *
     * @param  string   $archiveId Archive Id
     * @param  string[] $resIds    An array of resources id
     *
     * @return array               Array of resId ordered by success and errors
     */
    public function deleteResource($archiveId, $resIds)
    {
        $currentService = \laabs::getToken("ORGANIZATION");
        $archive = $this->sdoFactory->read('recordsManagement/archive', $archiveId);

        $userAccountController = \laabs::newController('auth/userAccount');
        if (
            (
                $currentService->registrationNumber != $archive->archiverOrgRegNumber
                || !$userAccountController->hasPrivilege("archiveManagement/addResource")
            )
            && !in_array("owner", $currentService->orgRoleCodes)
        ) {
            return false;
        }
        $destructResources = [];
        $destructResources['error'] = [];
        $destructResources['success'] = [];

        foreach ($resIds as $resId) {
            $digitalResource = $this->digitalResourceController->info($resId);
            try {
                $this->digitalResourceController->delete($resId);
                $destructResources['success'][] = $resId;
                $this->logDestructionResource($archive, $digitalResource);
            } catch (\Exception $e) {
                $destructResources['error'][] = $resId;
                $this->logDestructionResource($archive, $digitalResource, false);
            }
        }

        if (
            isset(\laabs::configuration("medona")['transaction'])
            && \laabs::configuration("medona")['transaction']
        ) {
            $this->sendModificationNotification([$archive]);
        }

        return $destructResources;
    }
}
