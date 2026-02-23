<?php

/**
 * Copyright (C) 2023 Maarch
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
    public $values = [];

    /**
     * Compares a new Diff with arbitrary changes
     */
    public function compare($a, $b): array
    {
        switch (gettype($a)) {
            case 'string':
            case 'boolean':
            case 'integer':
            case 'double':
            case 'NULL':
                $this->diffScalar($a, $b);
                break;
            case 'Date':
            case 'DateTime':
                $a = $a?->format('Y-m-d H:i:s');
                $b = $b?->format('Y-m-d H:i:s');
                $this->diffScalar($a, $b);
                break;
            case 'array':
                $this->diffAssoc($a, $b);
                break;
            case 'object':
                switch (get_class($a)) {
                    case 'core\Type\Date':
                    case 'core\Type\DateTime':
                        $a = $a?->format('Y-m-d H:i:s');
                        $b = $b?->format('Y-m-d H:i:s');
                        $this->diffScalar($a, $b);
                        break;
                    default:
                        $this->diffAssoc(get_object_vars($a), get_object_vars($b));
                        break;
                }
                break;
        }
        return $this->values;
    }

    protected function diffScalar($a, $b)
    {
        if ($a != $b) {
            $this->values[] = ['remove', null, $a];
            $this->values[] = ['add', null, $b];
        }
    }

    protected function diffArray($a, $b)
    {
        $this->diffAssoc($a, $b);
    }

    protected function diffAssoc($a, $b)
    {
        foreach ($a as $key => $aItem) {
            if (is_null($b)) {
                $this->values[] = ['remove', $key, $a[$key]];

                continue;
            }
            if (!array_key_exists($key, $b)) {
                $this->values[] = ['remove', $key, $a[$key]];

                continue;
            }

            if (is_null($a[$key]) && is_null($b[$key])) {
                continue;
            }
            if (is_null($a[$key])) {
                foreach ($b as $key => $bItem) {
                    if (!array_key_exists($key, $a)) {
                        $this->values[] = ['add', $key, $bItem];
                    }
                }
            }

            if (is_null($b[$key])) {
                $this->values[] = ['remove', $key, $a[$key]];
                continue;
            }
            $itemDiff = new Diff();
            $itemDiff->compare($a[$key], $b[$key]);
            if (!empty($itemDiff)) {
                if (!empty($itemDiff->values)) {
                    $this->values[] = ['modification', $key, $itemDiff];
                }
            }
        }

        if (!is_null($b)) {
            foreach ($b as $key => $bItem) {
                if (!array_key_exists($key, $a)) {
                    $this->values[] = ['add', $key, $bItem];
                }
            }
        }
    }

    /**************************************************************************
                                ITERATOR AGGREGATE
    **************************************************************************/
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->values);
    }

    /**************************************************************************
                                   ARRAY ACCESS
    **************************************************************************/
    public function offsetExists($offset): bool
    {
        return isset($this->values[$offset]);
    }

    public function offsetGet($offset): mixed
    {
        return $this->values[$offset];
    }

    public function offsetSet($offset, $value): void
    {
        if (!empty($offset)) {
            $this->values[$offset] = $value;
        } else {
            $this->values[] = $value;
        }
    }

    public function offsetUnset($offset): void
    {
        unset($this->values[$offset]);
    }

    /**************************************************************************
                                    COUNTABLE
    **************************************************************************/
    public function count(): int
    {
        return count($this->values);
    }

    /**************************************************************************
                                     STRINGIFY
    **************************************************************************/
    public function __toString()
    {
        return implode(PHP_EOL, $this->values);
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
                case 'modification':
                    $difflines = [];
                    next($lines);
                    while (($line = current($lines)) && $line[0] == ' ') {
                        $difflines[] = substr($line, 1);
                        next($lines);
                    }
                    $value->load($difflines);
                    break;

                case 'add':
                case 'remove':
                case ' ':
                    next($lines);
            }

            $this->values[] = new Change($type, $index, $value);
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
                $line = substr($line, strlen($il) + 1);

                // Get the index
                $index = substr(strtok(''), 1, $il);
                $line = substr($line, strlen($index) + 3);
                break;

            case '[':
                $index = strtok(']');
                $from = strtok($index, ' ');
                $to = strtok('');
                $line = substr($line, strlen($index) + 1);
                break;

            case 'i':
                $index = (int) strtok(';');
                $line = substr($line, strlen($index) + 1);
                break;
        }

        $value = new Diff();
        if (!empty($line)) {
            $value = unserialize($line);
        }

        return [$type, $index, $value];
    }
}
