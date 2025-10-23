<?php
/*
 * Copyright (C) 2020 Maarch
 *
 * This file is part of bundle organization.
 *
 * Bundle organization is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle organization is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle organization.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace bundle\medona\Connectors;

use DirectoryIterator;

class ZippedFolder extends Zip
{
    protected $binaryDataObjects = [];
    protected $originatingAgencyIdentifier;
    protected $managementMetadata;
    protected $descriptionClass;
    protected $description = [];
    
    /**
     * Get archive transfer from zipped folder
     *
     * @param mixed $package The source of the message
     * @param array $params  Additional parameters
     * @param array $params  Additional parameters
     *
     * @return array Array of medona/message object
     */
    public function receive($package, $params, $messageDirectory)
    {
        if (
            is_object($package)
            && (
                !isset($package->data)
                || empty($package->data)
            )
        ) {
            throw new \core\Exception\BadRequestException("Package data is mandatory", 400);
        }

        if (!is_dir($messageDirectory)) {
            throw new \core\Exception\BadRequestException("MessageDirectory is not a directory", 400);
        }
        $this->messageDirectory = $messageDirectory;

        if (is_object($package)) {
            $data = $package->data;
            $encoding = $package->encoding;
        } elseif (is_array($package)) {
            $data = $package['handler'];
            $encoding = null;
        } elseif (is_string($package)) {
            $data = $package;
            $encoding = null;
        }

        $zipTmpFile = \laabs\tempnam();
        $this->receiveFile($data, $zipTmpFile, $encoding);

        $tmpDir = \laabs\tempdir();

        $zip = \laabs::newService('dependency/fileSystem/plugins/zip');
        $zip->extract($zipTmpFile, $tmpDir);

        $this->moveToMedona($tmpDir);

        $mades = $this->generateMades($params);

        $manifestName = 'manifest.json';
        file_put_contents($this->messageDirectory . DIRECTORY_SEPARATOR . $manifestName, json_encode($mades, JSON_PRETTY_PRINT));
        
        return $this->messageDirectory . DIRECTORY_SEPARATOR . $manifestName;
    }

    protected function generateMades($params)
    {
        $mades = new \stdClass();
        $mades->date = \laabs::newDateTime()->format('Y-m-d\TH:i:s');
        $mades->messageIdentifier = (string) \laabs::newId();

        $this->originatingAgencyIdentifier = \laabs::getToken('ORGANIZATION')->registrationNumber;
        $this->managementMetadata = new \stdClass();

        foreach ($params as $paramKey => $paramValue) {
            switch ($paramKey) {
                // Données d'entête MADES
                case 'MessageIdentifier':
                    $mades->messageIdentifier = $paramValue;
                    break;

                case 'ArchivalAgreement':
                    $mades->archivalAgreement = $paramValue;
                    break;
                case 'ArchivalAgencyIdentifier':
                    $mades->archivalAgency = new \stdClass();
                    $mades->archivalAgency->identifier = $paramValue;
                    break;
                case 'TransferringAgencyIdentifier':
                    $mades->transferringAgency = new \stdClass();
                    $mades->transferringAgency->identifier = $paramValue;
                    break;
                case 'ArchivalProfile' : 
                    $this->profile = $paramValue;
                    break;
                
                // Données répétées sur chaque archive racine
                case 'OriginatingAgencyIdentifier':
                    $this->originatingAgencyIdentifier = $paramValue;
                    break;
                case 'descriptionClass':
                    $this->descriptionClass = $paramValue;
                    break;
                
                // Données supplémentaires de description répétées sur chaque archive racine
                default:
                    $this->description[$paramKey] = $paramValue;
                    break;
            }
        }

        $mades->dataObjectPackage = new \stdClass();
        $mades->dataObjectPackage->descriptiveMetadata = $this->iterateOnFiles($this->messageDirectory, true);
        $mades->dataObjectPackage->binaryDataObjects = $this->binaryDataObjects;

        return $mades;
    }

    protected function iterateOnFiles($dir, $applyProfile = false)
    {
        $contents = [];

        $directoryIterator = new DirectoryIterator($dir);
        foreach ($directoryIterator as $fileInfo) {
            if ($fileInfo->isDot()) {
                continue;
            }

            // Each file or folder becomes an archive unit
            $pathname = $fileInfo->getPathName();
            $relativePath = str_replace($this->messageDirectory.DIRECTORY_SEPARATOR, '', $pathname);
            $extension = $fileInfo->getExtension();
            $basename = $fileInfo->getBaseName('.'.$extension);
            $archiveUnitId = 'au_'.crc32($relativePath);

            $archiveUnit = new \stdClass();
            $archiveUnit->displayName = $basename;
            $archiveUnit->filing = new \stdClass();
            $archiveUnit->filing->activity = $this->originatingAgencyIdentifier;
            $archiveUnit->management = $this->managementMetadata;
            if ($applyProfile) {
                $archiveUnit->profile = $this->profile;
            }
            $archiveUnit->descriptionClass = $this->descriptionClass;
            $archiveUnit->description = new \stdClass();
            foreach ($this->description as $key => $value) {
                $archiveUnit->description->$key = $value;
            }            
            $archiveUnit->dataObjectReferences = [];
            // For a folder, iterate on contents
            if ($fileInfo->isDir()) {
                $archiveUnit->archiveUnits = $this->iterateOnFiles($pathname);
            }

            // For a file, attach resource to the archive unit
            if ($fileInfo->isFile()) {
                $bdoid = 'bo_'.crc32($relativePath);
                $filesize = $fileInfo->getSize();
                $binaryDataObject = new \stdClass();
                $binaryDataObject->attachment = new \stdClass();
                $binaryDataObject->attachment->filename = $relativePath;
                $binaryDataObject->size = $filesize;
                $this->binaryDataObjects[$bdoid] = $binaryDataObject;

                $archiveUnit->dataObjectReferences[] = $bdoid;
            }

            // Add archive unit to returned array
            $contents[$archiveUnitId] = $archiveUnit;
        }

        return $contents;
    }
}
