<?php

/*
 * Copyright (C) 2023 Maarch
 *
 * This file is part of bundle auth.
 *
 * Bundle auth is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle auth is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle auth.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace bundle\organization\Controller;

/**
 * Organization Lifecycle trait
 *
 * @package Organization
 * @author Jerome BOUCHER <jerome.boucher@maarch.org>
 */
trait OrganizationLifeCycleTrait
{
    private function logUserPositionCreation($userPosition)
    {
        $currentUser = $this->accountController->get(\laabs::getToken('AUTH'));
        $user = $this->accountController->get((string) $userPosition->userAccountId);
        $organization = $this->read($userPosition->orgId);

        $eventInfos = [
            'userId' => $userPosition->userAccountId,
            'accountName' => $user->accountName,
            'orgId' => $userPosition->orgId,
            'orgName' => $organization->orgName,
            'userPositionAddedByAccountName' => $currentUser->accountName
        ];

        return $this->logLifeCycleEvent(
            $type = 'organization/addUserPosition',
            $organization,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logUserPositionRemoval($userPosition)
    {
        $currentUser = $this->accountController->get(\laabs::getToken('AUTH'));
        $user = $this->accountController->get($userPosition->userAccountId);
        $organization = $this->read($userPosition->orgId);

        $eventInfos = [
            'userId' => $userPosition->userAccountId,
            'accountName' => $user->accountName,
            'orgId' => $userPosition->orgId,
            'orgName' => $organization->orgName,
            'userPositionRemovedByAccountName' => $currentUser->accountName
        ];

        return $this->logLifeCycleEvent(
            $type = 'organization/removeUserPosition',
            $organization,
            $operationResult = true,
            $eventInfos
        );
    }

    /**
     * Log an organization life cycle event
     *
     * @param string    $type                 The eventType
     * @param auth/user $user                 User
     * @param bool      $operationResult      The event result
     * @param array     $eventInfo            The event information
     *
     * @return mixed The created event or the list of created event
     */
    protected function logLifeCycleEvent(
        $type,
        $organization,
        $operationResult = true,
        $eventInfos = null,
    ) {
        $eventItems = !empty($eventInfos) ? $eventInfos : [];
        $res = null;
        $eventItems = array_merge($eventItems, get_object_vars($organization));

        $res = $this->lifeCycleJournalController->logEvent(
            $type,
            'organization/organization',
            $organization->orgId,
            $eventItems,
            $operationResult
        );

        return $res;
    }
}
