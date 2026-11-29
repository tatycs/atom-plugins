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
 * Plugin tables (ADR 0009).
 *
 * Every statement is idempotent: install() can run again after an upgrade.
 * Vocabulary values ("vocabulary" column) are metaIsadSyncVocabulary keys.
 * "value_hash" is sha1 of the exact value, so long values can be unique.
 */
class metaIsadSyncSchema
{
    public const PENDING_TERM = 'meta_isad_sync_pending_term';
    public const PENDING_TERM_OBJECT = 'meta_isad_sync_pending_term_object';
    public const TERM_MAPPING = 'meta_isad_sync_term_mapping';
    public const IGNORED_TERM = 'meta_isad_sync_ignored_term';
    public const METS_CHECKSUM = 'meta_isad_sync_mets_checksum';

    private const OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci';

    /**
     * CREATE statements in dependency order.
     *
     * @return array<string, string> table name => statement
     */
    public static function statements()
    {
        $options = self::OPTIONS;

        return [
            // A value not found in AtoM during a Sync
            self::PENDING_TERM => 'CREATE TABLE IF NOT EXISTS `'.self::PENDING_TERM.'` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `vocabulary` VARCHAR(32) NOT NULL,
                `value` VARCHAR(1024) NOT NULL,
                `value_hash` CHAR(40) NOT NULL,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `vocabulary_value` (`vocabulary`, `value_hash`)
            ) '.$options,

            // Descriptions and ISAD columns where a pending term occurred
            self::PENDING_TERM_OBJECT => 'CREATE TABLE IF NOT EXISTS `'.self::PENDING_TERM_OBJECT.'` (
                `pending_term_id` INT NOT NULL,
                `information_object_id` INT NOT NULL,
                `field` VARCHAR(64) NOT NULL,
                PRIMARY KEY (`pending_term_id`, `information_object_id`, `field`),
                KEY `information_object_id` (`information_object_id`),
                CONSTRAINT `'.self::PENDING_TERM_OBJECT.'_FK_1` FOREIGN KEY (`pending_term_id`)
                    REFERENCES `'.self::PENDING_TERM.'` (`id`) ON DELETE CASCADE,
                CONSTRAINT `'.self::PENDING_TERM_OBJECT.'_FK_2` FOREIGN KEY (`information_object_id`)
                    REFERENCES `information_object` (`id`) ON DELETE CASCADE
            ) '.$options,

            // Value => existing term or authority record (ADR 0006)
            self::TERM_MAPPING => 'CREATE TABLE IF NOT EXISTS `'.self::TERM_MAPPING.'` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `vocabulary` VARCHAR(32) NOT NULL,
                `value` VARCHAR(1024) NOT NULL,
                `value_hash` CHAR(40) NOT NULL,
                `target_id` INT NOT NULL,
                `user_id` INT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `vocabulary_value` (`vocabulary`, `value_hash`),
                KEY `target_id` (`target_id`),
                CONSTRAINT `'.self::TERM_MAPPING.'_FK_1` FOREIGN KEY (`target_id`)
                    REFERENCES `object` (`id`) ON DELETE CASCADE,
                CONSTRAINT `'.self::TERM_MAPPING.'_FK_2` FOREIGN KEY (`user_id`)
                    REFERENCES `user` (`id`) ON DELETE SET NULL
            ) '.$options,

            // Values later Syncs skip silently until the choice is undone
            self::IGNORED_TERM => 'CREATE TABLE IF NOT EXISTS `'.self::IGNORED_TERM.'` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `vocabulary` VARCHAR(32) NOT NULL,
                `value` VARCHAR(1024) NOT NULL,
                `value_hash` CHAR(40) NOT NULL,
                `user_id` INT NULL,
                `created_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `vocabulary_value` (`vocabulary`, `value_hash`),
                CONSTRAINT `'.self::IGNORED_TERM.'_FK_1` FOREIGN KEY (`user_id`)
                    REFERENCES `user` (`id`) ON DELETE SET NULL
            ) '.$options,

            // Last processed METS of each AIP, so --all can skip unchanged AIPs
            self::METS_CHECKSUM => 'CREATE TABLE IF NOT EXISTS `'.self::METS_CHECKSUM.'` (
                `aip_uuid` CHAR(36) NOT NULL,
                `checksum` CHAR(64) NOT NULL,
                `synced_at` DATETIME NOT NULL,
                PRIMARY KEY (`aip_uuid`)
            ) '.$options,
        ];
    }

    /**
     * Creates the missing tables.
     *
     * @return string[] names of the tables that did not exist before
     */
    public static function install()
    {
        $created = self::missingTables();

        foreach (self::statements() as $statement) {
            QubitPdo::modify($statement);
        }

        return $created;
    }

    /**
     * @return string[] plugin tables not found in the database
     */
    public static function missingTables()
    {
        $existing = QubitPdo::fetchAll(
            'SELECT table_name FROM information_schema.tables
            WHERE table_schema = DATABASE() AND table_name LIKE ?',
            ['meta\_isad\_sync\_%'],
            ['fetchMode' => PDO::FETCH_COLUMN]
        );

        return array_values(array_diff(array_keys(self::statements()), $existing));
    }
}
