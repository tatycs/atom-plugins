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
 * Checksum of the last METS processed for each AIP, so "--all" can skip AIPs
 * whose METS has not changed (specification, section "Triggers").
 */
class metaIsadSyncChecksumStore
{
    /**
     * sha256 of a METS document.
     *
     * @param string $mets raw METS content
     *
     * @return string
     */
    public static function checksum($mets)
    {
        return hash('sha256', (string) $mets);
    }

    /**
     * @return null|string checksum stored for the AIP
     */
    public static function get($aipUuid)
    {
        $value = QubitPdo::fetchColumn(
            'SELECT `checksum` FROM `'.metaIsadSyncSchema::METS_CHECKSUM.'` WHERE `aip_uuid` = ?',
            [strtolower($aipUuid)]
        );

        return false === $value || null === $value ? null : $value;
    }

    /**
     * When the AIP was last synced (dry runs excluded), or null.
     *
     * @return null|string "Y-m-d H:i:s"
     */
    public static function syncedAt($aipUuid)
    {
        $value = QubitPdo::fetchColumn(
            'SELECT `synced_at` FROM `'.metaIsadSyncSchema::METS_CHECKSUM.'` WHERE `aip_uuid` = ?',
            [strtolower($aipUuid)]
        );

        return false === $value || null === $value ? null : $value;
    }

    public static function isUnchanged($aipUuid, $mets)
    {
        return self::get($aipUuid) === self::checksum($mets);
    }

    /**
     * Stores the checksum after a successful Sync of the AIP.
     */
    public static function set($aipUuid, $mets)
    {
        if (!metaIsadSyncAip::isUuid($aipUuid)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a UUID.', $aipUuid));
        }

        QubitPdo::modify(
            'INSERT INTO `'.metaIsadSyncSchema::METS_CHECKSUM.'` (`aip_uuid`, `checksum`, `synced_at`)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE `checksum` = VALUES(`checksum`), `synced_at` = VALUES(`synced_at`)',
            [strtolower($aipUuid), self::checksum($mets), date('Y-m-d H:i:s')]
        );
    }
}
