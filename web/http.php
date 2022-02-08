<?php
/*
 * Copyright (C) 2015 Maarch
 *
 * This file is part of Laabs.
 *
 * Laabs is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Laabs is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with Laabs.  If not, see <http://www.gnu.org/licenses/>.
 */

// Require base script
require_once('../core/laabs.php');

laabs::init();

$seda2ArchiveTransferController = \laabs::newController('seda2/ArchiveTransfer');
$medonaArchiveTransferController = \laabs::newController('medona/ArchiveTransfer');
$sdo = \laabs::newService('dependency/sdo/Factory');


$rules = json_decode(file_get_contents('../data/maarchRM/profiles/facture.json'))->inputs->seda2_2;
$processor = \laabs::newService('dependency/transformation/Processor', $rules);


$message = $sdo->read('medona/message', 'MaarchRMAP_r32y2f-idih-pic1vz');
$medonaArchiveTransferController->loadData($message);

$res = $seda2ArchiveTransferController->process($message);

$res0 = $res[0]['archive_1'];
$res0->archivalProfileReference = 'facture';
$res0->descriptionObject->keyword[1] = clone $res0->descriptionObject->keyword[0];
$res0->descriptionObject->keyword[1]->keywordContent = "TEST";
$res0->descriptionObject->keyword[1]->keywordType = "name";


$jsonPath = \laabs::newService('dependency/json/Jsonpath', $res0->descriptionObject);
var_dump($jsonPath->query("$.keyword.*.keywordContent"));

var_dump($processor->transform($res0->descriptionObject));
exit;


var_dump($archiveUnit);


exit;
switch (true) {
    // OpenAPI and other utils
    case (pathinfo($_SERVER['SCRIPT_NAME'], PATHINFO_FILENAME) == 'openapi'):
        switch (pathinfo($_SERVER['SCRIPT_NAME'], PATHINFO_EXTENSION)) {
            case 'json':
                require_once '../core/Openapi.php';
                $openapi = new core\Openapi();
                $body = json_encode($openapi, JSON_PRETTY_PRINT + JSON_UNESCAPED_SLASHES);
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Length: '.strlen($body));
                echo $body;
                break;
        }
        break;

    // Uri is a static resource
    case (strrpos($_SERVER['SCRIPT_NAME'], ".")):
        \core\Kernel\StaticKernel::start();
        \core\Kernel\StaticKernel::run();
        \core\Kernel\StaticKernel::end();
        break;

    // Instance has a view
    case !\laabs::isServiceClient():
        \core\Kernel\PresentationKernel::start();
        \core\Kernel\PresentationKernel::run();
        \core\Kernel\PresentationKernel::end();
        break;

    // Instance is a service provider
    case \laabs::isServiceClient():
    default:
        \core\Kernel\ServiceKernel::start();
        \core\Kernel\ServiceKernel::run();
        \core\Kernel\ServiceKernel::end();
}
