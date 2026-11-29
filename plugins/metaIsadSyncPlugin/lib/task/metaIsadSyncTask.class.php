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
 * Command line Sync (specification, section "Triggers").
 *
 *   php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync \
 *       --user=<user> (--aip=<uuid> | --slug=<slug> | --all) [--dry-run]
 *
 * AtoM's own "symfony" script does not discover tasks of plugins enabled in
 * Admin > Plugins; bin/meta-isad does (ADR 0008).
 *
 * Each AIP's METS is read from the Storage Service and applied by
 * metaIsadSyncEngine; the report is printed. With --all, AIPs whose METS
 * checksum did not change since the last Sync are skipped.
 */
class metaIsadSyncTask extends arBaseTask
{
    /**
     * @see sfTask
     *
     * @param mixed $arguments
     * @param mixed $options
     */
    public function execute($arguments = [], $options = [])
    {
        parent::execute($arguments, $options);

        $targets = array_filter([
            'aip' => !empty($options['aip']),
            'slug' => !empty($options['slug']),
            'all' => !empty($options['all']),
        ]);

        if (1 !== count($targets)) {
            throw new sfException('Give exactly one of --aip, --slug or --all.');
        }

        if (empty($options['user'])) {
            throw new sfException('--user is required (cron uses a dedicated service user).');
        }

        // Same lookup as lib/task/tools/promoteUserToAdminTask.class.php (AtoM v2.10.2)
        $criteria = new Criteria();
        $criteria->add(QubitUser::USERNAME, $options['user']);

        if (null === $user = QubitUser::getOne($criteria)) {
            throw new sfException(sprintf('AtoM user "%s" not found.', $options['user']));
        }

        try {
            $rules = metaIsadSyncConflictRules::override(
                metaIsadSyncConflictRules::load(),
                $options
            );
        } catch (InvalidArgumentException $e) {
            throw new sfException($e->getMessage());
        }

        $aipUuids = $this->resolveAips($options);

        foreach ($rules as $name => $value) {
            $this->logSection('meta-isad', sprintf(
                '--%s=%s',
                metaIsadSyncConflictRules::$RULES[$name]['cli'],
                $value
            ));
        }

        $dryRun = !empty($options['dry-run']);

        $this->logSection('meta-isad', sprintf(
            'User "%s"; %d AIP(s)%s',
            $user->username,
            count($aipUuids),
            $dryRun ? '; dry run, nothing is saved' : ''
        ));

        if (0 < count(metaIsadSyncSchema::missingTables())) {
            throw new sfException('Plugin tables missing; run meta-isad:install first.');
        }

        $engine = new metaIsadSyncEngine($rules, $user->username, $dryRun);
        $failed = 0;

        foreach ($aipUuids as $aipUuid) {
            try {
                $mets = (new metaIsadSyncStorageService())->fetchAipMets($aipUuid);
            } catch (Exception $e) {
                $this->logSection('meta-isad', sprintf('AIP %s: %s', $aipUuid, $e->getMessage()), null, 'ERROR');
                ++$failed;

                continue;
            }

            // --all skips AIPs whose METS did not change since the last Sync
            if (!empty($options['all']) && metaIsadSyncChecksumStore::isUnchanged($aipUuid, $mets)) {
                $this->logSection('meta-isad', sprintf('AIP %s: METS unchanged, skipped', $aipUuid));

                continue;
            }

            $report = $engine->syncAip($aipUuid, $mets);

            echo $report->toText();

            if (0 < count($report->errors)) {
                ++$failed;
            } elseif (!$dryRun) {
                metaIsadSyncChecksumStore::set($aipUuid, $mets);
            }
        }

        return 0 === $failed ? 0 : 1;
    }

    /**
     * @see sfTask
     */
    protected function configure()
    {
        $this->addOptions([
            new sfCommandOption('application', null, sfCommandOption::PARAMETER_OPTIONAL, 'The application name', true),
            new sfCommandOption('env', null, sfCommandOption::PARAMETER_REQUIRED, 'The environment', 'cli'),
            new sfCommandOption('connection', null, sfCommandOption::PARAMETER_REQUIRED, 'The connection name', 'propel'),
            new sfCommandOption('aip', null, sfCommandOption::PARAMETER_REQUIRED, 'UUID of the AIP whose descriptions are synced'),
            new sfCommandOption('slug', null, sfCommandOption::PARAMETER_REQUIRED, 'Slug of a description; syncs every description of its AIP'),
            new sfCommandOption('all', null, sfCommandOption::PARAMETER_NONE, 'Sync every imported AIP (for cron); unchanged METS files are skipped'),
            new sfCommandOption('user', null, sfCommandOption::PARAMETER_REQUIRED, 'AtoM username recorded as the author of the changes'),
            new sfCommandOption('on-different', null, sfCommandOption::PARAMETER_REQUIRED, 'Override for this run: update|keep'),
            new sfCommandOption('on-empty-in-atom', null, sfCommandOption::PARAMETER_REQUIRED, 'Override for this run: fill|skip'),
            new sfCommandOption('on-emptied-in-mets', null, sfCommandOption::PARAMETER_REQUIRED, 'Override for this run: clear|keep'),
            new sfCommandOption('dry-run', null, sfCommandOption::PARAMETER_NONE, 'Show the report without saving anything'),
        ]);

        $this->namespace = 'meta-isad';
        $this->name = 'sync';
        $this->briefDescription = 'Sync ISAD metadata from Archivematica AIP METS files to AtoM descriptions';
        $this->detailedDescription = <<<'EOF'
Applies the ISAD metadata recorded in an Archivematica AIP METS to the AtoM
descriptions created from that AIP by a DIP import.

  php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=sync-bot --aip=<uuid>
  php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=sync-bot --slug=<description-slug>
  php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=sync-bot --all

The conflict rules come from the plugin settings page; --on-different,
--on-empty-in-atom and --on-emptied-in-mets override them for one run.
EOF;
    }

    /**
     * AIP UUIDs selected by --aip, --slug or --all.
     *
     * @return string[]
     */
    private function resolveAips(array $options)
    {
        if (!empty($options['aip'])) {
            if (!metaIsadSyncAip::isUuid($options['aip'])) {
                throw new sfException(sprintf('"%s" is not a UUID.', $options['aip']));
            }

            return [strtolower($options['aip'])];
        }

        if (!empty($options['slug'])) {
            $resource = QubitInformationObject::getBySlug($options['slug']);

            if (null === $resource) {
                throw new sfException(sprintf('Description "%s" not found.', $options['slug']));
            }

            if (null === $uuid = metaIsadSyncAip::getAipUuid($resource)) {
                throw new sfException(sprintf('Description "%s" was not created by a DIP import.', $options['slug']));
            }

            return [$uuid];
        }

        // --all: every AIP known from DIP imports
        return metaIsadSyncAip::getAllAipUuids();
    }
}
