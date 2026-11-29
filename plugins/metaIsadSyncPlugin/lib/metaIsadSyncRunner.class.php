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
 * Runs a Sync over a list of AIPs, for the command line and the AtoM job:
 * reads each METS from the Storage Service, applies it with
 * metaIsadSyncEngine, and stores the METS checksum after a run without
 * errors (used by --all to skip unchanged AIPs).
 */
class metaIsadSyncRunner
{
    private $rules;
    private $userName;
    private $dryRun;
    private $log;

    /**
     * @param array<string, string> $rules
     * @param string                $userName
     * @param bool                  $dryRun
     * @param callable              $log      receives each line of output
     */
    public function __construct(array $rules, $userName, $dryRun, callable $log)
    {
        $this->rules = $rules;
        $this->userName = $userName;
        $this->dryRun = (bool) $dryRun;
        $this->log = $log;
    }

    /**
     * @param string[]   $aipUuids
     * @param bool       $skipUnchanged skip AIPs whose METS checksum did not change
     * @param null|int[] $scope         description ids to sync; null for whole AIPs
     *
     * @return int number of AIPs that failed
     */
    public function run(array $aipUuids, $skipUnchanged = false, array $scope = null)
    {
        if (0 < count($missing = metaIsadSyncSchema::missingTables())) {
            $this->log('Plugin tables missing; run meta-isad:install first: '.implode(', ', $missing));

            return count($aipUuids);
        }

        $engine = new metaIsadSyncEngine($this->rules, $this->userName, $this->dryRun);
        $failed = 0;

        foreach ($aipUuids as $aipUuid) {
            try {
                $mets = (new metaIsadSyncStorageService())->fetchAipMets($aipUuid);
            } catch (Exception $e) {
                $this->log(sprintf('AIP %s: %s', $aipUuid, $e->getMessage()));
                ++$failed;

                continue;
            }

            if ($skipUnchanged && metaIsadSyncChecksumStore::isUnchanged($aipUuid, $mets)) {
                $this->log(sprintf('AIP %s: METS unchanged since the last sync, skipped', $aipUuid));

                continue;
            }

            $report = $engine->syncAip($aipUuid, $mets, $scope);

            if (null !== $scope) {
                $this->log(sprintf('Scope: %d description(s) where the sync was started', count($scope)));
            }

            foreach (explode(PHP_EOL, rtrim($report->toText())) as $line) {
                $this->log($line);
            }

            if (0 < count($report->errors)) {
                ++$failed;
            } elseif (!$this->dryRun && null === $scope) {
                // Only a sync of the whole AIP marks its METS as processed;
                // otherwise --all would skip parts that were never synced
                metaIsadSyncChecksumStore::set($aipUuid, $mets);
            }
        }

        return $failed;
    }

    private function log($line)
    {
        call_user_func($this->log, $line);
    }
}
