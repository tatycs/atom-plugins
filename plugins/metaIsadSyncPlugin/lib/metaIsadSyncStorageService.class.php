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
 * Reads the AIP METS from the Archivematica Storage Service (ADR 0002).
 *
 * Uses the connection configured for arStorageServicePlugin (settings
 * storage_service_api_url, storage_service_username, storage_service_api_key)
 * and the same "extract_file" endpoint as its extractFileAction (AtoM v2.10.2):
 *
 *   <api>/file/<uuid>/extract_file/?relative_path_to_file=<name>-<uuid>/data/METS.<uuid>.xml
 *
 * The AIP directory name comes from the package's "current_path" in the
 * Storage Service ("GET <api>/file/<uuid>/"), which also covers AIPs that
 * AtoM has no QubitAip record for.
 */
class metaIsadSyncStorageService
{
    public const TIMEOUT = 120;

    // Archive extensions the Storage Service uses for compressed AIPs
    private const ARCHIVE_EXTENSIONS = ['.tar.bz2', '.tar.gz', '.tar', '.7z', '.zip'];

    private $baseUrl;
    private $username;
    private $apiKey;

    /**
     * @param null|string $baseUrl  defaults to the AtoM setting
     * @param null|string $username defaults to the AtoM setting
     * @param null|string $apiKey   defaults to the AtoM setting
     */
    public function __construct($baseUrl = null, $username = null, $apiKey = null)
    {
        $this->baseUrl = rtrim(null !== $baseUrl ? $baseUrl : self::setting('storage_service_api_url'), '/');
        $this->username = null !== $username ? $username : self::setting('storage_service_username');
        $this->apiKey = null !== $apiKey ? $apiKey : self::setting('storage_service_api_key');

        if ('' === $this->baseUrl || '' === $this->username || '' === $this->apiKey) {
            throw new metaIsadSyncStorageServiceException(
                'The Storage Service connection is not configured (Admin > Settings > Storage Service).'
            );
        }
    }

    /**
     * Raw METS of an AIP.
     *
     * @param string $aipUuid
     *
     * @return string
     */
    public function fetchAipMets($aipUuid)
    {
        if (!metaIsadSyncAip::isUuid($aipUuid)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a UUID.', $aipUuid));
        }

        $aipUuid = strtolower($aipUuid);

        return $this->get(sprintf(
            '%s/file/%s/extract_file/?relative_path_to_file=%s',
            $this->baseUrl,
            $aipUuid,
            rawurlencode(self::metsPathWithinAip($this->aipDirectoryName($aipUuid), $aipUuid))
        ));
    }

    /**
     * "<name>-<uuid>" directory of the AIP, from the package's current_path.
     *
     * @param string $aipUuid
     *
     * @return string
     */
    public function aipDirectoryName($aipUuid)
    {
        $package = json_decode($this->get(sprintf('%s/file/%s/', $this->baseUrl, strtolower($aipUuid))), true);

        if (!is_array($package) || empty($package['current_path'])) {
            throw new metaIsadSyncStorageServiceException(sprintf('The Storage Service returned no path for AIP %s.', $aipUuid));
        }

        if (isset($package['package_type']) && 'AIP' !== $package['package_type']) {
            throw new metaIsadSyncStorageServiceException(sprintf('Package %s is not an AIP.', $aipUuid));
        }

        return self::directoryNameFromPath($package['current_path']);
    }

    /**
     * Example: "1a2b/.../photos-<uuid>.7z" => "photos-<uuid>".
     *
     * @param string $currentPath
     *
     * @return string
     */
    public static function directoryNameFromPath($currentPath)
    {
        $name = basename(rtrim($currentPath, '/'));

        foreach (self::ARCHIVE_EXTENSIONS as $extension) {
            if (0 === substr_compare(strtolower($name), $extension, -strlen($extension))) {
                return substr($name, 0, -strlen($extension));
            }
        }

        return $name;
    }

    /**
     * @param string $aipDirectoryName "<name>-<uuid>"
     * @param string $aipUuid
     *
     * @return string
     */
    public static function metsPathWithinAip($aipDirectoryName, $aipUuid)
    {
        return sprintf('%s/data/METS.%s.xml', $aipDirectoryName, strtolower($aipUuid));
    }

    /**
     * Authenticated GET, following the Storage Service redirects.
     *
     * @param string $url
     *
     * @return string response body
     */
    private function get($url)
    {
        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_HTTPHEADER => [
                sprintf('Authorization: ApiKey %s:%s', $this->username, $this->apiKey),
                'User-Agent: metaIsadSyncPlugin',
            ],
        ]);

        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if (false === $body) {
            throw new metaIsadSyncStorageServiceException(sprintf('Storage Service unreachable: %s', $error));
        }

        if (200 !== $status) {
            // The URL carries no credentials; they go in the Authorization header
            throw new metaIsadSyncStorageServiceException(
                sprintf('Storage Service returned HTTP %d for %s', $status, $url),
                $status
            );
        }

        return $body;
    }

    private static function setting($name)
    {
        if (null === $setting = QubitSetting::getByName($name)) {
            return '';
        }

        return trim((string) $setting->getValue(['sourceCulture' => true]));
    }
}

/**
 * Storage Service errors; the code is the HTTP status when there is one.
 */
class metaIsadSyncStorageServiceException extends RuntimeException
{
}
