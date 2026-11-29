<?php

/*
 * This file is part of metaIsadSyncPlugin, a plugin for Access to Memory (AtoM).
 *
 * Copyright (C) 2026 Tatiana Canelhas
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the terms of the GNU Affero General Public License as published by the
 * Free Software Foundation, either version 3 of the License, or (at your
 * option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License
 * for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Where each ISAD column is written in AtoM, following AtoM's own CSV import
 * (csvImportTask "standardColumns", "columnMap" and "noteMap", v2.10.2), and
 * which Dublin Core element reaches the same AtoM field in AtoM's DIP import
 * (QubitMetsParser::processDmdSec(), v2.10.2), for the precedence of ADR 0003.
 */
class metaIsadSyncFieldMap
{
    /**
     * Free-text columns => QubitInformationObject property.
     *
     * @var array<string, string>
     */
    public static $TEXT = [
        'identifier' => 'identifier',
        'title' => 'title',
        'extentAndMedium' => 'extentAndMedium',
        'archivalHistory' => 'archivalHistory',
        'acquisition' => 'acquisition',
        'scopeAndContent' => 'scopeAndContent',
        'appraisal' => 'appraisal',
        'accruals' => 'accruals',
        'arrangement' => 'arrangement',
        'accessConditions' => 'accessConditions',
        'reproductionConditions' => 'reproductionConditions',
        'physicalCharacteristics' => 'physicalCharacteristics',
        'findingAids' => 'findingAids',
        'locationOfOriginals' => 'locationOfOriginals',
        'locationOfCopies' => 'locationOfCopies',
        'relatedUnitsOfDescription' => 'relatedUnitsOfDescription',
        'descriptionIdentifier' => 'descriptionIdentifier',
        'institutionIdentifier' => 'institutionResponsibleIdentifier',
        'rules' => 'rules',
        'sources' => 'sources',
        'revisionHistory' => 'revisionHistory',
    ];

    /**
     * Note columns => QubitNote type id. Filled lazily (constants of QubitTerm).
     *
     * @return array<string, int>
     */
    public static function notes()
    {
        return [
            'languageNote' => QubitTerm::LANGUAGE_NOTE_ID,
            'publicationNote' => QubitTerm::PUBLICATION_NOTE_ID,
            'generalNote' => QubitTerm::GENERAL_NOTE_ID,
            'archivistNote' => QubitTerm::ARCHIVIST_NOTE_ID,
        ];
    }

    /**
     * Dublin Core element => ISAD column it competes with. Only the columns
     * handled so far are listed; the access point, event and language elements
     * are added with their columns.
     *
     * @var array<string, string>
     */
    public static $DC_TO_COLUMN = [
        'title' => 'title',
        'provenance' => 'acquisition',
        'description' => 'scopeAndContent',
        'extent' => 'extentAndMedium',
        'format' => 'extentAndMedium',
        'identifier' => 'identifier',
        'source' => 'locationOfOriginals',
        'rights' => 'accessConditions',
    ];

    public static function isText($column)
    {
        return isset(self::$TEXT[$column]);
    }

    public static function isNote($column)
    {
        return array_key_exists($column, self::notes());
    }

    /**
     * Columns the sync engine applies at present.
     *
     * @return string[]
     */
    public static function supportedColumns()
    {
        return array_merge(array_keys(self::$TEXT), array_keys(self::notes()));
    }

    /**
     * Dublin Core value that prevails over the ISAD column, or null.
     *
     * AtoM's DIP import writes each DC element in document order, so for a
     * single-valued field the last value is the one AtoM keeps.
     *
     * @param array<string, string[]> $dc
     *
     * @return null|string
     */
    public static function dcValueFor($column, array $dc)
    {
        $value = null;

        foreach (self::$DC_TO_COLUMN as $element => $target) {
            if ($target === $column && !empty($dc[$element])) {
                $value = end($dc[$element]);
            }
        }

        return $value;
    }
}
