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
 * Web-level test of metaIsadSyncPlugin permissions (ADR 0011) as a user who is
 * not an administrator. Requests run in-process through sfBrowser in the
 * "test" environment; the user is signed in by the script, so it is created
 * without a password and nobody can log in with it. The "run" setting is
 * changed during the test and restored at the end. From the AtoM root:
 *
 *   php plugins/metaIsadSyncPlugin/test/webPermissions.php create
 *   php plugins/metaIsadSyncPlugin/test/webPermissions.php test
 *   php plugins/metaIsadSyncPlugin/test/webPermissions.php delete
 *
 * The description slug below must exist and the editor group must be able to
 * edit it.
 */

require_once dirname(__DIR__, 3).'/config/ProjectConfiguration.class.php';
$configuration = ProjectConfiguration::getApplicationConfiguration('qubit', 'test', false);
sfContext::createInstance($configuration);
$databaseManager = new sfDatabaseManager($configuration);

$mode = $argv[1] ?? 'test';
$username = 'teste-isad';

$find = function () use ($username) {
    $c = new Criteria();
    $c->add(QubitUser::USERNAME, $username);

    return QubitUser::getOne($c);
};

if ('create' === $mode) {
    if (null !== $find()) {
        exit("exists\n");
    }
    $u = new QubitUser();
    $u->username = $username;
    $u->email = 'teste-isad@example.invalid';
    $u->authorizedFormOfName = 'Teste ISAD (sem senha)';
    $u->active = true;
    $g = new QubitAclUserGroup();
    $g->groupId = QubitAclGroup::EDITOR_ID;
    $u->aclUserGroups[] = $g;
    $u->save();
    echo "created id={$u->id} hash=".var_export($u->passwordHash, true)."\n";
    exit;
}

if ('delete' === $mode) {
    if (null === $u = $find()) {
        exit("none\n");
    }
    $u->delete();
    echo "deleted\n";
    exit;
}

$user = $find() or exit("no user\n");

$failures = 0;
$check = function ($ok, $label) use (&$failures) {
    echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $ok ? 0 : 1;
};

$setRun = function ($value) {
    $s = QubitSetting::getByName(metaIsadSyncPermissions::RUN);
    if (null === $s) {
        if (null === $value) {
            return;
        }
        $s = new QubitSetting();
        $s->name = metaIsadSyncPermissions::RUN;
        $s->sourceCulture = 'en';
    }
    if (null === $value) {
        $s->delete();

        return;
    }
    $s->setValue($value, ['sourceCulture' => true]);
    $s->save();
};
$orig = QubitSetting::getByName(metaIsadSyncPermissions::RUN);
$origValue = null === $orig ? null : (string) $orig->getValue(['sourceCulture' => true]);

$request = function ($path) use ($user) {
    $b = new sfBrowser('localhost');
    $b->addListener('context.load_factories', function ($event) use ($user) {
        $event->getSubject()->getUser()->signIn($user);
    });
    $b->get($path);
    $r = $b->getResponse();
    $ctx = $b->getContext();

    return [
        'code' => $r->getStatusCode(),
        'body' => $r->getContent(),
        'module' => $ctx->getModuleName(),
        'action' => $ctx->getActionName(),
    ];
};

$slug = 'video-do-susto-teste-de-autoridade';

try {
    // Default: "autenticado" may run
    $setRun(json_encode([QubitAclGroup::AUTHENTICATED_ID]));

    $r = $request("/index.php/{$slug}");
    $check(200 == $r['code'], "description page 200 ({$r['code']})");
    $check(false !== strpos($r['body'], 'metaIsadSync/sync'), 'Sync button shown to editor (run = autenticado)');

    $r = $request('/index.php/metaIsadSyncPendingTerms');
    $check(200 == $r['code'] && 'metaIsadSyncPendingTerms' == $r['module'], "pending terms page opens ({$r['code']} {$r['module']}/{$r['action']})");

    $r = $request('/index.php/metaIsadSyncSettings');
    $check('metaIsadSyncSettings' != $r['module'] || 200 != $r['code'], "settings page refused ({$r['code']} {$r['module']}/{$r['action']})");

    // Only administrators may run
    $setRun(json_encode([]));

    $r = $request("/index.php/{$slug}");
    $check(false === strpos($r['body'], 'metaIsadSync/sync'), 'Sync button hidden (run = none)');

    $r = $request('/index.php/metaIsadSyncPendingTerms');
    $check('metaIsadSyncPendingTerms' != $r['module'] || 200 != $r['code'], "pending terms refused ({$r['code']} {$r['module']}/{$r['action']})");

    // Editor group explicitly allowed
    $setRun(json_encode([QubitAclGroup::EDITOR_ID]));
    $r = $request("/index.php/{$slug}");
    $check(false !== strpos($r['body'], 'metaIsadSync/sync'), 'Sync button shown (run = editor)');
} finally {
    $setRun($origValue);
    echo 'run setting restored to '.var_export($origValue, true).PHP_EOL;
}

echo $failures ? "{$failures} FAILED\n" : "ALL PASS\n";
