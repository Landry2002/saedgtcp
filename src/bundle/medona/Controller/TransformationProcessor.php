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

namespace bundle\medona\Controller;

/**
 * The transformation engine
 *
 * @author Cyril VAZQUEZ <cyril.vazquez@maarch.org>
 */
class TransformationProcessor
{
    /**
     * @var JsonPath
     */
    protected $jsonPath;

    /**
     * @var object
     */
    protected $template;

    /**
     * Constructs a new processor with the given template
     * @param object $template
     */
    public function __construct($template)
    {
        $this->template = $template;
    }

    /**
     * Applies a set of rules on a source object
     *
     * @param object $source
     */
    public function transform($source)
    {
        $this->jsonPath = \laabs::newService('dependency/json/Jsonpath', $source);
        
        return $this->processTemplate($this->template);
    }

    protected function process($instruction, $context = null)
    {
        if ($this->isExpression($instruction)) {
            return $this->processValue($instruction, $context);
        } elseif (is_string($instruction)) {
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

        if (isset($template->properties)) {
            foreach ($template->properties as $name => $property) {
                $target->{$name} = $this->process($property, $context);
            }
        }

        if (isset($template->templateProperties)) {
            foreach ($template->templateProperties as $templateName => $templateProperty) {
                $names = $this->select($templateName, $context);
                $values = $this->select($templateProperty, $context);
                while (current($names)) {
                    $target->{current($names)} = current($values);

                    next($names);
                    next($values);
                }
            }
        }

        return $target;
    }

    protected function processArray($template, $context = null)
    {
        $target = [];

        if (isset($template->items)) {
            if (is_string($template->items)) {
                $target = array_merge($target, $this->select($template->items, $context));
            }

            if (is_object($template->items)) {
                $items = $this->select($template->items->select, $context);

                foreach ($items as $item) {
                    $target[] = $this->process($template->items, $item);
                }
            }
        }

        if (isset($template->templateItems)) {
            foreach ($template->templateItems as $templateItem) {
                $target[] = $this->process($templateItem, $context);
            }   
        }
        
        return $target;
    }

    protected function isExpression($value)
    {
        return (
            is_string($value)
            && (
                (substr($value, 0, 2) == '$.' || substr($value, 0, 2) == '@.')
                || substr($value, 0, 6) == 'CONCAT'
            )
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
