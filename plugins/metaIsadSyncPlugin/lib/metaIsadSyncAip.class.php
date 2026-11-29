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
 * Links between AtoM descriptions and Archivematica AIPs.
 *
 * A DIP import stores the AIP UUID as the "aipUUID" property of each
 * description it creates (importDipObjectsTask.class.php and
 * qtPackageExtractorMETSArchivematicaDIP::addRelatedMetadata(), AtoM v2.10.2).
 */
class metaIsadSyncAip
{
    public const AIP_UUID_PROPERTY = 'aipUUID';
    public const OBJECT_UUID_PROPERTY = 'objectUUID';

    /**
     * AIP UUID of a description, or null when it was not created by a DIP import.
     *
     * File-level descriptions carry the "aipUUID" property; the intermediate
     * description created from the SIP-level dmdSec has no properties, only a
     * relation of type AIP_RELATION_ID to the QubitAip record
     * (qtPackageExtractorMETSArchivematicaDIP::getParentForFileGrp(), v2.10.2).
     *
     * @return null|string
     */
    public static function getAipUuid(QubitInformationObject $resource)
    {
        if (null === $resource->id) {
            return null;
        }

        $property = QubitProperty::getOneByObjectIdAndName($resource->id, self::AIP_UUID_PROPERTY);

        if (null !== $property) {
            $uuid = trim((string) $property->getValue(['sourceCulture' => true]));

            return self::isUuid($uuid) ? strtolower($uuid) : null;
        }

        $uuid = QubitPdo::fetchColumn(
            'SELECT a.uuid FROM '.QubitRelation::TABLE_NAME.' r
            JOIN '.QubitAip::TABLE_NAME.' a ON a.id = r.subject_id
            WHERE r.object_id = ? AND r.type_id = ?
            LIMIT 1',
            [$resource->id, QubitTerm::AIP_RELATION_ID]
        );

        return false !== $uuid && self::isUuid($uuid) ? strtolower($uuid) : null;
    }

    /**
     * Descriptions created from an AIP by a DIP import.
     *
     * @return array{files: array<string, int>, sipLevel: null|int}
     *                files: objectUUID => description id;
     *                sipLevel: id of the intermediate description, if any
     */
    public static function getDescriptions($aipUuid)
    {
        $aipUuid = strtolower($aipUuid);
        $files = [];

        $rows = QubitPdo::fetchAll(
            'SELECT o.object_id, LOWER(oi.value) AS object_uuid
            FROM '.QubitProperty::TABLE_NAME.' a
            JOIN '.QubitPropertyI18n::TABLE_NAME.' ai ON ai.id = a.id AND ai.culture = a.source_culture
            JOIN '.QubitProperty::TABLE_NAME.' o ON o.object_id = a.object_id AND o.name = ?
            JOIN '.QubitPropertyI18n::TABLE_NAME.' oi ON oi.id = o.id AND oi.culture = o.source_culture
            JOIN '.QubitInformationObject::TABLE_NAME.' io ON io.id = a.object_id
            WHERE a.name = ? AND LOWER(ai.value) = ?',
            [self::OBJECT_UUID_PROPERTY, self::AIP_UUID_PROPERTY, $aipUuid],
            ['fetchMode' => PDO::FETCH_ASSOC]
        );

        foreach ($rows as $row) {
            if (self::isUuid($row['object_uuid'])) {
                $files[$row['object_uuid']] = (int) $row['object_id'];
            }
        }

        // Related to the AIP record but without an objectUUID: the intermediate
        // description created from the SIP-level dmdSec
        $sipLevel = QubitPdo::fetchColumn(
            'SELECT r.object_id FROM '.QubitRelation::TABLE_NAME.' r
            JOIN '.QubitAip::TABLE_NAME.' a ON a.id = r.subject_id
            JOIN '.QubitInformationObject::TABLE_NAME.' io ON io.id = r.object_id
            LEFT JOIN '.QubitProperty::TABLE_NAME.' p ON p.object_id = r.object_id AND p.name = ?
            WHERE r.type_id = ? AND LOWER(a.uuid) = ? AND p.id IS NULL
            ORDER BY r.object_id
            LIMIT 1',
            [self::OBJECT_UUID_PROPERTY, QubitTerm::AIP_RELATION_ID, $aipUuid]
        );

        return [
            'files' => $files,
            'sipLevel' => false === $sipLevel ? null : (int) $sipLevel,
        ];
    }

    /**
     * Every AIP UUID known from DIP imports (properties and AIP records).
     *
     * @return string[]
     */
    public static function getAllAipUuids()
    {
        $values = array_merge(
            QubitPdo::fetchAll(
                'SELECT DISTINCT i18n.value FROM '.QubitProperty::TABLE_NAME.' p
                JOIN '.QubitPropertyI18n::TABLE_NAME.' i18n ON i18n.id = p.id AND i18n.culture = p.source_culture
                JOIN '.QubitInformationObject::TABLE_NAME.' io ON io.id = p.object_id
                WHERE p.name = ?',
                [self::AIP_UUID_PROPERTY],
                ['fetchMode' => PDO::FETCH_COLUMN]
            ),
            QubitPdo::fetchAll(
                'SELECT DISTINCT a.uuid FROM '.QubitAip::TABLE_NAME.' a
                JOIN '.QubitRelation::TABLE_NAME.' r ON r.subject_id = a.id AND r.type_id = ?',
                [QubitTerm::AIP_RELATION_ID],
                ['fetchMode' => PDO::FETCH_COLUMN]
            )
        );

        $uuids = [];

        foreach ($values as $value) {
            if (self::isUuid($value)) {
                $uuids[strtolower($value)] = true;
            }
        }

        return array_keys($uuids);
    }

    public static function isUuid($value)
    {
        return 1 === preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $value
        );
    }
}
