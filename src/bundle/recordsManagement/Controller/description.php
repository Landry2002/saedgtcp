<?php
/*
 * Copyright (C) 2015 Maarch
 *
 * This file is part of bundle recordsManagement.
 *
 * Bundle recordsManagement is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Bundle recordsManagement is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with bundle recordsManagement.  If not, see <http://www.gnu.org/licenses/>.
 */
namespace bundle\recordsManagement\Controller;

/**
 * Control of the recordsManagement archive description
 *
 * @package RecordsManagement
 * @author  Cyril VAZQUEZ <cyril.vazquez@maarch.org>
 */
class description implements \bundle\recordsManagement\Controller\archiveDescriptionInterface
{
    protected $sdoFactory;
    protected $fuzzyDateSearchFields;
    protected $fuzzyIdSearchFields;

    /**
     * Constructor
     * @param \dependency\sdo\Factory $sdoFactory
     *
     * @return void
     */
    public function __construct(
        \dependency\sdo\Factory $sdoFactory,
        $fuzzyDateSearchFields = [],
        $fuzzyIdSearchFields = []
    ) {
        $this->sdoFactory = $sdoFactory;
        $this->fuzzyDateSearchFields = $fuzzyDateSearchFields;
        $this->fuzzyIdSearchFields = $fuzzyIdSearchFields;
    }

    /**
     * Create the description
     * @param obejct $archive  The described archive
     * @param string $fullText The archive fullText
     *
     * @return bool The result of the operation
     */
    public function create($archive, $fullText = false)
    {
        $descriptionObject = \laabs::newInstance('recordsManagement/description');
        $descriptionObject->archiveId = $archive->archiveId;

        if (!empty($archive->archiveName)) {
            $descriptionObject->text = $this->convertReturnCharToSpace($archive->archiveName).' ';
        }
        if (!empty($archive->originatorArchiveId)) {
            $descriptionObject->text .= $this->convertReturnCharToSpace($archive->originatorArchiveId).' ';
        }
        if (!empty($archive->originatingDate)) {
            $descriptionObject->text .= $this->convertReturnCharToSpace($archive->originatingDate).' ';
        }

        $descriptionObject->text .= $this->convertReturnCharToSpace($this->getText($archive->descriptionObject));

        if ($fullText) {
            // Substring fulltext return in order to be sure indexation is realized.
            // Postgresql tsvector length must be less  than 1 Mo
            // cf https://www.postgresql.org/docs/current/textsearch-limitations.html
            $descriptionObject->text .= PHP_EOL . substr($this->convertReturnCharToSpace($fullText), 0, 9000);
        }

        $descriptionObject->description = json_encode($archive->descriptionObject);
        $archive->description = $descriptionObject->description;

        $this->sdoFactory->update($descriptionObject);
    }

    /**
     * Convert enter characters inside a string to single space
     *
     * @param  string $str string to convert
     *
     * @return string      string converted
     */
    protected function convertReturnCharToSpace(string $str = null)
    {
        if (is_null($str)) {
            return;
        }

        return trim(preg_replace('/\s+/', ' ', $str));
    }

    protected function getText($data)
    {
        switch (\gettype($data)) {
            case 'string':
            case 'integer':
            case 'double':
                if (strlen((string) $data) > 2) {
                    return (string) $data;
                }
                break;

            case 'object':
                if (method_exists($data, '__toString')) {
                    return (string) $data;
                } else {
                    $texts = [];
                    foreach ($data as $name => $value) {
                        $texts[] = $this->getText($value);
                    }

                    return implode(' ', $texts);
                }

            case 'array':
                $texts = [];
                foreach ($data as $name => $value) {
                    $texts[] = $this->getText($value);
                }

                return implode(' ', $texts);
        }
    }

    /**
     * Read the description
     * @param string $archiveId The archive identifier
     * @param boolean $isDescriptionOnly If true returns only description, all description Model otherwise
     *
     * @return mixed The description
     */
    public function read($archiveId, $isDescriptionOnly = true)
    {
        try {
            $descriptionObject = $this->sdoFactory->read('recordsManagement/description', $archiveId);

            $descriptionObject->description = json_decode($descriptionObject->description);
            if ($isDescriptionOnly) {
                return $descriptionObject->description;
            }

            return $descriptionObject;
        } catch (\Exception $e) {
        }
    }

    /**
     * Search the description objects
     * @param string $description The search args on description object
     * @param string $text        The search args on text
     * @param array  $archiveArgs The search args on archive std properties
     * @param bool   $checkAccess Use access control. If not, called MUST control access before or after retrieving data
     * @param integer $maxResults  Max results to display
     *
     * @return array The result of the research
     */
    public function search(
        $description = null,
        $text = null,
        array $archiveArgs = [],
        $checkAccess = true,
        $maxResults = null
    ) {
        list($queryString, $queryParams) = $this->getQueryStringAndParams(
            $description,
            $text,
            $archiveArgs,
            $checkAccess
        );

        $archiveUnits = $this->sdoFactory->find(
            className: 'recordsManagement/archiveUnit',
            queryString: $queryString,
            queryParams: $queryParams,
            sortingString: false,
            offset: false,
            length: $maxResults
        );

        foreach ($archiveUnits as $archiveUnit) {
            if (!empty($archiveUnit->description)) {
                $archiveUnit->descriptionObject = json_decode($archiveUnit->description);
            }
        }

        return $archiveUnits;
    }

    protected function getQueryStringAndParams(
        $description = null,
        $text = null,
        array $archiveArgs = [],
        $checkAccess = true
    ) {
        $queryParts = \laabs::newController('recordsManagement/archive')->getArchiveQueryParts(
            $archiveArgs,
            $queryParams,
            $checkAccess
        );
        $queryParts['embedded'] = '(description!=null AND text!=null)';

        // Json
        if (!empty($description)) {
            $parser = new \core\Language\parser();
            $assert = $parser->parseAssert($description);

            $queryParts['description'] = '<?SQL ' . $this->getAssertExpression($assert) . ' ?>';
        }
        // Fulltext
        if (!empty($text)) {
            $tsQueryTokens = $textQueryParts = [];

            // Normalize SQL expression for special chars, MUST FIT WITH INDEX
            $specialChars = implode('', array_keys(\laabs::NORMALIZATION_MAP));
            $translateChars = implode('', \laabs::NORMALIZATION_MAP);
            $textPropertyExpr = "translate(text, '" . $specialChars . "', '" . $translateChars . "')";

            // Normalize searched text
            $protectedText = preg_replace('/[^\w\-\_\*]+/', ' ', \laabs::normalize($text));

            // Divide tokens with or without wildcrards for LIKE or TS
            $tokens = \laabs\explode(' ', $protectedText);
            foreach ($tokens as $token) {
                // LIKE tokens directly add a WHERE assert expression, case insensitive
                if (strpos($token, '*') !== false) {
                    if (mb_strlen(str_replace("*", "", $token)) <= 3) {
                        continue;
                    }
                    $sqlToken = str_replace("*", "%", $token);

                    // No wildcard at the beginning, add one with space
                    if ($sqlToken[0] != '%') {
                        $sqlToken = '% ' . $sqlToken;
                        $textPropertyExpr = "' '::text||" . $textPropertyExpr;
                    }
                    // No wildcard at the end, add one with space
                    if ($sqlToken[strlen($sqlToken) - 1] != '%') {
                        $sqlToken = $sqlToken . ' %';
                        $textPropertyExpr = $textPropertyExpr . "||' '::text";
                    }

                    $textQueryParts[] = $textPropertyExpr . " ilike '" . $sqlToken . "'";
                } else {
                    $tsQueryTokens[] = $token;
                }
            }

            // If at least one TS token, add search expression
            if (!empty($tsQueryTokens)) {
                $tsVectorExpression = "to_tsvector('french'::regconfig, " . $textPropertyExpr . ")";
                $textQueryParts[] = $tsVectorExpression . " @@ plainto_tsquery('" . implode(' ', $tsQueryTokens) . "')";
            }

            if (!empty($textQueryParts)) {
                $queryParts['text'] = '<?SQL ' . implode(' AND ', $textQueryParts) . ' ?>';
            } else {
                $queryParts['text'] = '1=0';
            }
        }

        // Fuzzy identifier search
        if (!empty($this->fuzzyIdSearchFields)) {
            if (isset($queryParts['originatorArchiveId'])) {
                $queryParts['originatorArchiveId'] = $this->getLazyIdQueryParts('originatorArchiveId');
            }
        }

        // Fuzzy date search
        if (!empty($this->fuzzyDateSearchFields)) {
            if (isset($queryParts['originatingDateFrom']) && !isset($queryParts['originatingDateTo'])) {
                $queryParts['originatingDateFrom'] = $this->getLazyDateQueryParts('>=', 'originatingDateFrom');
            }
            if (isset($queryParts['originatingDateTo']) && !isset($queryParts['originatingDateFrom'])) {
                $queryParts['originatingDateTo'] = $this->getLazyDateQueryParts('<=', 'originatingDateTo');
            }
            if (isset($queryParts['originatingDateTo']) && isset($queryParts['originatingDateFrom'])) {
                $queryParts['originatingDateBetween'] = $this->getLazyDateQueryParts(
                    'BETWEEN',
                    ['originatingDateFrom', 'originatingDateTo']
                );
                unset($queryParts['originatingDateTo']);
                unset($queryParts['originatingDateFrom']);
            }
        }

        $queryString = \laabs\implode(' AND ', $queryParts);

        return [$queryString, $queryParams];
    }

    protected function getLazyDateQueryParts($op, $param)
    {
        // Get column and data names
        $cols = [
            '"originatingDate"'
        ];

        foreach ($this->fuzzyDateSearchFields as $fuzzyDateName) {
            if (substr($fuzzyDateName, 0, 12) == 'description.') {
                $cols[] = "TO_DATE(description->>'" . substr($fuzzyDateName, 12) . "', 'YYYY-MM-DD')";
            } else {
                $cols[] =  '"' . $fuzzyDateName . '"';
            }
        }

        if (is_string($param)) {
            $comp = ':' . $param;
        } else {
            $comp = ':' . $param[0] . ' and :' . $param[1];
        }

        foreach ($cols as $col) {
            $queryParts[] = '(' . $col . ' IS NOT NULL AND ' . $col . ' ' . $op . ' ' . $comp . ')';
        }

        return '<?SQL (' . \laabs\implode(' OR ', $queryParts) . ') ?>';
    }

    protected function getLazyIdQueryParts($name)
    {
        $queryParts = [
            '"originatorArchiveId" = :' . $name
        ];

        foreach ($this->fuzzyIdSearchFields as $fuzzyIdName) {
            if (substr($fuzzyIdName, 0, 12) == 'description.') {
                $queryParts[] = "description->>'" . substr($fuzzyIdName, 12) . "' = :" . $name;
            } else {
                $queryParts[] =  '"' . $fuzzyIdName . '" = :' . $name;
            }
        }

        return '<?SQL (' . \laabs\implode(' or ', $queryParts) . ') ?>';
    }

    /**
     * Count the description objects
     *
     * @param string   $description The search args on description object
     * @param string   $text        The search args on text
     * @param array    $archiveArgs The search args on archive std properties
     * @param bool     $checkAccess Use access control. If not, called MUST control access before or after retrieving data
     *
     * @return integer $count       Research count
     */
    public function count($description = null, $text = null, array $archiveArgs = [], $checkAccess = true)
    {
        list($queryString, $queryParams) = $this->getQueryStringAndParams(
            $description,
            $text,
            $archiveArgs,
            $checkAccess
        );

        $count = $this->sdoFactory->count('recordsManagement/archiveUnit', $queryString, $queryParams);

        return $count;
    }

    /**
     * Update the description
     * @param mixed  $description The description object
     * @param string $archiveId   The archive identifier
     *
     * @return bool The result of the operation
     */
    public function update($archive, $fullText = false)
    {
        $this->create($archive, $fullText);
    }

     /**
     * Delete the description object
     * @param id   $archiveId
     * @param bool $deleteDescription
     */
    public function delete($archiveId, $deleteDescription = true)
    {

    }

    /**
     * Get where assert expressions
     * @param object $assert The assert
     *
     * @return string
     */
    protected function getAssertExpression($assert)
    {
        switch (true) {
            case $assert instanceof \core\Language\ComparisonOperation:
                return $this->getComparisonExpression($assert);

            case $assert instanceof \core\Language\LogicalOperation:
                return $this->getLogicalExpression($assert);

            case $assert instanceof \core\Language\Assert:
                return "( " . $this->getAssertExpression($assert->operand) . " )";

            default:
                throw new \core\Exception("Unknown query assert type " . get_class($assert));
        }
    }

    protected function getComparisonExpression($comparison)
    {
        $left = "description->>'" . (string) $comparison->left . "'";

        switch (true) {
            case $comparison->right instanceof \core\Language\NumberOperand:
            case $comparison->right instanceof \core\Language\RangeOperand
                && ( $comparison->right->from instanceof \core\Language\NumberOperand
                || $comparison->right->to instanceof \core\Language\NumberOperand ):
                $left = '(' . $left . ')::numeric';
                break;
        }

        $right = $this->getOperandExpression($comparison->right);

        switch ($comparison->code) {
            case LAABS_T_EQUAL:
                $operator = "=";
                break;

            case LAABS_T_NOT_EQUAL:
                $operator = "!=";
                break;
            case LAABS_T_GREATER:
                $operator = ">";
                break;
            case LAABS_T_GREATER_OR_EQUAL:
                $operator = ">=";
                break;
            case LAABS_T_SMALLER:
                $operator = "<";
                break;
            case LAABS_T_SMALLER_OR_EQUAL:
                $operator = "<=";
                break;

            case LAABS_T_CONTAINS:
                $left = "LOWER(" . $left . ")";
                $operator = " LIKE ";
                $right = str_replace("*", "%", "LOWER(" . $right . ")");
                break;

            case LAABS_T_NOT_CONTAINS:
                $left = "LOWER(" . $left . ")";
                $operator = " NOT LIKE ";
                $right = str_replace("*", "%", "LOWER(" . $right . ")");
                break;

            case LAABS_T_BETWEEN:
                $operator = ' BETWEEN ';
                break;

            case LAABS_T_NOT_BETWEEN:
                $operator = ' NOT BETWEEN ';
                break;

            case LAABS_T_IN:
                if ($right) {
                    $operator = " IN ";
                } else {
                    return "false";
                }
                break;

            case LAABS_T_NOT_IN:
                if ($right) {
                    $operator = " NOT IN ";
                } else {
                    return "false";
                }
                break;

            default:
                throw new \core\Exception("Unknown comparison operator code " . $comparison->code);
        }

        return $left . $operator . $right;
    }

    protected function getLogicalExpression($logical)
    {
        $left = $this->getOperandExpression($logical->left);
        $right = $this->getOperandExpression($logical->right);

        switch ($logical->code) {
            case LAABS_T_AND:
                $operator = " AND ";
                break;
            case LAABS_T_OR:
                $operator = " OR ";
                break;
            default:
                throw new \core\Exception("Unknown logical operator code " . $logical->code);
        }

        return $left . $operator . $right;
    }

    protected function getOperandExpression($operand)
    {
        switch (true) {
            case is_scalar($operand):
                return $this->getString($operand);

            case $operand instanceof \core\Language\StringOperand:
                return $this->getString($operand->value);

            case $operand instanceof \core\Language\NumberOperand:
                return $this->getNumberExpression($operand->value);

            case $operand instanceof \core\Language\BooleanOperand:
                return $this->getBoolExpression($operand->value);

            case $operand instanceof \core\Language\ListOperand:
                return $this->getListExpression($operand->value);

            /*case $operand instanceof \core\Language\DateOperand:
                return $this->getDateExpression($operand->value);

            case $operand instanceof \core\Language\TimestampOperand:
                return $this->getTimestampExpression($operand->value);*/

            case $operand instanceof \core\Language\RangeOperand:
                $fromExpression = $this->getOperandExpression($operand->from);
                $toExpression = $this->getOperandExpression($operand->to);

                return $fromExpression . ' AND ' . $toExpression;

            case $operand instanceof \core\Language\NullOperand:
                return 'NULL';

            case $operand instanceof \core\Language\Func:
                return $this->getFuncExpression($operand);

            case $operand instanceof \core\Language\ComparisonOperation:
                return $this->getComparisonExpression($operand);

            case $operand instanceof \core\Language\LogicalOperation:
                return $this->getLogicalExpression($operand);

            case $operand instanceof \core\Language\Assert:
                return $this->getAssertExpression($operand);

            default:
                throw new \core\Exception("Unknown operand type " . get_class($operand));
        }
    }

    protected function getBoolExpression($bool)
    {
        if ($bool) {
            return '1';
        } else {
            return '0';
        }
    }

    protected function getDateExpression($date)
    {
        return "TO_DATE(" . $date . ", '". $this->dateFormat . "') ";
    }

    protected function getTimestampExpression($timestamp)
    {
        return "TO_TIMESTAMP(" . $timestamp . ", '". $this->datetimeFormat . "') ";
    }


    protected function stripAccents($string)
    {
        $string = strtr(
            utf8_decode($string),
            utf8_decode('àáâãäçèéêëìíîïñòóôõöùúûüýÿÀÁÂÃÄÇÈÉÊËÌÍÎÏÑÒÓÔÕÖÙÚÛÜÝ'),
            'aaaaaceeeeiiiinooooouuuuyyAAAAACEEEEIIIINOOOOOUUUUY'
        );
        $string = str_replace(' ', '', $string);

        return $string;
    }

    protected function getListExpression($array)
    {
        $list = array();
        foreach ($array as $value) {
            $compiledValue = $this->getOperandExpression($value);
            if (is_array($compiledValue)) {
                $list[] = \laabs\implode(", ", $compiledValue);
            } else {
                $list[] = $compiledValue;
            }
        }

        if (!empty($list)) {
            return "(" . \laabs\implode(", ", $list) . ")";
        }
    }

    protected function getNumberExpression($number)
    {
        return $number;
    }

    protected function getFuncContains($parameters)
    {
        $rOpd = $this->getOperandExpression($parameters[1]);
        if (strpos($rOpd, "'") === 0) {
            $rOpd = mb_substr($rOpd, 1, -1);
        }

        return
            $this->getOperandExpression($parameters[0])
            . " LIKE " . $this->getString("%" . $rOpd . "%");
    }

    protected function getFuncStartsWith($parameters)
    {
        $rOpd = $this->getOperandExpression($parameters[1]);
        if (strpos($rOpd, "'") === 0) {
            $rOpd = mb_substr($rOpd, 1, -1);
        }

        return
            $this->getOperandExpression($parameters[0])
            . " LIKE " . $this->getString($rOpd . "%");
    }

    protected function getFuncIn($parameters)
    {
        $lOpd = $this->getOperandExpression($parameters[0]);
        array_shift($parameters);

        return $lOpd . " IN (" . $this->getListExpression($parameters) . ")";
    }

    protected function getString($string)
    {
        return "'" . $string . "'";
    }

    protected function getNumeric($numeric)
    {
        return $numeric;
    }


    protected function getSelectQueryOptions($query)
    {
        $selectQueryOptions = false;

        return $selectQueryOptions;
    }

    protected function getConcat()
    {
        return "CONCAT(" . \laabs\implode(", ", func_get_args()) . ")";
    }
}
