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
 * Menu entries for the plugin pages, added to AtoM's own menus (menu table),
 * which administrators can then move, rename or delete in Admin > Menus:
 *
 * - Admin > "ISAD sync": the settings page;
 * - Manage > "Pending terms (ISAD)": the pending terms page.
 *
 * Created by meta-isad:install; an existing entry (matched by name) is left
 * as it is, so changes made in Admin > Menus are kept. AtoM caches the menus
 * as view partials: clear the cache (php symfony cc) after creating them.
 */
class metaIsadSyncMenus
{
    /**
     * @return array[] name, parent menu id, path, labels by culture
     */
    public static function entries()
    {
        return [
            [
                'name' => 'metaIsadSyncSettings',
                'parentId' => QubitMenu::ADMIN_ID,
                'path' => 'metaIsadSyncSettings/index',
                'labels' => ['en' => 'ISAD sync', 'pt_BR' => 'Sincronização ISAD'],
            ],
            [
                'name' => 'metaIsadSyncPendingTerms',
                'parentId' => QubitMenu::MANAGE_ID,
                'path' => 'metaIsadSyncPendingTerms/index',
                'labels' => ['en' => 'Pending terms (ISAD)', 'pt_BR' => 'Termos pendentes de avaliação (ISAD)'],
            ],
        ];
    }

    /**
     * Creates the missing entries.
     *
     * @return string[] names of the entries created
     */
    public static function install()
    {
        $created = [];

        foreach (self::entries() as $entry) {
            $criteria = new Criteria();
            $criteria->add(QubitMenu::NAME, $entry['name']);

            if (null !== QubitMenu::getOne($criteria) || null === QubitMenu::getById($entry['parentId'])) {
                continue;
            }

            $menu = new QubitMenu();
            $menu->parentId = $entry['parentId'];
            $menu->name = $entry['name'];
            $menu->path = $entry['path'];
            $menu->sourceCulture = 'en';

            foreach ($entry['labels'] as $culture => $label) {
                $menu->setLabel($label, ['culture' => $culture]);
            }

            $menu->save();
            $created[] = $entry['name'];
        }

        return $created;
    }
}
