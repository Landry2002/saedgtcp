<?php
/*
 * Copyright (C) 2015 Maarch
 *
 * This file is part of bundle audit.
 *
 * Bundle audit is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle audit is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle audit.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace bundle\audit\Controller;

/**
 * Controller for the audit trail journal
 *
 * @package Audit
 */
class journal
{
    protected $sdoFactory;

    protected $eventController;
    protected $logController;
    protected $archiveController;

    protected $separateInstance;

    /**
     * Constructor
     * @param \dependency\sdo\Factory $sdoFactory
     * @param string                  $separateInstance Read only instance events
     */
    public function __construct(\dependency\sdo\Factory $sdoFactory, $separateInstance = false)
    {
        $this->sdoFactory = $sdoFactory;

        $this->eventController = \laabs::newController('audit/event');
        $this->logController = \laabs::newController('recordsManagement/log');
        $this->archiveController = \laabs::newController('recordsManagement/archive');
            
        $this->separateInstance = $separateInstance;
    }

    public function chainJournal()
    { 
        // Get start date from previous journal or first event ever written
        $previousJournal = $this->logController->getLastJournal('application');
        if ($previousJournal) {
            $previousJournalId = $previousJournal->archiveId;
            $fromDate = $previousJournal->toDate;
        } else {
            $previousJournalId = null;
            $firstEvents = $this->sdoFactory->find('audit/event', null, null, "<eventDate", 0, 1);
            $firstEvent = $firstEvents[0];
            $fromDate = $firstEvent->eventDate;
        }

        // End date is now, will be lowered to start of current second
        $toDate = \laabs::newTimestamp();

        // Get ranges of max 24h
        $dateRanges = $this->getTimeRanges($fromDate, $toDate);

        // Lopp over ranges to create journals
        $startTime = $fromDate;
        foreach ($dateRanges as $endTime) {
            // Event after startTime up to endTime
            $journal = $this->getJournal($startTime, $endTime, $previousJournal);
            $events = $this->eventController->byDate($startTime, $endTime);
            $this->writeJournalFile($journal, $events, $previousJournal);
 
            $previousJournal = $journal;
            $startTime = $endTime;
        }
    }

    protected function getTimeRanges($fromDate, $toDate)
    {
        // If less than 24 hours ellapsed since last journal consider all range up to start of current second
        $diff = $toDate->diff($fromDate);
        if ($diff->d == 0) {
            return [
                \laabs::newTimestamp($toDate->format('Y-m-d\TH:i:s').".000000Z")
            ];
        }

        // If more than 24 hours ellapsed since last journal get ranges for max 24h
        $interval = \laabs::newDuration('PT24H');
        $eod = "T23:59:59.999999Z";
        $sod = "T00:00:00.000000Z";
        $sos = ".000000Z";

        // Keep only days discard time
        $fromDay = \laabs::newDate($fromDate->format('Y-m-d'));
        $toDay = \laabs::newDate($toDate->format('Y-m-d'));
        
        $timeRanges = [];

        // First range finishes the start day
        $timeRanges[] = \laabs::newTimestamp($fromDay.$eod);

        // Get range exclusing start date
        $dateRange = new \DatePeriod($fromDay, $interval, $toDay, 1);
        foreach ($dateRange as $date) {
            $timeRanges[] = \laabs::newTimestamp($date->format('Y-m-d').$eod);
        }

        // Last range starts the end day
        $timeRanges[] = \laabs::newTimestamp($toDate->format('Y-m-d\TH:i:s').$sos);

        return $timeRanges;
    }

    public function getJournal($fromDate, $toDate, $previousJournal = null)
    {
        $journal = \laabs::newInstance('recordsManagement/log');
        $journal->archiveId = \laabs::newId();
        $journal->type = "application";

        // If end of previous day, set start time to 00:00 current day
        if ($fromDate->format('u') == '999999') {
            $interval = \laabs::newDuration('PT1S');
            $fromDate->add($interval);
            $sos = ".000000Z";
            $fromDate = \laabs::newTimestamp($fromDate->format('Y-m-d\TH:i:s').$sos);
        }

        $journal->fromDate = $fromDate;
        $journal->toDate = $toDate;
        if ($previousJournal) {
            $journal->previousJournalId = $previousJournal->archiveId;
        }

        return $journal;
    }

    protected function writeJournalFile($journal, $events, $previousJournal = null)
    {
        $tmpdir = \laabs::getTmpDir();
        $journalFilename = $tmpdir.DIRECTORY_SEPARATOR.(string) $journal->archiveId.".csv";
        $journalFile = fopen($journalFilename, "w");

        if ($previousJournal) {
            $eventLine = $this->getPreviousJournalEvent($journal, $previousJournal);
            fputcsv($journalFile, $eventLine);
        }

        // Write events
        foreach ($events as $event) {
            $eventLine = $this->getEventLine($event);
            fputcsv($journalFile, $eventLine);
        }

        fclose($journalFile);

        // create timestamp file
        $timestampFileName = null;
        if (isset(\laabs::configuration('audit')['chainWithTimestamp']) && \laabs::configuration('audit')['chainWithTimestamp']==true) {
            try {
                $timestampServiceUri = \laabs::configuration('audit')['timestampService'];
                $timestampService = \laabs::newService($timestampServiceUri);
                $timestampFileName = $timestampService->getTimestamp($journalFilename);
            } catch (\Exception $e) {
                throw $e;
            }
        }

        return $this->logController->archiveJournal($journalFilename, $journal, $timestampFileName);
    }

    protected function getPreviousJournalEvent($journal, $previousJournal)
    {
        // First event : chain with previous journal
        $eventLine = array();
        $eventLine[0] = (string) $journal->archiveId;
        $eventLine[1] = (string) $journal->fromDate;
        $eventLine[2] = (string) $journal->toDate;

        // Write previous journal informations
        if ($previousJournal) {
            $eventLine[3] = (string) $previousJournal->archiveId;

            $resources = $this->archiveController->getDigitalResources($previousJournal->archiveId);
            $journalResource = $resources[0];

            $eventLine[4] = (string) $journalResource->hashAlgorithm;
            $eventLine[5] = (string) $journalResource->hash;
        }

        return $eventLine;
    }

    protected function getEventLine($event)
    {
        $eventLine = array();

        $eventLine[] = (string) $event->eventDate;
        $eventLine[] = (string) $event->accountId;
        $eventLine[] = (string) $event->path;
        $eventLine[] = (string) $event->status;
        
        if (isset($event->output)) {
            $output = json_decode($event->output);
            if ($output) {
                $messages = [];
                foreach ($output as $value) {
                    $messages[] = $value->fullMessage;
                }
                $eventLine[] = implode('  ', $messages);
            }
        }

        return $eventLine;
    }
}
