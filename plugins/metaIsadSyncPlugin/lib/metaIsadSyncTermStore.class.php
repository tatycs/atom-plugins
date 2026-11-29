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
 * Pending terms, Term mappings and Ignored terms (GLOSSARY.md).
 *
 * All three are keyed by (vocabulary, exact value). Values are trimmed; case
 * and accents are kept, so "Brasilia" and "Brasília" are different values that
 * a Term mapping can join. Resolving a value (mapping or ignoring it) removes
 * its Pending term.
 */
class metaIsadSyncTermStore
{
    /**
     * Records that $value was not found in $vocabulary while syncing $field of
     * a description. Repeated calls for the same occurrence change nothing.
     *
     * @return int pending term id
     */
    public static function recordPending($vocabulary, $value, $informationObjectId, $field)
    {
        list($vocabulary, $value, $hash) = self::key($vocabulary, $value);
        $now = self::now();

        QubitPdo::modify(
            'INSERT INTO `'.metaIsadSyncSchema::PENDING_TERM.'`
                (`vocabulary`, `value`, `value_hash`, `created_at`, `updated_at`)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE `updated_at` = VALUES(`updated_at`)',
            [$vocabulary, $value, $hash, $now, $now]
        );

        $id = (int) QubitPdo::fetchColumn(
            'SELECT `id` FROM `'.metaIsadSyncSchema::PENDING_TERM.'` WHERE `vocabulary` = ? AND `value_hash` = ?',
            [$vocabulary, $hash]
        );

        QubitPdo::modify(
            'INSERT IGNORE INTO `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'`
                (`pending_term_id`, `information_object_id`, `field`)
            VALUES (?, ?, ?)',
            [$id, (int) $informationObjectId, $field]
        );

        return $id;
    }

    /**
     * Pending terms with the number of affected descriptions, by vocabulary and value.
     *
     * @return array[] rows with id, vocabulary, value, created_at, updated_at, descriptions
     */
    public static function listPending()
    {
        return QubitPdo::fetchAll(
            'SELECT p.`id`, p.`vocabulary`, p.`value`, p.`created_at`, p.`updated_at`,
                COUNT(DISTINCT o.`information_object_id`) AS `descriptions`
            FROM `'.metaIsadSyncSchema::PENDING_TERM.'` p
            LEFT JOIN `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'` o ON o.`pending_term_id` = p.`id`
            GROUP BY p.`id`
            ORDER BY p.`vocabulary`, p.`value`',
            [],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );
    }

    /**
     * @return null|array row with id, vocabulary, value
     */
    public static function getPending($id)
    {
        $row = QubitPdo::fetchAll(
            'SELECT `id`, `vocabulary`, `value` FROM `'.metaIsadSyncSchema::PENDING_TERM.'` WHERE `id` = ?',
            [(int) $id],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );

        return $row ? $row[0] : null;
    }

    /**
     * Descriptions affected by a pending term.
     *
     * @return array[] rows with information_object_id and field
     */
    public static function pendingOccurrences($pendingTermId)
    {
        return QubitPdo::fetchAll(
            'SELECT `information_object_id`, `field` FROM `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'`
            WHERE `pending_term_id` = ? ORDER BY `information_object_id`, `field`',
            [(int) $pendingTermId],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );
    }

    /**
     * Ids of the descriptions that have at least one pending term
     * ("Sync affected descriptions").
     *
     * @return int[]
     */
    public static function affectedDescriptionIds()
    {
        return array_map('intval', QubitPdo::fetchAll(
            'SELECT DISTINCT `information_object_id` FROM `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'`',
            [],
            ['fetchMode' => PDO::FETCH_COLUMN]
        ));
    }

    public static function removePending($vocabulary, $value)
    {
        list($vocabulary, , $hash) = self::key($vocabulary, $value);

        QubitPdo::modify(
            'DELETE FROM `'.metaIsadSyncSchema::PENDING_TERM.'` WHERE `vocabulary` = ? AND `value_hash` = ?',
            [$vocabulary, $hash]
        );
    }

    /**
     * Forgets the occurrences of a description before it is synced again, so
     * values fixed in Archivematica stop being pending.
     */
    public static function clearOccurrences($informationObjectId)
    {
        QubitPdo::modify(
            'DELETE FROM `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'` WHERE `information_object_id` = ?',
            [(int) $informationObjectId]
        );

        // Pending terms left without any description
        QubitPdo::modify(
            'DELETE p FROM `'.metaIsadSyncSchema::PENDING_TERM.'` p
            LEFT JOIN `'.metaIsadSyncSchema::PENDING_TERM_OBJECT.'` o ON o.`pending_term_id` = p.`id`
            WHERE o.`pending_term_id` IS NULL'
        );
    }

    /**
     * Stores a Term mapping (replacing an earlier one for the same value) and
     * removes the Pending term and any Ignored term for that value.
     */
    public static function addMapping($vocabulary, $value, $targetId, $userId = null)
    {
        list($vocabulary, $value, $hash) = self::key($vocabulary, $value);

        QubitPdo::modify(
            'INSERT INTO `'.metaIsadSyncSchema::TERM_MAPPING.'`
                (`vocabulary`, `value`, `value_hash`, `target_id`, `user_id`, `created_at`)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE `target_id` = VALUES(`target_id`), `user_id` = VALUES(`user_id`),
                `created_at` = VALUES(`created_at`)',
            [$vocabulary, $value, $hash, (int) $targetId, self::userId($userId), self::now()]
        );

        self::removeIgnored($vocabulary, $value);
        self::removePending($vocabulary, $value);
    }

    /**
     * @return null|int id of the mapped term or authority record
     */
    public static function findMapping($vocabulary, $value)
    {
        list($vocabulary, , $hash) = self::key($vocabulary, $value);

        $id = QubitPdo::fetchColumn(
            'SELECT `target_id` FROM `'.metaIsadSyncSchema::TERM_MAPPING.'` WHERE `vocabulary` = ? AND `value_hash` = ?',
            [$vocabulary, $hash]
        );

        return false === $id || null === $id ? null : (int) $id;
    }

    /**
     * @return array[] rows with id, vocabulary, value, target_id, user_id, created_at
     */
    public static function listMappings()
    {
        return QubitPdo::fetchAll(
            'SELECT `id`, `vocabulary`, `value`, `target_id`, `user_id`, `created_at`
            FROM `'.metaIsadSyncSchema::TERM_MAPPING.'` ORDER BY `vocabulary`, `value`',
            [],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );
    }

    public static function deleteMapping($id)
    {
        QubitPdo::modify('DELETE FROM `'.metaIsadSyncSchema::TERM_MAPPING.'` WHERE `id` = ?', [(int) $id]);
    }

    /**
     * Stores an Ignored term and removes the Pending term for that value.
     */
    public static function ignore($vocabulary, $value, $userId = null)
    {
        list($vocabulary, $value, $hash) = self::key($vocabulary, $value);

        QubitPdo::modify(
            'INSERT IGNORE INTO `'.metaIsadSyncSchema::IGNORED_TERM.'`
                (`vocabulary`, `value`, `value_hash`, `user_id`, `created_at`)
            VALUES (?, ?, ?, ?, ?)',
            [$vocabulary, $value, $hash, self::userId($userId), self::now()]
        );

        self::removePending($vocabulary, $value);
    }

    public static function isIgnored($vocabulary, $value)
    {
        list($vocabulary, , $hash) = self::key($vocabulary, $value);

        return false !== QubitPdo::fetchColumn(
            'SELECT 1 FROM `'.metaIsadSyncSchema::IGNORED_TERM.'` WHERE `vocabulary` = ? AND `value_hash` = ?',
            [$vocabulary, $hash]
        );
    }

    /**
     * @return array[] rows with id, vocabulary, value, user_id, created_at
     */
    public static function listIgnored()
    {
        return QubitPdo::fetchAll(
            'SELECT `id`, `vocabulary`, `value`, `user_id`, `created_at`
            FROM `'.metaIsadSyncSchema::IGNORED_TERM.'` ORDER BY `vocabulary`, `value`',
            [],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );
    }

    /**
     * Undoes an Ignore; the value becomes pending again at the next Sync.
     */
    public static function unignore($id)
    {
        QubitPdo::modify('DELETE FROM `'.metaIsadSyncSchema::IGNORED_TERM.'` WHERE `id` = ?', [(int) $id]);
    }

    private static function removeIgnored($vocabulary, $value)
    {
        list($vocabulary, , $hash) = self::key($vocabulary, $value);

        QubitPdo::modify(
            'DELETE FROM `'.metaIsadSyncSchema::IGNORED_TERM.'` WHERE `vocabulary` = ? AND `value_hash` = ?',
            [$vocabulary, $hash]
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string} vocabulary, trimmed value, sha1 of the value
     */
    private static function key($vocabulary, $value)
    {
        if (!metaIsadSyncVocabulary::isValid($vocabulary)) {
            throw new InvalidArgumentException(sprintf('Unknown vocabulary "%s".', $vocabulary));
        }

        $value = trim((string) $value);

        if ('' === $value) {
            throw new InvalidArgumentException('Empty term value.');
        }

        if (mb_strlen($value) > 1024) {
            throw new InvalidArgumentException('Term value longer than 1024 characters.');
        }

        return [$vocabulary, $value, sha1($value)];
    }

    private static function userId($userId)
    {
        return null === $userId ? null : (int) $userId;
    }

    private static function now()
    {
        return date('Y-m-d H:i:s');
    }
}
