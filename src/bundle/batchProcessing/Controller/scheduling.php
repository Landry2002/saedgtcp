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
        $tasks= \laabs::configuration('batchProcessing')['tasks'];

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
        $tasks= \laabs::configuration('batchProcessing')['tasks'];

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

        $scheduling->lastExecution = \laabs::newDateTime(null, 'UTC');
        $scheduling->nextExecution = $this->nextExecution($scheduling->frequency, $scheduling->lastExecution);
        
        if ($success) {
            $scheduling->status = "scheduled";
        } else {
            $scheduling->status = "error";
        }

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
        $currentDate = \laabs::newDateTime(null, 'UTC');

        $res = [];

        foreach ($schedulings as $scheduling) {
            $executedTask = null;

            if ($scheduling->status == "paused") {
                continue;
            }

            if (empty($scheduling->nextExecution)) {
                $prev = \laabs::newDateTime(null, 'UTC');
                $scheduling->nextExecution = $this->nextExecution($scheduling->frequency, $prev);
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
        $scheduler->now = \laabs::newDateTime(null, 'UTC');
        $scheduler->next = clone($scheduler->now);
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
            $scheduler->repeat = true;
            $scheduler->repeatInterval = strtoupper("PT".$frequency[5].$frequency[6]);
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
    public function nextExecution($frequency)
    {    
        $UTC_Offset = date('Z');
        $H_Offset = $UTC_Offset/3600;

        $scheduler = $this->parseScheduling($frequency);

        // Apply time offset to start and end hours
        if (!empty($scheduler->startHour)) {
            $scheduler->startHour -= $H_Offset;
        }
        if (intval($scheduler->startHour) < 0) {
            $scheduler->startHour = 24 + intval($scheduler->startHour);
        } elseif (intval($scheduler->startHour) >= 24) {
            $scheduler->startHour = intval($scheduler->startHour) - 24;
        }
        
        // Repeat
        if ($scheduler->repeat) {
            if (!empty($scheduler->repeatEndHour && $scheduler->repeatEndHour != "00")) {
                $scheduler->repeatEndHour -= $H_Offset;
            }
            if (intval($scheduler->repeatEndHour) < 0) {
                $scheduler->repeatEndHour = 24 + intval($scheduler->repeatEndHour);
            } elseif (intval($scheduler->repeatEndHour) >= 24) {
                $scheduler->repeatEndHour = intval($scheduler->repeatEndHour) - 24;
            }
            return $this->repetition($scheduler);
        } else {
            return $this->noRepetition($scheduler);
        }

        return $scheduler->next;
    }

    protected function noRepetition($scheduler)
    {
        switch ($scheduler->type) {
            case 'daily':
                return $this->dailyNoRepetition($scheduler);

            case 'weekly':
                return $this->weeklyNoRepetition($scheduler);

            case 'monthly':
                return $this->monthlyNoRepetition($scheduler);

            case 'yearly':
                return $this->yearlyNoRepetition($scheduler);
        }
    }

    protected function dailyNoRepetition($scheduler)
    {
        // Set daily time to next execution
        $next = \laabs::newDateTime('today', 'UTC');
        $next->setTime($scheduler->startHour, $scheduler->startMin, "0");

        // If in past, add one day
        if ($scheduler->now->diff($next)->invert == 1) {
            $next->add(new \DateInterval("P1D"));
        }

        return $next;
    }

    protected function weeklyNoRepetition($scheduler)
    {
        $next = null;
        foreach ($scheduler->weekDays as $weekDay) {
            $nextWeekDay = \laabs::newDateTime($weekDay, 'UTC');
            $nextWeekDay->setTime($scheduler->startHour, $scheduler->startMin, '0');

            // If in past today, continue
            if ($scheduler->now->diff($nextWeekDay)->invert == 1) {
                continue;
            }

            // No date found yet OR date is closer from now than previously selected one, select new date
            if (!$next || $next->diff($nextWeekDay)->invert == 1) {
                $next = $nextWeekDay;
            }
        }

        if (!$next) {
            $next = \laabs::newDateTime('next '.$scheduler->weekDays[0], 'UTC');
            $next->setTime($scheduler->startHour, $scheduler->startMin, '0');
        }

        return $next;
    }

    protected function monthlyNoRepetition($scheduler)
    {
        $next = $this->nextDayOfMonth($scheduler->monthDays);
        $next->setTime($scheduler->startHour, $scheduler->startMin, "0");

        return $next;
    }

    protected function yearlyNoRepetition($scheduler)
    {
        $next = clone($scheduler->prev);

        if (count($scheduler->monthDays) == 1) {
            $next->add(new \DateInterval("P1M"));
            $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
        } else {
            $next = $this->nextDayOfMonth($scheduler->monthDays);
            $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
        }

        $currentMonth = $next->format("m");
        $monthInterval = $this->getNextMonthInterval($currentMonth, $scheduler->months);
        $next->add(new \DateInterval("P".$monthInterval."M"));

        return $next;
    }

    

    protected function repetition($scheduler)
    {
        switch ($scheduler->type) {
            case 'daily':
                return $this->dailyRepetition($scheduler);

            case 'weekly':
                return $this->weeklyRepetition($scheduler);

            case 'monthly':
                return $this->monthlyRepetition($scheduler);

            case 'yearly':
                return $this->yearlyRepetition($scheduler);
        }        
    }

    protected function dailyRepetition($scheduler)
    {
        $prev = $scheduler->prev;
        $next = clone($scheduler->prev);

        $prev->add(new \DateInterval($scheduler->repeatInterval));    
        if ($scheduler->repeatEndMin != "" && $scheduler->repeatEndHour != "" 
            && $scheduler->repeatEndMin != "00" && $scheduler->repeatEndHour != "00") {
            $next->setTime($scheduler->repeatEndHour, $scheduler->repeatEndMin, "0");
        } else {
            $next->add(new \DateInterval("P1D"));
            $next->setTime("0", "0", "0");
        }

        $interval = $prev->diff($next);

        if ($interval->invert == 0) {
            return $prev;
        } else {
            $next->add(new \DateInterval("P1D"));
            $next->setTime($scheduler->startHour, $scheduler->startMin, "0");

            return $next;
        }
    }

    protected function weeklyRepetition($scheduler)
    {
        $prev = $scheduler->prev;
        $next = clone($scheduler->prev);

        $prev->add(new \DateInterval($scheduler->repeatInterval));    

        if ($scheduler->repeatEndMin != "" && $scheduler->repeatEndHour != "" 
            && $scheduler->repeatEndMin != "00" && $scheduler->repeatEndHour != "00") {
            $next->setTime($scheduler->repeatEndHour, $scheduler->repeatEndMin, "0");
        } else {
            $next->add(new \DateInterval("P7D"));
            $next->setTime("0", "0", "0");
        }
        $interval = $prev->diff($next);

        if ($interval->invert == 0) {
            return $prev;
        } else {
            if (sizeof($scheduler->weekDays) == 1) {
                $next->add(new \DateInterval("P7D"));
                $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
            } else {
                $next = $this->nextDayOfWeek($scheduler->weekDays, $scheduler->prev);
                $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
            }

            return $next;
        }
    }

    protected function monthlyRepetition($scheduler)
    {
        $prev = $scheduler->prev;
        $next = clone($scheduler->prev);

        $prev->add(new \DateInterval($scheduler->repeatInterval));    

        if ($scheduler->repeatEndMin != "" && $scheduler->repeatEndHour != "" && ($scheduler->repeatEndMin != "00" && $scheduler->repeatEndHour != "00")) {
            $next->setTime($scheduler->repeatEndHour, $scheduler->repeatEndMin, "0");
        } else {
            $next->add(new \DateInterval("P1M"));
            $next->setTime("0", "0", "0");
        }
        $interval = $prev->diff($next);

        if ($interval->invert == 0) {
            return $prev;
        } else {
            if (count($scheduler->monthDays) == 1) {
                $next->add(new \DateInterval("P1M"));
                $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
            } else {
                $next = $this->nextDayOfMonth($scheduler->monthDays);
                $next->setTime($scheduler->startHour, $scheduler->startMin, "0");
            }

            if ($scheduler->months != "") {
                $currentMonth = $next->format("m");
                $monthInterval = $this->getNextMonthInterval($currentMonth, $scheduler->months);
                $next->add(new \DateInterval("P".$monthInterval."M"));
            }

            return $next;
        }
    }

    /**
     * Next day of execution (Week)
     *
     * @param  object   $scheduler
     * @return DateTime
     */
    private function nextDayOfWeek($scheduler)
    {
        

            $nextDay = strtotime($weekDay.",".$scheduler->startHour->format("Y-m-d\TH:i:s"));
            if ($dayTime != $currentTime) {
                if (!$nextDayTime || $dayTime < $nextDayTime) {
                    $nextDayTime = $dayTime;
                }
            }
        
        $nextDate = \laabs::newDateTime(null, 'UTC');
        $nextDate->setTimestamp($nextDayTime);

        return $nextDate;
    }

    /**
     * Next day of execution (Month)
     *
     * @param array $dayMonths
     * @return DateTime
     */
    private function nextDayOfMonth($dayMonths)
    {
        $lastDayOfMonth = date('t', strtotime('today'));
        $currentDayNum = strtoupper(date("d"));
        $endDate = \laabs::newDateTime(null, 'UTC');
        $totalMore = 0;
        $totalLess = 0;

        foreach ($dayMonths as $dayMonth) {
            if ($dayMonth > $lastDayOfMonth) {
                $dayMonth = $lastDayOfMonth;
            }
            $dayDiff = $dayMonth - $currentDayNum;

            if ($dayDiff > 0) {
                if ($totalMore == 0 || $totalMore > $dayDiff) {
                    $totalMore = $dayDiff;
                }
            } else {
                if ($totalLess > $dayDiff) {
                    $totalLess = $dayDiff;
                }
            }
        }

        if ($totalMore != 0) {
            $endDate->add(new \DateInterval("P".$totalMore."D"));

            return $endDate;
        } else {
            $totalLess = $totalLess * -1;
            $endDate->add(new \DateInterval("P1M"));
            $endDate->sub(new \DateInterval("P".$totalLess."D"));

            return $endDate;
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
            $numericMonths[] = (int) date('m', strtotime($month))-1;
        }

        sort($numericMonths);

        for ($i = 0; !in_array(($currentMonth -1 + $i) % 12, $numericMonths); $i++);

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
        $authToken= json_decode(trim($jsonToken));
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
