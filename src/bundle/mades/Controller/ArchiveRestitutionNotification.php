<?php
/*
 * Copyright (C) 2023 Maarch
 *
 * This file is part of bundle mades.
 *
 * Bundle mades is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle mades is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle mades.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace bundle\mades\Controller;

/**
 * Class for ArchiveRestitutionNotification message handling
 */
class ArchiveRestitutionNotification extends abstractMessage
{
    /**
     * Send message with all contents embedded
     * @param string $message The message
     */
    public function send($message)
    {
        $archiveRestitutionNotification = abstractMessage::send($message);

        if (isset($message->authorizationMessages[0])) {
            $archiveRestitutionNotification->authorizationRequestReplyIdentifier = $message->authorizationMessages[0]->reference;
        }

        $archiveRestitutionNotification->restitutionNotificationIdentifier = $message->reference;

        $archiveRestitutionNotification->archivalAgency = $this->sendOrganization($message->senderOrg);

        $archiveRestitutionNotification->originatingAgency = $this->sendOrganization($message->recipientOrg);

        $this->sendUnitIdentifiers($message);
    }
}
