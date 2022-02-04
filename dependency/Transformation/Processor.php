<?php

/*
 * Copyright (C) 2022 Maarch
 *
 * This file is part of Maarch RM.
 *
 * Maarch RM is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Maarch RM is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Maarch RM. If not, see <http://www.gnu.org/licenses/>.
 */

namespace dependency\Transformation;

/**
 * The transformation engine
 *
 * @author Cyril VAZQUEZ <cyril.vazquez@maarch.org>
 */
class Processor
{
    /**
     * @var JsonPath
     */
    protected $jsonPath;

    /**
     * @var mixed
     */
    protected $source;

    /**
     * Applies a set of rules on a source object
     *
     * @param object $source
     * @param object $template
     */
    public function transform($template, $source)
    {
        $this->jsonPath = \laabs::newService('dependency/json/Jsonpath', $source);
        
        return $this->process($template);
    }

    protected function process($instruction, $context = null)
    {
        if (is_string($instruction)) {
            if (substr($instruction, 0, 2) == '$.' || substr($instruction, 0, 2) == '@.') {
                return $this->processValue($instruction, $context);
            }

            return $instruction;
        }

        return $this->processTemplate($instruction, $context);
    }

    protected function processTemplate($template, $context = null)
    {
        switch ($template->type) {
            case 'object':
                return $this->processObject($template, $context);

            case 'array':
                return $this->processArray($template, $context);
        }
    }

    protected function processObject($template, $context = null)
    {
        $target = (object) [];

        if (isset($template->select)) {
            $items = $this->select($template->select, $context);
        } else {
            $items = [$context]; 
        }

        if (isset($template->properties)) {
            foreach ($template->properties as $name => $property) {
                if (!$this->isExpression($name)) {
                    $target->{$name} = $this->process($property, $context);
                } else {
                    foreach ($items as $item) {
                        $pname = $this->process($name, $item);
                        $pvalue = $this->process($property, $item);

                        $target->{$pname} = $pvalue;
                    }
                }
            }
        }

        return $target;
    }

    protected function processTemplateProperties($templates, $target, $context = null)
    {
        foreach ($templates as $template) {
           
            
        }
    }

    protected function processArray($template, $context = null)
    {
        $items = $this->select($template->select, $context);

        if (!isset($template->items)) {
            return $items;
        }

        $target = [];
        foreach ($items as $item) {
            $target[] = $this->process($template->items, $item);
        }
        
        return $target;
    }

    protected function isExpression($value)
    {
        return (
            is_string($value)
            && (substr($value, 0, 2) == '$.' || substr($value, 0, 2) == '@.')
        );
    }

    protected function processValue($path, $context = null)
    {
        $results = $this->jsonPath->query($path, $context);

        return reset($results);
    }

    protected function select($path, $context = null)
    {
        return $this->jsonPath->query($path, $context);
    }
}
