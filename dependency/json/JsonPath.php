<?php
/*
 * Copyright (C) 2021 Maarch
 *
 * This file is part of dependency json.
 *
 * Dependency json is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Dependency json is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Lesser General Public License for more details.
 *
 * You should have received a copy of the GNU Lesser General Public License
 * along with dependency json.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace dependency\json;

/**
 * A jsonPath implementation for PHP
 * Based on https://github.com/Peekmo/JsonPath
 */
class JsonPath
{
    private $data = null;
    private $result = [];
    private $keywords = ['=', ')', '!', '<', '>'];

    public function __construct($data)
    {
        $this->data = $data;
    }

    public function query($expr, $context = null)
    {
        if (is_null($context) || substr($expr, 0, 2) == '$.') {
            $context = $this->data;
        } else {
            $expr = substr_replace($expr, '$.', 0, 2);
        }

        $x = $this->normalize($expr);
                
        if ($x) {
            $expr = preg_replace("/^\\$;/", "", $x);
            $this->trace($expr, $context, "$");
            
            return $this->result;
        }
    }

    // normalize path expression
    private function normalize($expression)
    {
        // Replaces filters by #0 #1...
        $expression = preg_replace_callback(
            array("/[\['](\??\(.*?\))[\]']/", "/\['(.*?)'\]/"),
            array(&$this, "tempFilters"),
            $expression
        );

        // ; separator between each elements
        $expression = preg_replace(
            array("/'?\.'?|\['?/", "/;;;|;;/", "/;$|'?\]|'$/"),
            array(";", ";..;", ""),
            $expression
        );

        // Restore filters
        $expression = preg_replace_callback("/#([0-9]+)/", array(&$this, "restoreFilters"), $expression);
        $this->result = array(); // result array was temporarily used as a buffer ..

        return $expression;
    }

    /**
     * Pushs the filter into the list
     * @param string $filter
     * @return string
     */
    private function tempFilters($filter)
    {
        $f = $filter[1];
        $elements = explode('\'', $f);

        // Hack to make "dot" works on filters
        for ($i=0, $m=0; $i<count($elements); $i++) {
            if ($m%2 == 0) {
                if ($i > 0 && substr($elements[$i-1], 0, 1) == '\\') {
                    continue;
                }

                $e = explode('.', $elements[$i]);
                $str = ''; $first = true;
                foreach ($e as $substr) {
                    if ($first) {
                        $str = $substr;
                        $first = false;
                        continue;
                    }

                    $end = null;
                    if (false !== $pos = $this->strpos_array($substr, $this->keywords)) {
                        list($substr, $end) = array(substr($substr, 0, $pos), substr($substr, $pos, strlen($substr)));
                    }

                    $str .= '[' . $substr . ']';
                    if (null !== $end) {
                        $str .= $end;
                    }
                }
                $elements[$i] = $str;
            }

            $m++;
        }

        return "[#" . (array_push($this->result, implode('\'', $elements)) - 1) . "]";
    }

    /**
     * Get a filter back
     * @param string $filter
     * @return mixed
     */
    private function restoreFilters($filter)
    {
        return $this->result[$filter[1]];
    }

    /**
     * Builds json path expression
     * @param string $path
     * @return string
     */
    private function asPath($path)
    {
        $expr = explode(";", $path);
        $fullPath = "$";
        for ($i = 1, $n = count($expr); $i < $n; $i++) {
            $fullPath .= preg_match("/^[0-9*]+$/", $expr[$i]) ? ("[" . $expr[$i] . "]") : ("['" . $expr[$i] . "']");
        }

        return $fullPath;
    }

    private function store($p, $v)
    {
        if ($p) {
            $this->result[] = $v;
        }

        return !!$p;
    }

    private function trace($expr, $val, $path)
    {
        if ($expr !== "") {
            $x = explode(";", $expr);
            $loc = array_shift($x);
            $x = implode(";", $x);

            if (is_array($val) && array_key_exists($loc, $val)) {
                $this->trace($x, $val[$loc], $path . ";" . $loc);
            }
            else if (is_object($val) && property_exists($val, $loc)) {
                $this->trace($x, $val->{$loc}, $path . ";" . $loc);
            }
            else if ($loc == "*") {
                $this->walk($loc, $x, $val, $path, array(&$this, "_callback_03"));
            }
            else if ($loc === "..") {
                $this->trace($x, $val, $path);
                $this->walk($loc, $x, $val, $path, array(&$this, "_callback_04"));
            }
            else if (preg_match("/^\(.*?\)$/", $loc)) { // [(expr)]
                $this->trace($this->evalx($loc, $val, substr($path, strrpos($path, ";") + 1)) . ";" . $x, $val, $path);
            }
            else if (preg_match("/^\?\(.*?\)$/", $loc)) { // [?(expr)]
                $this->walk($loc, $x, $val, $path, array(&$this, "_callback_05"));
            }
            else if (preg_match("/^(-?[0-9]*):(-?[0-9]*):?(-?[0-9]*)$/", $loc)) { // [start:end:step]  phyton slice syntax
                $this->slice($loc, $x, $val, $path);
            }
            else if (preg_match("/,/", $loc)) { // [name1,name2,...]
                for ($s = preg_split("/'?,'?/", $loc), $i = 0, $n = count($s); $i < $n; $i++)
                    $this->trace($s[$i] . ";" . $x, $val, $path);
            }
        } else {
            $this->store($path, $val);
        }
    }

    private function _callback_03($m, $l, $x, $v, $p)
    {
        $this->trace($m . ";" . $x, $v, $p);
    }


    private function _callback_04($m, $l, $x, $v, $p)
    {
        if (is_array($v)) {
            if (is_array($v[$m]) || is_object($v[$m])) {
                $this->trace("..;" . $x, $v[$m], $p . ";" . $m);
            }
        } elseif (is_object($v)) {
            if (is_array($v->{$m}) || is_object($v->{$m})) {
                $this->trace("..;" . $x, $v->{$m}, $p . ";" . $m);
            }
        }
    }

    private function _callback_05($m, $l, $x, $v, $p)
    {
        if ($this->evalx(preg_replace("/^\?\((.*?)\)$/", "$1", $l), $v[$m])) {
            $this->trace($m . ";" . $x, $v, $p);
        }
    }

    private function walk($loc, $expr, $val, $path, $f)
    {
        if ($val) {
            foreach ($val as $m => $v) {
                call_user_func($f, $m, $loc, $expr, $val, $path);
            }
        }
    }

    private function slice($loc, $expr, $v, $path)
    {
        $s = explode(":", preg_replace("/^(-?[0-9]*):(-?[0-9]*):?(-?[0-9]*)$/", "$1:$2:$3", $loc));
        $len = count($v);
        $start = (int)$s[0] ? $s[0] : 0;
        $end = (int)$s[1] ? $s[1] : $len;
        $step = (int)$s[2] ? $s[2] : 1;
        $start = ($start < 0) ? max(0, $start + $len) : min($len, $start);
        $end = ($end < 0) ? max(0, $end + $len) : min($len, $end);
        for ($i = $start; $i < $end; $i += $step) {
            $this->trace($i . ";" . $expr, $v, $path);
        }
    }

    /**
     * @param string $x filter
     * @param array $v node
     *
     * @param string $vname
     * @return string
     */
    private function evalx($x, $v, $vname = null)
    {
        $name = "";
        $expr = preg_replace(array("/\\$/", "/@/"), array("\$this->data", "\$v"), $x);

        if (is_object($v)) {
            $expr = preg_replace("#\[([a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*)\]#", "->$1", $expr);
        } else {
            $expr = preg_replace("#\[([a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*)\]#", "['$1']", $expr);
        }
        
        $res = eval("\$name = $expr;");

        if ($res === false) {
            print("(jsonPath) SyntaxError: " . $expr);
        } else {
            return $name;
        }
    }

    private function toObject($array)
    {
        //$o = (object)'';
        $o = new \stdClass();

        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $value = $this->toObject($value);
            }

            $o->$key = $value;
        }

        return $o;
    }

    /**
     * Search one of the given needs in the array
     * @param string $haystack
     * @param array $needles
     * @return bool|string
     */
    private function strpos_array($haystack, array $needles)
    {
        $closer = 10000;
        foreach($needles as $needle) {
            if (false !== $pos = strpos($haystack, $needle)) {
                if ($pos < $closer) {
                    $closer = $pos;
                }
            }
        }

        return 10000 === $closer ? false : $closer;
    }
}
