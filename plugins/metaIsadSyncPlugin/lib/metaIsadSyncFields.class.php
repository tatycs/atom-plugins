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
 * ISAD columns handled by the plugin (specification, sections "Synced fields"
 * and "Excluded columns").
 *
 * Column names are those of AtoM's ISAD CSV template
 * (lib/task/import/example/isad/example_information_objects_isad.csv).
 */
class metaIsadSyncFields
{
    public const COLUMN_PREFIX = 'isad.';

    // Prefix of the element names Archivematica writes to the CUSTOM dmdSec
    // (normalizeNonDcElementName(), archivematicaFunctions.py, v1.18.0)
    public const ELEMENT_PREFIX = 'isad_';

    /** @var string[] the 44 synced fields */
    public static $SYNCED = [
        'identifier', 'title', 'levelOfDescription', 'extentAndMedium',
        'archivalHistory', 'acquisition', 'scopeAndContent', 'appraisal',
        'accruals', 'arrangement', 'accessConditions', 'reproductionConditions',
        'language', 'script', 'languageNote', 'physicalCharacteristics',
        'findingAids', 'locationOfOriginals', 'locationOfCopies',
        'relatedUnitsOfDescription', 'publicationNote', 'generalNote',
        'subjectAccessPoints', 'placeAccessPoints', 'nameAccessPoints',
        'genreAccessPoints', 'descriptionIdentifier', 'institutionIdentifier',
        'rules', 'descriptionStatus', 'levelOfDetail', 'revisionHistory',
        'languageOfDescription', 'scriptOfDescription', 'sources',
        'archivistNote', 'alternativeIdentifiers', 'alternativeIdentifierLabels',
        'eventDates', 'eventTypes', 'eventStartDates', 'eventEndDates',
        'eventActors', 'eventActorHistories',
    ];

    /** @var string[] the 12 template columns that are never synced */
    public static $EXCLUDED = [
        'legacyId', 'parentId', 'qubitParentSlug', 'accessionNumber',
        'repository', 'digitalObjectPath', 'digitalObjectURI', 'culture',
        'publicationStatus', 'physicalObjectName', 'physicalObjectLocation',
        'physicalObjectType',
    ];

    /**
     * Columns that hold lists, split on "|" like AtoM's CSV import does
     * ("arrayColumns", "languageMap" and "scriptMap" of csvImportTask,
     * v2.10.2). Other columns are free text and keep any "|" they contain.
     *
     * @var string[]
     */
    public static $MULTI_VALUED = [
        'alternativeIdentifiers', 'alternativeIdentifierLabels',
        'subjectAccessPoints', 'placeAccessPoints', 'nameAccessPoints',
        'genreAccessPoints', 'eventActors', 'eventActorHistories', 'eventTypes',
        'eventDates', 'eventStartDates', 'eventEndDates', 'language', 'script',
        'languageOfDescription', 'scriptOfDescription',
    ];

    /**
     * List columns read in parallel by position (events, alternative
     * identifiers with their labels): empty positions are kept as "" so the
     * columns stay aligned, as in AtoM's CSV import
     * (csvImportBaseTask::importEvents(), setAlternativeIdentifiers()).
     *
     * @var string[]
     */
    public static $ALIGNED = [
        'alternativeIdentifiers', 'alternativeIdentifierLabels', 'eventActors',
        'eventActorHistories', 'eventTypes', 'eventDates', 'eventStartDates',
        'eventEndDates',
    ];

    public static function isMultiValued($column)
    {
        return in_array($column, self::$MULTI_VALUED, true);
    }

    public static function isAligned($column)
    {
        return in_array($column, self::$ALIGNED, true);
    }

    /**
     * Template column for a CUSTOM dmdSec element name, or null when the
     * element is not a synced ISAD column.
     *
     * Example: "isad_scopeandcontent" => "scopeAndContent".
     *
     * @param string $elementName
     *
     * @return null|string
     */
    public static function columnForElement($elementName)
    {
        static $map;

        if (null === $map) {
            $map = [];

            foreach (self::$SYNCED as $column) {
                $map[self::ELEMENT_PREFIX.strtolower($column)] = $column;
            }
        }

        $key = strtolower($elementName);

        return isset($map[$key]) ? $map[$key] : null;
    }
}
