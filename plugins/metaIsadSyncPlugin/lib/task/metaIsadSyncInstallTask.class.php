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
 * Creates the plugin tables (ADR 0009). Safe to run again after an upgrade.
 *
 *   php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install
 */
class metaIsadSyncInstallTask extends arBaseTask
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

        $created = metaIsadSyncSchema::install();

        foreach (array_keys(metaIsadSyncSchema::statements()) as $table) {
            $this->logSection('meta-isad', sprintf(
                '%s: %s',
                $table,
                in_array($table, $created) ? 'created' : 'already present'
            ));
        }

        if (0 < count($missing = metaIsadSyncSchema::missingTables())) {
            throw new sfException('Tables still missing: '.implode(', ', $missing));
        }

        // Admin > ISAD sync and Manage > Pending terms (ISAD)
        $menus = metaIsadSyncMenus::install();

        foreach (metaIsadSyncMenus::entries() as $entry) {
            $this->logSection('meta-isad', sprintf(
                'menu %s: %s',
                $entry['name'],
                in_array($entry['name'], $menus) ? 'created' : 'already present'
            ));
        }

        if (0 < count($menus)) {
            $this->logSection('meta-isad', 'Clear the cache (php symfony cc) to show the new menu entries.');
        }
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
        ]);

        $this->namespace = 'meta-isad';
        $this->name = 'install';
        $this->briefDescription = 'Create the metaIsadSyncPlugin tables (safe to run again)';
        $this->detailedDescription = <<<'EOF'
Creates the tables of metaIsadSyncPlugin (pending terms, term mappings, ignored
terms and METS checksums) and its menu entries (Admin > ISAD sync, Manage >
Pending terms (ISAD)) when they do not exist. Existing tables, rows and menu
entries are kept. Run it after installing or upgrading the plugin, then clear
the cache.
EOF;
    }
}
