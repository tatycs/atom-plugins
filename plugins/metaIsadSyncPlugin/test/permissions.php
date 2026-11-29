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

/*
 * Test of metaIsadSyncPermissions (ADR 0011) with real AtoM users. Settings are
 * written in a transaction that is rolled back. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/permissions.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$sfUser = sfContext::getInstance()->getUser();

$setGroups = function ($name, array $groups) {
    if (null === $setting = QubitSetting::getByName($name)) {
        $setting = new QubitSetting();
        $setting->name = $name;
        $setting->sourceCulture = 'en';
    }

    $setting->setValue(metaIsadSyncPermissions::encode($groups), ['sourceCulture' => true]);
    $setting->save();
};

// An administrator and a user who is not one, with one of their groups
$admin = null;
$other = null;
$otherGroup = null;

foreach (QubitUser::getAll() as $user) {
    if ($user->hasGroup(QubitAclGroup::ADMINISTRATOR_ID)) {
        $admin = $admin ?: $user;

        continue;
    }

    if (null === $other) {
        $other = $user;

        foreach ($user->getAclGroups() as $group) {
            if (QubitAclGroup::AUTHENTICATED_ID != $group->id) {
                $otherGroup = (int) $group->id;
            }
        }
    }
}

if (null === $admin || null === $other) {
    echo "SKIP: needs an administrator and a non-administrator user\n";

    return;
}

echo "users: admin={$admin->username}, other={$other->username} (group ".var_export($otherGroup, true).")\n";

$connection = Propel::getConnection();
$connection->beginTransaction();

try {
    // Anonymous
    if ($sfUser->isAuthenticated()) {
        $sfUser->signOut();
    }
    $check(!metaIsadSyncPermissions::canRun($sfUser) && !metaIsadSyncPermissions::canManage($sfUser), 'anonymous can do nothing');

    // Defaults: settings for administrators, running for every logged-in user
    $setGroups(metaIsadSyncPermissions::MANAGE, [QubitAclGroup::ADMINISTRATOR_ID]);
    $setGroups(metaIsadSyncPermissions::RUN, [QubitAclGroup::AUTHENTICATED_ID]);

    $sfUser->signIn($other);
    $check(metaIsadSyncPermissions::canRun($sfUser), 'default: any logged-in user can run');
    $check(!metaIsadSyncPermissions::canManage($sfUser), 'default: non-administrator cannot manage');

    // Nobody chosen: only administrators
    $setGroups(metaIsadSyncPermissions::RUN, []);
    $setGroups(metaIsadSyncPermissions::MANAGE, []);
    $check(!metaIsadSyncPermissions::canRun($sfUser), 'no group chosen: non-administrator cannot run');

    $sfUser->signOut();
    $sfUser->signIn($admin);
    $check(metaIsadSyncPermissions::canRun($sfUser) && metaIsadSyncPermissions::canManage($sfUser), 'administrator can always run and manage');

    // The user's own group chosen
    if (null !== $otherGroup) {
        $setGroups(metaIsadSyncPermissions::RUN, [$otherGroup]);
        $setGroups(metaIsadSyncPermissions::MANAGE, [$otherGroup]);
        $sfUser->signOut();
        $sfUser->signIn($other);
        $check(metaIsadSyncPermissions::canRun($sfUser) && metaIsadSyncPermissions::canManage($sfUser), 'group chosen: its members can run and manage');
    } else {
        echo "SKIP group check (the non-administrator user is in no group)\n";
    }

    // Selectable groups exclude root, anonymous and administrator
    $selectable = array_keys(metaIsadSyncPermissions::selectableGroups());
    $check(
        !array_intersect($selectable, [QubitAclGroup::ROOT_ID, QubitAclGroup::ANONYMOUS_ID, QubitAclGroup::ADMINISTRATOR_ID])
            && in_array(QubitAclGroup::AUTHENTICATED_ID, $selectable),
        'selectable groups: authenticated and custom groups, never administrator or anonymous'
    );
} catch (Exception $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage().PHP_EOL;
    ++$failures;
}

$connection->rollBack();

if ($sfUser->isAuthenticated()) {
    $sfUser->signOut();
}

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
