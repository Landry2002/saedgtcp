<?php
/**
 * Copyright (C) 2017 Maarch
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */
namespace dependency\diff;

/**
 * Diff engine for arrays
 *
 * @package Diff
 * @author Cyril Vazquez
 */
class Diff implements \IteratorAggregate, \ArrayAccess, \Countable
{
    /**
     * @var array
     */
    protected $value = [];

    /**
     * Compares a new Diff with arbitrary changes
     */
    public function compare($a, $b)
    {
        switch (gettype($a)) {
            case 'string':
            case 'boolean':
            case 'integer':
            case 'double':
            case 'NULL':
                $this->diffScalar($a, $b);
                break;

            case 'array':
                $this->diffArray($a, $b);
                break;

            case 'object':
                $this->diffAssoc(get_object_vars($a), get_object_vars($b));
                break;
        }
    }

    protected function diffScalar($a, $b)
    {
        if ($a != $b) {
            $this->value[] = ['-', null, $a];
            $this->value[] = ['+', null, $b];
        }
    }

    protected function diffArray($a, $b)
    {
        $this->diffAssoc($a, $b);
    }

    protected function diffAssoc($a, $b)
    {
        foreach ($a as $key => $aItem) {
            if (!array_key_exists($key, $b)) {
                $this->value[] = ['-', $key, $a[$key]];

                continue;
            }

            $itemDiff = new Diff();
            $itemDiff->compare($a[$key], $b[$key]);
            if (count($itemDiff)) {
                $this->value[] = ['!', $key, $itemDiff];
            }
        }

        foreach ($b as $key => $bItem) {
            if (!array_key_exists($key, $a)) {
                $this->value[] = ['+', $key, $bItem];
            }
        }
    }

    /**************************************************************************
                                ITERATOR AGGREGATE
    **************************************************************************/
    public function getIterator()
    {
        return new \ArrayIterator($this->value);
    }

    /**************************************************************************
                                   ARRAY ACCESS
    **************************************************************************/
    public function offsetExists($offset)
    {
        return isset($this->value[$offset]);
    }

    public function offsetGet($offset)
    {
        return $this->value[$offset];
    }

    public function offsetSet($offset, $value)
    {
        if (!empty($offset)) {
            $this->value[$offset] = $value;
        } else {
            $this->value[] = $value;
        }
    }

    public function offsetUnset($offset)
    {
        unset($this->value[$offset]);
    }

    /**************************************************************************
                                    COUNTABLE
    **************************************************************************/
    public function count()
    {
        return count($this->value);
    }

    /**************************************************************************
                                     STRINGIFY
    **************************************************************************/
    public function __toString()
    {
        return implode(PHP_EOL, $this->value);
    }

    /**
     * Loads a diff string
     * @param string|array $lines
     */
    public function load($lines)
    {
        if (is_string($lines)) {
            $lines = explode(PHP_EOL, $lines);
        }

        while (($line = current($lines)) !== false) {
            list($type, $index, $value) = $this->parseLine($line);
            
            switch ($type) {
                case '!':
                    $difflines = [];
                    next($lines);
                    while (($line = current($lines)) && $line[0] == ' ') {
                        $difflines[] = substr($line, 1);
                        next($lines);
                    }
                    $value->load($difflines);
                    break;

                case '+':
                case '-':
                case ' ':
                    next($lines);
            }
            
            $this->value[] = new Change($type, $index, $value);
        }
    }

    protected function parseLine($line)
    {
        $parser = [];
        // Index 0 is the change type
        $type = $line[0];
        $line = substr($line, 1);
        
        // Token 1 is the index type
        $it = $line[0];
        $line = substr($line, 1);
        switch ($it) {
            case 's':
                // Get the length of the index string value
                $il = strtok($line, ':');
                $line = substr($line, strlen($il)+1);    

                // Get the index
                $index = substr(strtok(''), 1, $il);
                $line = substr($line, strlen($index)+3);  
                break;

            case '[':
                $index = strtok(']');
                $from = strtok($index, ' ');
                $to = strtok('');
                $line = substr($line, strlen($index)+1);
                break;

            case 'i':
                $index = (int) strtok(';');
                $line = substr($line, strlen($index)+1);
                break;
        }

        $value = new Diff();
        if (!empty($line)) {
            $value = unserialize($line);
        }

        return [$type, $index, $value];
    }
}
