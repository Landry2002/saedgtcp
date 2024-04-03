<?php
/*
 * Copyright (C) 2015 Maarch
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
 * along with dependency fileSystem.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace dependency\fileSystem\plugins;

use ZipArchive;
use RecursiveDirectoryIterator, RecursiveIteratorIterator, FilesystemIterator; 

/**
 * Class for a file in file system
 *
 * @package Dependency/fileSystem
 */
class zip
{
    protected $executable;

    public function __construct($zipExecutable = false)
    {
        if (!$zipExecutable) {
            $this->executable = "7z";
        } else {
            $this->executable = $zipExecutable;
        }
        $locale = 'fr_FR.UTF-8';
        setlocale(LC_ALL, $locale);
        putenv('LC_ALL=' . $locale);
    }

    public function add($archive, $filename)
    {
        switch ($this->executable) {
            case 'zip':
                break;
            
            case 'php_zip':
                return $this->addPhpZip($archive, $filename);

            default:
                return $this->add7z($archive, $filename);
        }
    }

    public function extract($archive, $outdir, $filename = null)
    {
        switch ($this->executable) {
            case 'zip':
                break;
            
            case 'php_zip':
                return $this->extractPhpZip($archive, $outdir, $filename);

            default:
                return $this->extract7z($archive, $outdir, $filename);
        }
    }

    public function contents($archive)
    {
        switch ($this->executable) {
            case 'zip':
                return false;
            
            case 'php_zip':
                return false;

            default:
                return $this->contents7z($archive, $outdir, $filename);
        }
    }

    protected function addPhpZip($archive, $filename)
    {
        $zip = new ZipArchive();
        $opened = $zip->open($archive, ZipArchive::CREATE);
        
        if (!$opened) {
            throw new \dependency\fileSystem\Exception('Can not open zip file for add');
        }

        if (substr($filename, -1) == '*') {
            $dir = dirname($filename);
            $fileinfos = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $dir,
                    FilesystemIterator::SKIP_DOTS
                ),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($fileinfos as $fileinfo) {
                $filename = $fileinfo->getPathname();
                $basename = $fileinfo->getBasename();
                $relname = substr($filename, strlen($dir)+1);               
                if ($fileinfo->isDir()) {
                    $zip->addEmptyDir($relname.'/');
                } elseif ($fileinfo->isFile()) {
                    $zip->addFile($filename, $relname);
                }
            }
        } else {
            if (!is_file($filename)) {
                throw new \dependency\fileSystem\Exception('Can not add file');
            }

            $zip->addFile($filename);
        }

        $zip->close();
        
        return true;
    }

    protected function add7z($archive, $filename)
    {
        $tokens = array('"' . $this->executable . '"');
        $tokens[] = "a";
        $tokens[] = '"' . $archive . '"';
        $tokens[] = '"' . $filename . '"';

        $command = implode(' ', $tokens);
        $output = array();
        $return = null;
        $this->errors = array();

        exec($command, $output, $return);

        if ($return === 0) {
            return true;
        } else {
            $message = $this->handleError($return);
            // Output hidden for security reason (https://forge.maarch.org/issues/21936), uncomment for debug
            // throw new \dependency\fileSystem\Exception($message, $return, null, $output);
            throw new \dependency\fileSystem\Exception($message, $return, null);
        }
    }

    protected function extractPhpZip($archive, $outdir, $filename = null)
    {
        $zip = new ZipArchive();
        $opened = $zip->open($archive);

        if (!$opened) {
            throw new \dependency\fileSystem\Exception('Can not open zip file for add');
        }

        if (!is_dir($outdir)) {
            throw new \dependency\fileSystem\Exception('Can not write in output dir');
        }

        $zip->extractTo($outdir, $filename);
        $zip->close();
        
        return true;
    }

    /**
     * Extract a compressed archive
     *
     * @param string $archive  The path of the compressed archive
     * @param string $outdir   The directory where the compressed archive is extract
     * @param string $filename The file to extract in the compressed archive
     * @param array  $options
     * @param string $command  The command to use.
     *      "e" (default value) extract files from archive (without using directory names)
     *      "x" extract files with full paths
     *
     * @return boolean
     * @throws \dependency\fileSystem\Exception
     */
    protected function extract7z($archive, $outdir, $filename = false)
    {
        $tokens = array('"' . $this->executable . '"');
        $tokens[] = 'x';
        $tokens[] = '"' . $archive . '"';
        $tokens[] = '-o"' . $outdir . '"';
        //$tokens[] = '-scsUTF-8';
        $tokens[] = '-sccUTF-8';
        if ($filename) {
            $tokens[] = '"' . $filename . '"';
        }

        $command = implode(' ', $tokens);

        $output = array();
        $return = null;

        exec($command, $output, $return);

        /*var_dump($command);
        var_dump($output);
        var_dump($return);*/

        if ($return === 0) {
            return true;
        } else {
            $message = $this->handleError($return);
            // Output hidden for security reason (https://forge.maarch.org/issues/21936), uncomment for debug
            // throw new \dependency\fileSystem\Exception($message, $return, null, $output);
            throw new \dependency\fileSystem\Exception($message, $return, null);
        }
    }

    protected function contents7z($archive)
    {
        $tokens = array('"' . $this->executable . '"');
        $tokens[] = "l";
        $tokens[] = '"' . $archive . '"';
        $tokens[] = '-scsUTF-8';

        $command = implode(' ', $tokens);

        $output = array();
        $return = null;

        exec($command, $output, $return);

        //var_dump($command);
        //var_dump($output);
        //var_dump($return);
        $contents = array();
        for ($line = 16, $end = count($output) - 2; $line < $end; $line++) {
            $contents[] = substr($output[$line], 53);
        }

        if ($return === 0) {
            return $contents;
        } else {
            $message = $this->handleError($return);
            // Output hidden for security reason (https://forge.maarch.org/issues/21936), uncomment for debug
            // throw new \dependency\fileSystem\Exception($message, $return, null, $output);
            throw new \dependency\fileSystem\Exception($message, $return, null);
        }
    }

    protected function handleError($return)
    {
        switch ($return) {
            case 1:
                return "Warning: Some files could not be processed. See zip dependency for more informations.";

            case 2:
                return "Error: Unable to process the command. See zip dependency for more informations.";

            case 7:
                return "Command line error.";

            case 8:
                return "Not enough memory for operation.";

            case 255:
                return "User stopped the process.";

            default:
                return "Unknown error.";
        }
    }
}
