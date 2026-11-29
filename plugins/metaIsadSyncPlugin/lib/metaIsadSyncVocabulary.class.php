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
 * Controlled vocabularies of the synced fields (specification, section
 * "Controlled vocabularies"; ADR 0005).
 *
 * A vocabulary key is stored in the plugin tables instead of a taxonomy id so
 * authority records (names), which have no taxonomy, use the same columns.
 */
class metaIsadSyncVocabulary
{
    public const SUBJECT = 'subject';
    public const PLACE = 'place';
    public const GENRE = 'genre';
    public const ACTOR = 'actor';
    public const LEVEL_OF_DESCRIPTION = 'levelOfDescription';
    public const DESCRIPTION_STATUS = 'descriptionStatus';
    public const LEVEL_OF_DETAIL = 'levelOfDetail';
    public const EVENT_TYPE = 'eventType';

    /** @var array<string, null|int> vocabulary key => AtoM taxonomy id (null: authority records) */
    public static $TAXONOMIES = [
        self::SUBJECT => QubitTaxonomy::SUBJECT_ID,
        self::PLACE => QubitTaxonomy::PLACE_ID,
        self::GENRE => QubitTaxonomy::GENRE_ID,
        self::ACTOR => null,
        self::LEVEL_OF_DESCRIPTION => QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID,
        self::DESCRIPTION_STATUS => QubitTaxonomy::DESCRIPTION_STATUS_ID,
        self::LEVEL_OF_DETAIL => QubitTaxonomy::DESCRIPTION_DETAIL_LEVEL_ID,
        self::EVENT_TYPE => QubitTaxonomy::EVENT_TYPE_ID,
    ];

    /** @var array<string, string> ISAD column => vocabulary key */
    public static $FIELDS = [
        'subjectAccessPoints' => self::SUBJECT,
        'placeAccessPoints' => self::PLACE,
        'genreAccessPoints' => self::GENRE,
        'nameAccessPoints' => self::ACTOR,
        'eventActors' => self::ACTOR,
        'levelOfDescription' => self::LEVEL_OF_DESCRIPTION,
        'descriptionStatus' => self::DESCRIPTION_STATUS,
        'levelOfDetail' => self::LEVEL_OF_DETAIL,
        'eventTypes' => self::EVENT_TYPE,
    ];

    public static function isValid($vocabulary)
    {
        return array_key_exists($vocabulary, self::$TAXONOMIES);
    }

    /**
     * Vocabulary key of an ISAD column, or null for a free-text column.
     *
     * @return null|string
     */
    public static function forField($column)
    {
        return isset(self::$FIELDS[$column]) ? self::$FIELDS[$column] : null;
    }

    /**
     * @return null|int AtoM taxonomy id, or null for authority records
     */
    public static function taxonomyId($vocabulary)
    {
        if (!self::isValid($vocabulary)) {
            throw new InvalidArgumentException(sprintf('Unknown vocabulary "%s".', $vocabulary));
        }

        return self::$TAXONOMIES[$vocabulary];
    }
}
