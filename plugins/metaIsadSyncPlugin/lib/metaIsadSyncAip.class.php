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
     * @return null|string
     */
    public static function getAipUuid(QubitInformationObject $resource)
    {
        if (null === $resource->id) {
            return null;
        }

        $property = QubitProperty::getOneByObjectIdAndName($resource->id, self::AIP_UUID_PROPERTY);

        if (null === $property) {
            return null;
        }

        $uuid = trim((string) $property->getValue(['sourceCulture' => true]));

        return self::isUuid($uuid) ? strtolower($uuid) : null;
    }

    public static function isUuid($value)
    {
        return 1 === preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            (string) $value
        );
    }
}
