<?php
/*
 * Copyright (C) 2023 Maarch
 *
 * This file is part of bundle lifeCycle.
 *
 * Bundle lifeCycle is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle lifeCycle is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle lifeCycle.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace bundle\lifeCycle\Message;

/**
 * Class Certificate that represents an event format
 *
 * @package lifeCycle
 * @author  Jerome Boucher (Maarch) <jerome.boucher@maarch.org>
 *
 */
class Certificate
{
    /**
     *
     * @var string
     */
    public $archiverOrgRegNumber;

    /**
     * Archiver display name
     *
     * @var string
     */
    public $archiverDisplayName;

    /**
     * Archive linked to certificate
     *
     * @var array
     */
    public $archiveUnits;

    /**
     * CertificateType
     *
     * @var string
     */
    public $certificateType;

    /**
     * Date of certification
     *
     * @var timestamp
     */
    public $certificationDate;

    /**
     * Message reference
     *
     * @var string
     */
    public $messageReference;

    /**
     * Name of senderOrd
     *
     * @var string
     */
    public $senderOrgOrgName;

    /**
     * Sender Contact
     *
     * @var array
     */
    public $senderContact;

    /**
     * Recipient OrgName
     *
     * @var string
     */
    public $recipientOrgOrgName;

     /**
     * Recipient Contact
     *
     * @var array
     */
    public $recipientContact;

    /**
     * Array of linked archives
     *
     * @var array
     */
    public $archives;
}
