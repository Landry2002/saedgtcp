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

namespace bundle\lifeCycle\Controller;

use bundle\recordsManagement\Controller\archiveDescriptionInterface;

/**
 * Class to create archive Certificate
 *
 * @author Jerome BOUCHER <jerome.boucher@maarch.org>
 */
class Certificate implements archiveDescriptionInterface
{
    protected $sdoFactory;

    public $view;

    /**
     * Constructor
     *
     * @param \dependency\sdo\Factory                      $sdoFactory The sdo factory
     * @param \dependency\localisation\TranslatorInterface $translator Translator
     * @param \dependency\html\Document $view         The view
     * @param \dependency\json\JsonObject                  $json
     */
    public function __construct(
        \dependency\sdo\Factory $sdoFactory,
        \dependency\localisation\TranslatorInterface $translator,
        \dependency\html\Document $view
    ) {
        $this->sdoFactory = $sdoFactory;
        $this->translator = $translator;
        $this->translator->setCatalog('certificate/messages');
        $this->view = $view;
    }

    public function createCertificate($message)
    {
        // TO DO  use message as sourece, no need to create certificate object that is similar
        $certificate = \laabs::newMessage("lifeCycle/Certificate");
        $certificate->archiverOrgRegNumber = $message->senderOrgRegNumber;
        $certificate->archiverDisplayName = $message->senderOrgName;

        $certificate->hasUnitIdentifiers = false;
        if (!empty($message->unitIdentifier)) {
            $certificate->hasUnitIdentifiers = true;
            $certificate->unitIdentifiers = $message->unitIdentifier;
        }
        $certificate->certificateType = $message->type;
        $certificate->certificationDate = \laabs::newTimestamp();
        $certificate->messageReference = $message->reference;
        $certificate->senderOrgOrgName = $message->senderOrg->orgName;
        $certificate->senderContact = $message->recipientOrg->contact ?? [];
        $certificate->recipientOrgOrgName = $message->recipientOrg->orgName;
        $certificate->recipientContact = $message->senderOrg->contact ?? [];

        $certificate->hasArchives = false;
        if (!empty($message->archive)) {
            $certificate->hasArchives = true;
            $certificate->hasUnitIdentifiers = false;
            $certificate->archives = $message->archive;
        }
        // TODO ajouter la taille totale (en prenant en compte les sous-archives) en temps voulu
        // if (!empty($certificate->archives)) {
        //     foreach ($certificate->archives as $archive) {
        //         $archive->totalSize = 0;
        //         foreach ($archive->digitalResources as $digitalResource) {
        //             $archive->totalSize += $digitalResource->size;
        //         }
        //     }
        // }
        
        $certificatePdfPath = $this->createCertificatePdf($certificate);
        $certificateArchive = $this->sendCertificate($message, $certificatePdfPath);

        return $certificateArchive->archiveId;
    }

    public function sendCertificate($message, string $certificatePdfPath)
    {
        $archiveController = \laabs::newController("recordsManagement/archive");
        $archive = $archiveController->newArchive();
        $archive->descriptionClass = 'lifeCycle/Certificate';

        $digitalResourceController = \laabs::newController("digitalResource/digitalResource");
        $messageResource = $digitalResourceController->createFromFile($certificatePdfPath);
        $messageResource->archiveId = $archive->archiveId;
        $messageResource->hashAlgorithm = "SHA256";
        $messageResource->hash = \laabs\hash_stream($messageResource->hashAlgorithm, $messageResource->gethandler());

        $archive->digitalResources[] = $messageResource;

        $archive->archiverOrgRegNumber = (string) $message->senderOrgRegNumber;
        $archive->originatorOrgRegNumber = (string) $message->recipientOrgRegNumber;
        $archive->originatorOwnerOrgId = (string) $message->recipientOrg->orgId;

        $archive->serviceLevelReference = $archiveController->useServiceLevel("deposit")->reference;

        $originatorOrgs = [];
        if (!isset($originatorOrgs[$archive->originatorOrgRegNumber])) {
            $orgController = \laabs::newController("organization/organization");
            $originatorOrg = $orgController->getOrgByRegNumber($archive->originatorOrgRegNumber);
            $originatorOrgs[$archive->originatorOrgRegNumber] = $originatorOrg;
        } else {
            $originatorOrg = $originatorOrgs[$archive->originatorOrgRegNumber];
        }

        $archive->originatorOwnerOrgId = $originatorOrg->ownerOrgId;
        $archive->userOrgRegNumbers = $message->originatorOrgRegNumbers;

        $context = array_merge(get_object_vars($message), get_object_vars($archive));
        $filePlanPosition = $archiveController->resolveStoragePath($context);

        try {
            $certificateArchive = $archiveController->deposit($archive, $filePlanPosition);
        } catch (Exception $e) {
            \laabs::newException("lifeCycle/certificate", "error while creating certificate");
        }

        unlink($certificatePdfPath);

        return $certificateArchive;
    }

    /**
     * Create Pdf Certificate
     *
     * @param lifeCycle/Certificate $certificate Certificate object
     *
     * @return string return a pdf as a string
     */
    public function createCertificatePdf($certificate = null)
    {
        $wkhtmltopdf = \laabs::newService('dependency/fileSystem/plugins/wkhtmltopdf');

        $fragment = $this->view->createDocumentFragment();

        $router = new \core\Route\ResourceRouter('lifeCycle/html/automaticCertificate.html');

        $path = $router->getResource()->getRealPath();
        $source = file_get_contents($path);
        $fragment->appendHtml($source);

        $certificate->certificateType = $this->translator->getText($certificate->certificateType);
        $this->view->setSource('logo', \laabs::configuration('presentation.maarchRM')['logo']);
        $this->view->setSource('title', \laabs::configuration('presentation.maarchRM')['title']);
        $this->view->setSource("certificate", $certificate);

        $this->view->translate();
        $this->view->merge($fragment);
        $html = $this->view->saveHtml($fragment);

        $exportDirectory = \laabs\tempdir();
        $htmlFile = $exportDirectory . DIRECTORY_SEPARATOR . \laabs\uniqid() . '.html';
        $pathToPdfFile = $exportDirectory . DIRECTORY_SEPARATOR . \laabs\uniqid() . '.pdf';
        file_put_contents($htmlFile, $html);

        $wkhtmltopdf->send($htmlFile, $pathToPdfFile);

        unlink($htmlFile);

        return $pathToPdfFile;
    }

    /**
     * Create the description object
     * @param object $archive
     */
    public function create($archive)
    {
        $archive->descriptionClass = 'medona/message';
        $archive->descriptionObject = new \stdClass();

        $this->sdoFactory->update($archive);

        return $archive;
    }


    /**
     * Search the description objects
     *
     * @param string $description The search args on description object
     * @param string $text        The search args on text
     * @param array  $args        The search args on archive std properties
     */
    public function search($description = null, $text = null, array $args = [])
    {
        // To do
    }

     /**
     * Read an log with its archive identifier
     * @param id $archiveId
     *
     * @return recordsManagement/log Log with its archive identifier
     */
    public function read($archiveId)
    {
        $archiveController = \laabs::newController("recordsManagement/archive");
        $certificateArchive = $archiveController->read($archiveId);
        $certificateArchive->digitalResources = $archiveController->getDigitalResources($archiveId);

        return $certificateArchive;
    }

    /**
     * Update the description object
     * @param object $archive
     */
    public function update($archive)
    {
        // Not possible
    }

    /**
     * Delete the description object
     * @param id   $archiveId
     * @param bool $deleteDescription
     */
    public function delete($archiveId, $deleteDescription = true)
    {
        // Not implemented yet
    }
}
