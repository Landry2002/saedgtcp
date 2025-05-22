<?php

/*
 * Copyright (C) 2015 Maarch
 *
 * This file is part of bundle batchProcessing.
 *
 * Bundle batchProcessing is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle batchProcessing is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle batchProcessing.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace bundle\batchProcessing\Controller;

/**
 * Class scheduling
 *
 * @package batchProcessing
 * @author  Alexandre Morin <alexandre.morin@maarch.org>
 */
class scheduling
{
    /* Properties */

    public $sdoFactory;

    public $logSchedulingController;

    /**
     * Constructor of access control class
     * @param \dependency\sdo\Factory $sdoFactory The factory
     */
    public function __construct(\dependency\sdo\Factory $sdoFactory)
    {
        $this->sdoFactory = $sdoFactory;
        $this->logSchedulingController = \laabs::newController("batchProcessing/logScheduling");
    }

    /**
     * List the schedulings
     *
     * @return array Array of batchProcessing/scheduling object
     */
    public function index()
    {
        $schedulingList = $this->sdoFactory->find("batchProcessing/scheduling");

        return $schedulingList;
    }

    /**
     * List the tasks
     *
     * @return batchProcessing/task List task
     */
    public function readTaskList()
    {
        $tasks = \laabs::configuration('batchProcessing')['tasks'];

        $taskList = [];
        foreach ($tasks as $value) {
            $task = \laabs::newInstance('batchProcessing/task');
            $task->taskId = $value['taskId'];
            $task->route = $value['route'];
            $task->description = $value['description'];

            $taskList[$task->taskId] = $task;
        }

        return $taskList;
    }

    /**
     * Get task by id
     *
     * @return batchProcessing/task task
     */
    public function readTask($taskId)
    {
        $tasks = \laabs::configuration('batchProcessing')['tasks'];

        foreach ($tasks as $value) {
            if ($taskId === $value['taskId']) {
                $task = \laabs::newInstance('batchProcessing/task');
                $task->taskId = $value['taskId'];
                $task->route = $value['route'];
                $task->description = $value['description'];

                return $task;
            }
        }
        return false;
    }

    /**
     * Create the requested scheduling
     * @param batchProcessing/scheduling $scheduling
     *
     * @return boolean status of the query
     */
    public function create($scheduling)
    {
        $scheduling->schedulingId = \laabs::newId();
        $scheduling->status = 'scheduled';

        $this->sdoFactory->create($scheduling, "batchProcessing/scheduling");

        return $scheduling->schedulingId;
    }

    /**
     * Update a scheduling
     * @param batchProcessing/scheduling $scheduling
     *
     * @return bool True if the operation succeed
     */
    public function update($scheduling)
    {
        try {
            $this->sdoFactory->update($scheduling, "batchProcessing/scheduling");
        } catch (\Exception $e) {
            throw \laabs::newException("batchProcessing/schedulingException", "Scheduling not updated.");
        }

        return true;
    }

    /**
     * Delete a scheduling
     * @param id $schedulingId Scheduling identifier
     *
     * @return boolean True if the operation succeed
     */
    public function delete($schedulingId)
    {
        try {
            $this->sdoFactory->delete($schedulingId, "batchProcessing/scheduling");
        } catch (\Exception $e) {
            throw \laabs::newException("batchProcessing/schedulingException", "Scheduling not deleted.");
        }

        return true;
    }

    /**
     * Execute a scheduling task
     *
     * @param string $schedulingId The Scheduling identifier
     *
     * @return batchProcessing/scheduling The scheduling object
     */
    public function execute($schedulingId)
    {
        $success = true;
        $info = null;

        $scheduling = $this->sdoFactory->read("batchProcessing/scheduling", $schedulingId);
        $task = $this->readTask($scheduling->taskId);

        if (!$scheduling || !$task) {
            throw \laabs::newException("batchProcessing/schedulingException", "Invalid identifier.");
        }

        if ($accountToken = \laabs::getToken('AUTH')) {
            $launchedBy = $accountToken->accountId;
        } else {
            $launchedBy = "__system__";
        }

        $scheduling->lastExecution = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));
        $this->update($scheduling);

        $this->applyServiceTokens($scheduling->executedBy);

        $this->changeStatus($schedulingId, "running");

        try {
            $pathRouter = new \core\Route\PathRouter($task->route);
            \core\Observer\Dispatcher::notify(LAABS_SERVICE_PATH, $pathRouter->path);
            if (!empty($scheduling->parameters)) {
                \laabs::callServiceArgs($task->route, (array) $scheduling->parameters);
            } else {
                \laabs::callService($task->route);
            }
        } catch (\Exception $info) {
            $this->changeStatus($schedulingId, "error");
            $success = false;

            \laabs::notify(LAABS_BUSINESS_EXCEPTION, $info);
        }

        $this->removeServiceTokens();

        $scheduling->lastExecution = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        $this->update($scheduling);

        $scheduling->nextExecution = $this->nextExecution($scheduling->frequency, $scheduling->lastExecution);

        if ($success) {
            $scheduling->status = "scheduled";
        } else {
            $scheduling->status = "error";
        }

        $scheduling->lastExecution = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        $this->update($scheduling);

        $observerPool = \core\Observer\Dispatcher::getPool(\bundle\audit\AUDIT_ENTRY_OUTPUT);
        foreach ($observerPool as $key => $value) {
            if ($value instanceof \bundle\audit\Observer\logger) {
                $info = $value->output;
                break;
            }
        }

        $this->logSchedulingController->add($schedulingId, $scheduling->executedBy, $launchedBy, $success, $info);

        return $scheduling;
    }

    /**
     * Process all scheduling
     *
     * @return array The list of executedTask status
     */
    public function process()
    {
        $schedulings = $this->sdoFactory->find("batchProcessing/scheduling");
        $currentDate = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        $res = [];

        foreach ($schedulings as $scheduling) {
            $executedTask = null;

            if (
                $scheduling->status == "paused"
                || $scheduling->status == "running"
            ) {
                continue;
            }

            // Init next execution if never set
            if (empty($scheduling->nextExecution)) {
                $scheduling->nextExecution = $this->nextExecution($scheduling->frequency, $currentDate);
                $this->sdoFactory->update($scheduling, "batchProcessing/scheduling");
            }

            $interval = $scheduling->nextExecution->getTimestamp() - $currentDate->getTimestamp();
            if ($interval <= 0) {
                $executedTask = $this->execute($scheduling->schedulingId);
            }

            if (!empty($executedTask)) {
                $res[$executedTask->schedulingId] = $executedTask->status;
            }
        }

        return $res;
    }

    /**
     * Change status
     *
     * @param type $schedulingId
     * @param type $status
     *
     * @return batchProcessing/scheduling The scheduling object
     */
    public function changeStatus($schedulingId, $status)
    {
        $scheduling = $this->sdoFactory->read("batchProcessing/scheduling", $schedulingId);

        if ($status == "paused") {
            $scheduling->nextExecution = null;
        }

        if (!$scheduling) {
            throw \laabs::newException("batchProcessing/schedulingException", "Invalid identifier.");
        }

        $scheduling->status = $status;
        $this->update($scheduling);

        return $scheduling;
    }

    /**
     * Parse scheduling frequency
     * @param string $frequency
     * @return object
     */
    public function parseScheduling(string $frequency)
    {
        $frequency = explode(";", $frequency);

        /**
         * [0] start time Minutes
         * [1] start time Hours
         * [2] Weekly : Days of week ex Fri
         * [3] Monthly/Yearly : Days of month ex 1,2,3
         * [4] Yealy : Month ex apr, may, jun
         * [5] Repeat : Frequency
         * [6] Repeat : Frequency unit minute (m) or hour (h)
         * [7] Repeat : end time Minutes
         * [8] Repeat : end time Hours
         * Exemple frequency = [0;18;"Thu";"";"";"5";"m";"0";"20"];
         * Thursday 18h -> 20h every 5 Minutes
         */
        $scheduler = (object) [];
        $scheduler->startMin  = $frequency[0];
        $scheduler->startHour = $frequency[1];

        $scheduler->type = 'daily';
        $scheduler->repeat = false;

        if (!empty($frequency[2])) {
            $scheduler->type = 'weekly';
            $scheduler->weekDays = \laabs\explode(",", $frequency[2]);
        }

        if (!empty($frequency[3]) && !empty($frequency[4])) {
            $scheduler->type = 'yearly';
            $scheduler->monthDays = \laabs\explode(",", $frequency[3]);
            $scheduler->months = \laabs\explode(",", $frequency[4]);
        }

        if (!empty($frequency[3]) && empty($frequency[4])) {
            $scheduler->type = 'monthly';
            $scheduler->monthDays = \laabs\explode(",", $frequency[3]);
        }

        if (!empty($frequency[5]) && !empty($frequency[6])) {
            $scheduler->repeat = $frequency[5];
            $scheduler->repeatInterval = strtoupper("PT" . $frequency[5] . $frequency[6]);
            $scheduler->repeatEndMin   = $frequency[7];
            $scheduler->repeatEndHour  = $frequency[8];
        }

        return $scheduler;
    }

    /**
     * Date of next execution
     *
     * @param string   $frequency
     * @param dateTime $prev
     * @return DateTime
     */
    public function nextExecution($frequency, $prev = null)
    {
        $scheduler = $this->parseScheduling($frequency);
        // Repeat
        if ($scheduler->repeat) {
            return $this->recurrence($scheduler, $prev);
        } else {
            return $this->noRecurrence($scheduler);
        }
    }

    protected function noRecurrence($scheduler)
    {
        switch ($scheduler->type) {
            case 'daily':
                return $this->nextStartTime($scheduler);

            case 'weekly':
                return $this->nextDayOfWeek($scheduler);

            case 'monthly':
                return $this->nextDayOfMonth($scheduler);

            case 'yearly':
                return $this->nextMonth($scheduler);
        }
    }

    protected function recurrence($scheduler, $prev)
    {
        switch ($scheduler->type) {
            case 'daily':
                return $this->dailyRecurrence($scheduler, $prev);

            case 'weekly':
                return $this->weeklyRecurrence($scheduler, $prev);

            case 'monthly':
                return $this->monthlyRecurrence($scheduler, $prev);

            case 'yearly':
                return $this->yearlyRecurrence($scheduler, $prev);
        }
    }

    protected function dailyRecurrence($scheduler, $prev)
    {
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // Before start time : go to start today
        if (
            $scheduler->startHour . $scheduler->startMin != '0000'
            && $now->format('Hi') < $scheduler->startHour . $scheduler->startMin
        ) {
            $next = $now->setTime($scheduler->startHour, $scheduler->startMin);

            return $next;
        }

        // After end time : go to start tomorrow
        if (
            $scheduler->repeatEndHour . $scheduler->repeatEndMin != "0000"
            && $now->format('Hi') > $scheduler->repeatEndHour . $scheduler->repeatEndMin
        ) {
            $next = $now->add(new \DateInterval("P1D"));
            $next->setTime($scheduler->startHour, $scheduler->startMin);

            return $next;
        }

        // Withing the repeat time range
        // Next execution set using previous
        $interval = \laabs::newDuration($scheduler->repeatInterval);
        $prevClone = clone($prev);
        $next = $prevClone->add(new \DateInterval($interval));
        // Check if theorical next execution is in the past, if so use current date
        $diff = $now->diff($next);

        if ($diff->invert) {
            $next = clone($now);
        }

        return $next;
    }

    protected function weeklyRecurrence($scheduler, $prev)
    {
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // If not on one days of week, seek next day
        if (!in_array(strtoupper($now->format('D')), $scheduler->weekDays)) {
            return $this->nextDayOfWeek($scheduler);
        }

        // If before start go to start today
        if (
            $scheduler->startHour . $scheduler->startMin != '0000'
            && $now->format('Hi') < $scheduler->startHour . $scheduler->startMin
        ) {
            $next = $now->setTime($scheduler->startHour, $scheduler->startMin);

            return $next;
        }

        // If after end go to start tomorrow
        if (
            $scheduler->repeatEndHour . $scheduler->repeatEndMin != "0000"
            && $now->format('Hi') > $scheduler->repeatEndHour . $scheduler->repeatEndMin
        ) {
            return $this->nextDayOfWeek($scheduler);
        }

        // Withing the repeat time range in one of the week days
        $interval = \laabs::newDuration($scheduler->repeatInterval);
        $prevClone = clone($prev);
        $next = $prevClone->add($interval);

        // Check if theorical next execution is in the past, if so use current date
        $diff = $now->diff($next);
        if ($diff->invert) {
            $next = clone($now);
        }

        return $next;
    }

    protected function monthlyRecurrence($scheduler, $prev)
    {
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // If not on one of the monthes, seek next month
        if ($scheduler->months && !in_array(strtoupper($now->format('M')), $scheduler->months)) {
            return $this->nextMonth($scheduler, $now);
        }

        // If in the monthes, seek next day
        if ($scheduler->monthDays && !in_array($now->format('d'), $scheduler->monthDays)) {
            return $this->nextDayOfMonth($scheduler, $now);
        }

        $next = clone($prev);

        $next->add(new \DateInterval($scheduler->repeatInterval));

        if (
            $scheduler->repeatEndMin != ""
            && $scheduler->repeatEndHour != ""
            && (
                $scheduler->repeatEndMin != "00"
                && $scheduler->repeatEndHour != "00"
            )
        ) {
            $next->setTime($scheduler->repeatEndHour, $scheduler->repeatEndMin);
        } else {
            $next->add(new \DateInterval("P1M"));
            $next->setTime(0, 0);
        }
        $interval = $prev->diff($next);

        if ($interval->invert == 0) {
            return $prev;
        } else {
            if (count($scheduler->monthDays) == 1) {
                $next->add(new \DateInterval("P1M"));
                $next->setTime($scheduler->startHour, $scheduler->startMin);
            } else {
                $next = $this->nextDayOfMonth($scheduler->monthDays);
                $next->setTime($scheduler->startHour, $scheduler->startMin);
            }

            if ($scheduler->months != "") {
                $currentMonth = $next->format("m");
                $monthInterval = $this->getNextMonthInterval($currentMonth, $scheduler->months);
                $next->add(new \DateInterval("P" . $monthInterval . "M"));
            }

            return $next;
        }
    }

    private function nextStartTime($scheduler)
    {
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // Ref is today at start time
        $next = $now->setTime($scheduler->startHour, $scheduler->startMin);

        // Is ref start time is is the past, add one day
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));
        if ($now->diff($next)->invert) {
            $next->add(new \DateInterval("P1D"));
        }

        return $next;
    }

    private function nextDayOfWeek($scheduler)
    {
        $interval = new \DateInterval("P1D");
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // Ref is the last of the days of week at start time
        $next = $now->setTime($scheduler->startHour, $scheduler->startMin);
        while (!in_array(strtoupper($next->format('D')), $scheduler->weekDays)) {
            $next->add($interval);
        }

        // Is ref start time is is the past, go to next day of week
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));
        if ($now->diff($next)->invert) {
            do {
                $next->add($interval);
            } while (
                !in_array(
                    strtoupper($next->format('D')),
                    $scheduler->weekDays
                )
            );
        }

        return $next;
    }

    /**
     * Next day of execution (Month)
     *
     * @param array $dayMonths
     * @return DateTime
     */
    private function nextDayOfMonth($scheduler)
    {
        $interval = new \DateInterval("P1D");
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // Ref is the last of the days of month at start time
        $next = $ref->setTime($scheduler->startHour, $scheduler->startMin);
        while (!in_array(strtoupper($next->format('d')), $scheduler->monthDays)) {
            $next->add($interval);
        }

        // Is ref start time is is the past, go to next day of month
        $now = \laabs::newDateTime(null, 'UTC');
        if ($now->diff($next)->invert) {
            do {
                $next->add($interval);
            } while (
                !in_array(
                    strtoupper($next->format('d')),
                    $scheduler->monthDays
                )
            );
        }

        return $next;
    }

    private function nextMonth($scheduler)
    {
        $interval = new \DateInterval("P1M");
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));

        // Ref is the last of the months at ffirst day, start time
        $next = $now->setTime($scheduler->startHour, $scheduler->startMin);
        while (!in_array(strtoupper($next->format('M')), $scheduler->months)) {
            $next->add($interval);
            $next->setDate($next->format('Y'), $next->format('m'), $scheduler->monthDays[0]);
        }

        // Is ref start time is is the past, go to next month at first day
        $now = \laabs::newDateTime()->setTimezone(new \DateTimeZone("UTC"));
        if ($now->diff($next)->invert) {
            do {
                $next->add($interval);
                $next->setDate($next->format('Y'), $next->format('m'), $scheduler->monthDays[0]);
            } while (
                !in_array(
                    strtoupper($next->format('M')),
                    $scheduler->months
                )
            );
        }
    }


    /**
     * Get positive interval of next month in frequency
     *
     * @param int    $currentMonth The numerical current month
     * @param array  $months       Months
     *
     * @return int The interval between the current month and the next month in frequency
     */
    private function getNextMonthInterval($currentMonth, $months)
    {
        $numericMonths = [];

        foreach ($months as $month) {
            $numericMonths[] = (int) date('m', strtotime($month)) - 1;
        }

        sort($numericMonths);

        for (
            $i = 0;
            !in_array(($currentMonth - 1 + $i) % 12, $numericMonths);
            $i++
        );

        return $i;
    }

    protected function removeServiceTokens()
    {
        unset($GLOBALS["TOKEN"]['AUTH']);
        unset($GLOBALS["TOKEN"]['ORGANIZATION']);
    }

    private function applyServiceTokens($serviceAccountId)
    {
        $account = $this->sdoFactory->read("auth/account", $serviceAccountId);

        if (!$account->enabled) {
            throw \laabs::newException("auth/authenticationException", "Service account disabled");
        }

        $cryptedToken = base64_decode($account->password);
        $jsonToken = \laabs::decrypt($cryptedToken, \laabs::getCryptKey());
        $authToken = json_decode(trim($jsonToken));
        $GLOBALS["TOKEN"]['AUTH'] = $authToken;

        if ($account->accountType == "service") {
            $servicePositionController = \laabs::newController("organization/servicePosition");
            $servicePosition = $servicePositionController->getPosition($serviceAccountId);

            if ($servicePosition != null) {
                $orgToken = new \core\token($servicePosition->organization, 0);
                $GLOBALS["TOKEN"]["ORGANIZATION"] = $orgToken;
            }
        }
    }
}
