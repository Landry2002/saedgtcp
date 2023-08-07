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
 * User Lifecycle trait
 *
 * @package Auth
 * @author Jerome BOUCHER <jerome.boucher@maarch.org>
 */
trait UserLifeCycleTrait
{
    private function logUserAccountCreation($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'createdByAccountName' => $this->getCurrentUserUserName(),
            'dataChanges' => $userAccount->dataChanges
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userCreation',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logUserAccountModification($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'modifiedByAccountName' => $this->getCurrentUserUserName(),
            'dataChanges' => $userAccount->dataChanges
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userModification',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logDisableUser($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'disabledByAccountName' => $this->getCurrentUserUserName(),
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userDisabled',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logEnableUser($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'enabledByAccountName' => $this->getCurrentUserUserName(),
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userEnabled',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logLockedUser($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'lockByAccountName' => $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userLock',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logUnlockedUser($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'unlockByAccountName' => $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userUnlock',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logChangePassword($userAccount)
    {
        $eventInfos = [
            'userId' => $userAccount->accountId,
            'accountName' => $userAccount->accountName,
            'previousHash' => $userAccount->oldHashedPassword,
            'currentHash' => $userAccount->password
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userPasswordModification',
            $userAccount,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logUserAddRole($roleMember)
    {
        $user = $this->sdoFactory->read('auth/account', $roleMember->userAccountId);
        $role = $this->sdoFactory->read('auth/role', $roleMember->roleId);

        $eventInfos = [
            'userId' => $roleMember->userAccountId,
            'accountName' => $user->accountName,
            'roleId' => $roleMember->roleId,
            'roleName' => $role->roleName,
            'roleAddedByAccountName' =>  $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userAddRole',
            $user,
            $operationResult = true,
            $eventInfos
        );
    }

    private function logUserRemoveRole($roleMember)
    {
        $user = $this->sdoFactory->read('auth/account', $roleMember->userAccountId);
        $role = $this->sdoFactory->read('auth/role', $roleMember->roleId);

        $eventInfos = [
            'userId' => $roleMember->userAccountId,
            'accountName' => $user->accountName,
            'roleId' => $roleMember->roleId,
            'roleName' => $role->roleName,
            'roleAddedByAccountName' =>  $this->getCurrentUserUserName()
        ];

        return $this->logLifeCycleEvent(
            $type = 'auth/userRemoveRole',
            $user,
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
        $user,
        $operationResult = true,
        $eventInfos = null,
    ) {
        $eventItems = !empty($eventInfos) ? $eventInfos : [];
        $res = null;
        $eventItems = array_merge($eventItems, get_object_vars($user));

        $res = $this->lifeCycleJournalController->logEvent(
            $type,
            'auth/user',
            $user->accountId,
            $eventItems,
            $operationResult
        );

        return $res;
    }
}
