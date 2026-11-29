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
 * AtoM job behind the Sync button and "Sync affected descriptions". The
 * report is written to the job output (Admin > Jobs).
 *
 * Registered for the Gearman worker by the plugin's config/gearman.yml; the
 * worker reads its abilities when it starts, so it must be restarted once
 * after the plugin is installed.
 *
 * Parameters: aipUuids (string[]) and, to sync part of the tree only,
 * scopeRootIds (int[]: these descriptions and their descendants, as when the
 * button is used on a description) or descriptionIds (int[]: exactly these
 * descriptions, as "Sync affected descriptions" does). The conflict rules
 * are read from the settings when the job runs; the job's user is the author
 * of the changes.
 */
class metaIsadSyncJob extends arBaseJob
{
    public const NAME = 'metaIsadSyncJob';

    protected $extraRequiredParameters = ['aipUuids'];

    public function runJob($parameters)
    {
        $scope = null;

        if (!empty($parameters['scopeRootIds'])) {
            $scope = [];

            foreach ((array) $parameters['scopeRootIds'] as $id) {
                if (null !== $root = QubitInformationObject::getById((int) $id)) {
                    $scope = array_merge($scope, metaIsadSyncAip::getSubtreeIds($root));
                }
            }
        } elseif (!empty($parameters['descriptionIds'])) {
            $scope = array_map('intval', (array) $parameters['descriptionIds']);
        }

        $aipUuids = array_values(array_filter((array) $parameters['aipUuids'], ['metaIsadSyncAip', 'isUuid']));

        if (0 === count($aipUuids)) {
            $this->error($this->i18n->__('No valid AIP UUID given.'));

            return false;
        }

        $user = QubitUser::getById($this->job->userId);
        $userName = null !== $user ? $user->username : 'unknown';

        $runner = new metaIsadSyncRunner(metaIsadSyncConflictRules::load(), $userName, false, function ($line) {
            $this->info($line);
        });

        $failed = $runner->run($aipUuids, false, null === $scope ? null : array_values(array_unique($scope)));

        if (0 < $failed) {
            $this->error($this->i18n->__('%1% of %2% AIP(s) could not be synced; see the output.', [
                '%1%' => $failed,
                '%2%' => count($aipUuids),
            ]));

            return false;
        }

        $this->job->setStatusCompleted();
        $this->job->save();

        return true;
    }
}
