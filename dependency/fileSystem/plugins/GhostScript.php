<?php
/*
 * Copyright (C) 2022 Maarch
 *
 * This file is part of dependency fileSystem.
 *
 * Dependency fileSystem is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Dependency fileSystem is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with dependency fileSystem. If not, see <http://www.gnu.org/licenses/>.
 */

namespace dependency\fileSystem\plugins;

/**
 * Class for PDF-A conversion with GhostScript
 *
 * @package Dependency/fileSystem
 */
class GhostScript implements \dependency\fileSystem\conversionInterface
{
    protected $ghostScriptExecutable;

    public function __construct($ghostScriptExecutable)
    {
        $this->ghostScriptExecutable = $ghostScriptExecutable;
    }

    public function convert($srcfile, $options = null)
    {
        $psFile = $this->convertPdfToPs($srcfile);

        $pdfAfile = $this->convertPsToPdf($psFile, $options);

        return $pdfAfile;
    }

    public function convertPdfToPs($srcfile, $options = null)
    {
        $filename = pathinfo($srcfile, PATHINFO_FILENAME);
        $psfile = \laabs::getTmpDir().DIRECTORY_SEPARATOR.$filename.'.ps';

        $tokens = array('"'.$this->ghostScriptExecutable.'"');
        $tokens[] = "-dBATCH";
        $tokens[] = "-dNOPAUSE";
        $tokens[] = '-sDEVICE=ps2write';

        $tokens[] = '-sOutputFile="'.$psfile.'"';
        $tokens[] = '"'.$srcfile.'"';
        $tokens[] = '2>&1';

        $command = implode(' ', $tokens);

        $output = array();
        $return = null;
        $this->errors = array();

        exec($command, $output, $return);
        
        if (file_exists($psfile)) {
            return $psfile;
        }

        throw new \dependency\fileSystem\Exception("error during conversion $command", $return, null, $output);
    }

    public function convertPsToPdf($srcfile, $options = null)
    {
        $filename = pathinfo($srcfile, PATHINFO_FILENAME);
        $outfile = \laabs::getTmpDir().DIRECTORY_SEPARATOR.$filename.'.pdf';

        $tokens = array('"'.$this->ghostScriptExecutable.'"');
        $tokens[] = "-dBATCH";
        $tokens[] = "-dNOPAUSE";
        $tokens[] = "-sDEVICE=pdfwrite";

        $tokens[] = "-dPDFSETTINGS=/prepress";
        $tokens[] = "-dNOOUTERSAVE";
        $tokens[] = "-sColorConversionStrategy=UseDeviceIndependentColor";
        $tokens[] = "-sProcessColorModel=DeviceRGB";
        $tokens[] = "-dPDFA";
        $tokens[] = "-sPDFACompatibilityPolicy=1";

        $tokens[] = '-sOutputFile="'.$outfile.'"';
        $tokens[] = '"'.$srcfile.'"';
        $tokens[] = '2>&1';

        $command = implode(' ', $tokens);

        $output = array();
        $return = null;
        $this->errors = array();

        exec($command, $output, $return);
        
        if (file_exists($outfile)) {
            return $outfile;
        }

        throw new \dependency\fileSystem\Exception("error during conversion $command", $return, null, $output);
    }

    public function getSoftwareName()
    {
        return "GhostScript";
    }

    public function getSoftwareVersion()
    {
        $tokens = array('"'.$this->ghostScriptExecutable.'"');
        $tokens[] = "-dBATCH";
        $tokens[] = "-dNOPAUSE";

        $tokens[] = "-v";
        $tokens[] = '2>&1';

        $command = implode(' ', $tokens);

        $output = array();
        $return = null;
        $this->errors = array();

        exec($command, $output, $return);

        if ($return === 0) {
            return explode(' ', $output[0])[2];
        } 

        throw new \dependency\fileSystem\Exception("error during the recuperation of the software version", $return, null, $output);    
    }
}
