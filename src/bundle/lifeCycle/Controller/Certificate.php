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

    /**
     * Constructor
     * @param \dependency\sdo\Factory                      $sdoFactory The sdo factory
     * @param \dependency\localisation\TranslatorInterface $translator Translator
     */
    public function __construct(
        \dependency\sdo\Factory $sdoFactory,
        \dependency\localisation\TranslatorInterface $translator
    ) {
        $this->sdoFactory = $sdoFactory;
        $this->translator = $translator;
        $this->translator->setCatalog('certificate/messages');
    }

    public function createCertificate($message)
    {
        $certificate = \laabs::newMessage("lifeCycle/Certificate");
        $certificate->archiverOrgRegNumber = $message->senderOrgRegNumber;
        $certificate->archiverDisplayName = $message->senderOrgName;
        if (!empty($message->unitIdentifier)) {
            foreach ($message->unitIdentifier as $unitIdentifier) {
                $certificate->archiveUnits[] = [
                    "archiveId" => $unitIdentifier->objectId
                ];
            }
        }
        $certificate->certificateType = $message->type;
        $certificate->certificationDate = \laabs::newTimestamp();
        $pdf = $this->createCertificatePdf($certificate);
        $certificateArchive = $this->sendCertificate($message, $pdf);

        return $certificateArchive->archiveId;
    }

    public function sendCertificate($message, string $certificate)
    {
        $archiveController = \laabs::newController("recordsManagement/archive");
        $archive = $archiveController->newArchive();
        $archive->descriptionClass = 'lifeCycle/Certificate';

        $digitalResourceController = \laabs::newController("digitalResource/digitalResource");
        $messageResource = $digitalResourceController->createFromContents($certificate);
        $messageResource->archiveId = $archive->archiveId;
        $messageResource->puid = "fmt/17";
        $messageResource->mimetype = "application/pdf";
        $digitalResourceController->getHash($messageResource, "SHA256");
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

        $context = array_merge(get_object_vars($message), get_object_vars($archive));
        $filePlanPosition = $archiveController->resolveStoragePath($context);


        return $archiveController->deposit($archive, $filePlanPosition);
    }

    /**
     * Create Pdf Certificate
     *
     * @param lifeCycle/Certificate $certificate Certificate object
     *
     * @return string return a pdf as a string
     */
    public function createCertificatePdf($certificate)
    {
        $logoPath = dirname(getcwd()) . '/src/presentation/maarchRM/Resources/public/img/RM.jpg';
        $title = \laabs::configuration('presentation.maarchRM')['title'];

        $fpdf = \laabs::newService('dependency/PDF/Factory')->getFpdf();
        $fpdf->AddPage();
        $fpdf->Image($logoPath, 10, 12, 20);
        $fpdf->SetFont('Arial', '', 20);
        $fpdf->SetX(40);
        $fpdf->Write(10, utf8_decode($this->translator->getText($certificate->certificateType)));
        $fpdf->Ln();

        $fpdf->setY($fpdf->GetY() + 20);
        $fpdf->SetFont('Arial', 'B', 12);
        $fpdf->Write(12, utf8_decode($this->translator->getText("Archiver : ")));
        $fpdf->SetFont('Arial', '', 12);
        $fpdf->Write(12, utf8_decode($certificate->archiverDisplayName));
        $fpdf->Ln();

        // $fpdf->setY($fpdf->GetY() + 20);
        $fpdf->SetFont('Arial', 'B', 12);
        $fpdf->Write(12, utf8_decode($this->translator->getText("Operation Type : ")));
        $fpdf->SetFont('Arial', '', 12);
        $fpdf->Write(12, utf8_decode($certificate->certificateType));
        $fpdf->Ln();

        $fpdf->SetFont('Arial', 'B', 12);
        $fpdf->Write(12, utf8_decode($this->translator->getText("Related archive(s) : ")));
        $fpdf->Ln();
        $fpdf->SetFont('Arial', '', 12);
        foreach ($certificate->archiveUnits as $archiveUnit) {
            $fpdf->SetX(15);
            $fpdf->Write(12, utf8_decode($this->translator->getText("Identifier : ") . $archiveUnit['archiveId']));
            $fpdf->Ln();
        }

        // $fpdf->setY($fpdf->GetY() + 20);
        $fpdf->SetFont('Arial', 'B', 12);
        $fpdf->Write(12, utf8_decode($this->translator->getText("Operation date : ")));
        $fpdf->SetFont('Arial', '', 12);
        $fpdf->Write(12, utf8_decode($certificate->certificationDate));
        $fpdf->Ln();

        return $fpdf->Output('S');
        // $fpdf->Output('F', '/var/www/laabs/data/maarchRM/tmp/test.pdf', true);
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
