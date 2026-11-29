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
 * Which AtoM user groups may manage the plugin settings and which may run the
 * plugin (Sync button, pending terms page, "Sync affected descriptions"),
 * chosen by each institution on the settings page (ADR 0011).
 *
 * Administrators can always do both, so nobody locks the plugin by mistake.
 * Running still needs AtoM's own permissions: editing the description, and
 * creating terms or authority records to add pending terms.
 *
 * Stored as AtoM settings holding a JSON list of acl_group ids.
 */
class metaIsadSyncPermissions
{
    public const MANAGE = 'meta_isad_sync_groups_manage';
    public const RUN = 'meta_isad_sync_groups_run';

    /**
     * Defaults keep the behaviour before this option existed: settings for
     * administrators only; running for any logged-in user who can edit.
     *
     * @return array<string, int[]>
     */
    public static function defaults()
    {
        return [
            self::MANAGE => [QubitAclGroup::ADMINISTRATOR_ID],
            self::RUN => [QubitAclGroup::AUTHENTICATED_ID],
        ];
    }

    /**
     * Groups that can be chosen: every group except the root and anonymous
     * (the plugin always needs a logged-in user) and administrator (always
     * allowed).
     *
     * @return array<int, string> group id => name in the user's culture
     */
    public static function selectableGroups()
    {
        $groups = [];

        $criteria = new Criteria();
        $criteria->add(QubitAclGroup::ID, [QubitAclGroup::ROOT_ID, QubitAclGroup::ANONYMOUS_ID, QubitAclGroup::ADMINISTRATOR_ID], Criteria::NOT_IN);
        $criteria->addAscendingOrderByColumn(QubitAclGroup::ID);

        foreach (QubitAclGroup::get($criteria) as $group) {
            $groups[(int) $group->id] = (string) $group->getName(['cultureFallback' => true]);
        }

        return $groups;
    }

    /**
     * @param string $setting MANAGE or RUN
     *
     * @return int[]
     */
    public static function groups($setting)
    {
        $defaults = self::defaults();

        if (null === $row = QubitSetting::getByName($setting)) {
            return $defaults[$setting];
        }

        $value = json_decode((string) $row->getValue(['sourceCulture' => true]), true);

        return is_array($value) ? array_map('intval', $value) : $defaults[$setting];
    }

    /**
     * @param int[] $groupIds
     *
     * @return string value stored in the setting
     */
    public static function encode(array $groupIds)
    {
        return json_encode(array_values(array_unique(array_map('intval', $groupIds))));
    }

    public static function canManage(sfUser $user = null)
    {
        return self::allows(self::MANAGE, $user);
    }

    public static function canRun(sfUser $user = null)
    {
        return self::allows(self::RUN, $user);
    }

    private static function allows($setting, sfUser $user = null)
    {
        if (null === $user) {
            $user = sfContext::getInstance()->getUser();
        }

        if (!$user->isAuthenticated()) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        $groups = self::groups($setting);

        if (0 === count($groups) || !isset($user->user) || !$user->user instanceof QubitUser) {
            return false;
        }

        // QubitUser::hasGroup() counts every user in the authenticated group
        return $user->user->hasGroup($groups);
    }
}
