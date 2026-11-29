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

    /**
     * Access point columns stored as object_term_relation rows.
     *
     * @var string[]
     */
    public static $TERM_ACCESS_POINTS = ['subjectAccessPoints', 'placeAccessPoints', 'genreAccessPoints'];

    /**
     * Name access points: QubitRelation of type NAME_ACCESS_POINT_ID from the
     * description (subject) to the authority record (object).
     */
    public const NAME_ACCESS_POINTS = 'nameAccessPoints';

    /**
     * Single-term columns => QubitInformationObject foreign key.
     *
     * @var array<string, string>
     */
    public static $TERM_FIELDS = [
        'levelOfDescription' => 'levelOfDescriptionId',
        'descriptionStatus' => 'descriptionStatusId',
        'levelOfDetail' => 'descriptionDetailId',
    ];

    /**
     * Dublin Core elements that add access points in AtoM's DIP import
     * (QubitMetsParser::processDmdSec()): when present, they are the
     * expected value of the column (ADR 0003).
     *
     * @var array<string, string>
     */
    public static $DC_TO_LIST = [
        'subject' => 'subjectAccessPoints',
        'coverage' => 'placeAccessPoints',
        // AtoM's DIP import keeps only the last dc:language
        'language' => 'language',
    ];

    /**
     * Code columns => "language" (ISO 639) or "script" (ISO 15924), stored as
     * serialized QubitProperty rows named after the column and validated
     * against sfCultureInfo, as AtoM's CSV import does
     * (QubitFlatfileImport::storeLanguageSerializedProperty(), v2.10.2).
     *
     * @var array<string, string>
     */
    public static $CODES = [
        'language' => 'language',
        'languageOfDescription' => 'language',
        'script' => 'script',
        'scriptOfDescription' => 'script',
    ];

    /**
     * Event columns, read in parallel by position
     * (csvImportBaseTask::importEvents(), v2.10.2).
     *
     * @var string[]
     */
    public static $EVENT_COLUMNS = [
        'eventActors', 'eventActorHistories', 'eventTypes', 'eventDates',
        'eventStartDates', 'eventEndDates',
    ];

    /**
     * Alternative identifiers and their labels: QubitProperty rows with scope
     * "alternativeIdentifiers", name = label, value = identifier
     * (csvImportBaseTask::setAlternativeIdentifiers(), v2.10.2).
     *
     * @var string[]
     */
    public static $ALTERNATIVE_IDENTIFIER_COLUMNS = ['alternativeIdentifiers', 'alternativeIdentifierLabels'];

    public const ALTERNATIVE_IDENTIFIER_SCOPE = 'alternativeIdentifiers';

    public static function isText($column)
    {
        return isset(self::$TEXT[$column]);
    }

    public static function isCode($column)
    {
        return isset(self::$CODES[$column]);
    }

    public static function isVocabulary($column)
    {
        return in_array($column, self::$TERM_ACCESS_POINTS, true)
            || self::NAME_ACCESS_POINTS === $column
            || isset(self::$TERM_FIELDS[$column]);
    }

    /**
     * Dublin Core values that prevail over a list column, or null.
     *
     * @param array<string, string[]> $dc
     *
     * @return null|string[]
     */
    public static function dcValuesFor($column, array $dc)
    {
        $values = [];

        foreach (self::$DC_TO_LIST as $element => $target) {
            if ($target === $column && !empty($dc[$element])) {
                $values = array_merge($values, $dc[$element]);
            }
        }

        return 0 < count($values) ? $values : null;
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
        return array_merge(
            array_keys(self::$TEXT),
            array_keys(self::notes()),
            self::$TERM_ACCESS_POINTS,
            [self::NAME_ACCESS_POINTS],
            array_keys(self::$TERM_FIELDS),
            array_keys(self::$CODES),
            self::$EVENT_COLUMNS,
            self::$ALTERNATIVE_IDENTIFIER_COLUMNS
        );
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
