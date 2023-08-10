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

namespace bundle\auth\Controller;

/**
 * Role Lifecycle trait
 *
 * @package Auth
 * @author Jerome BOUCHER <jerome.boucher@maarch.org>
 */
trait RoleLifeCycleTrait
{
    private function logRoleAddPrivilege($role, $privilege)
    {
        $eventInfos = [
            'roleId' => $privilege->roleId,
            'roleName' => $role->roleName,
            'privilegeUserStory' => $privilege->userStory,
            'privilegeAddedByAccountName' => $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/addPrivilegeToRole',
            $role,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logRoleRemovePrivilege($privilege)
    {
        $role = $this->sdoFactory->read('auth/role', $privilege->roleId);

        $eventInfos = [
            'roleId' => $privilege->roleId,
            'roleName' => $role->roleName,
            'privilegeUserStory' => $privilege->userStory,
            'privilegeRemovedByAccountName' => $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/removePrivilegeToRole',
            $role,
            $operationResult = true,
            $eventInfos
        );
    }
    protected function getCurrentUserUserName()
    {
        $accountToken = \laabs::getToken('AUTH');
        $currentUserAccount = $this->sdoFactory->read("auth/account", $accountToken->accountId);

        return $currentUserAccount->accountName;
    }

    /**
     * Log an user life cycle event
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
        $role,
        $operationResult = true,
        $eventInfos = null,
    ) {
        $eventItems = !empty($eventInfos) ? $eventInfos : [];
        $res = null;
        $eventItems = array_merge($eventItems, get_object_vars($role));

        $res = $this->lifeCycleJournalController->logEvent(
            $type,
            'auth/role',
            $role->roleId,
            $eventItems,
            $operationResult
        );

        return $res;
    }
}
