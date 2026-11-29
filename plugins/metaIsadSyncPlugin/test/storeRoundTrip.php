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
 * Round-trip test of the plugin tables (metaIsadSyncTermStore,
 * metaIsadSyncChecksumStore). Everything runs inside a transaction that is
 * rolled back, so the database is left as it was.
 *
 * Requires meta-isad:install. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/storeRoundTrip.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$connection = Propel::getConnection();
$connection->beginTransaction();

try {
    $io = QubitInformationObject::ROOT_ID;
    $term = (int) QubitPdo::fetchColumn('SELECT id FROM term WHERE id <> ? LIMIT 1', [QubitTerm::ROOT_ID]);
    $user = QubitPdo::fetchColumn('SELECT id FROM user LIMIT 1');
    $user = false === $user ? null : (int) $user;

    // Pending terms (counts are relative: real pending terms may exist)
    $base = count(metaIsadSyncTermStore::listPending());
    $first = metaIsadSyncTermStore::recordPending('subject', '  Brasilia ', $io, 'subjectAccessPoints');
    $second = metaIsadSyncTermStore::recordPending('subject', 'Brasilia', $io, 'subjectAccessPoints');
    $check($first === $second, 'same value (trimmed) gives the same pending term');

    metaIsadSyncTermStore::recordPending('subject', 'Brasília', $io, 'subjectAccessPoints');
    metaIsadSyncTermStore::recordPending('place', 'Marília', $io, 'placeAccessPoints');
    $pending = count(metaIsadSyncTermStore::listPending());
    $check($base + 3 === $pending, 'accents keep values apart: 3 pending terms');
    $check(in_array($io, metaIsadSyncTermStore::affectedDescriptionIds(), true), 'affected descriptions');

    // Term mappings
    metaIsadSyncTermStore::addMapping('subject', 'Brasilia', $term, $user);
    $check($term === metaIsadSyncTermStore::findMapping('subject', 'Brasilia'), 'mapping found');
    $check(null === metaIsadSyncTermStore::findMapping('place', 'Brasilia'), 'mapping is per vocabulary');
    $check($pending - 1 === count(metaIsadSyncTermStore::listPending()), 'mapping removes the pending term');

    metaIsadSyncTermStore::addMapping('subject', 'Brasilia', $term, null);
    $check(1 === count(metaIsadSyncTermStore::listMappings()), 'mapping again replaces, no duplicate');

    // Ignored terms
    metaIsadSyncTermStore::ignore('place', 'Marília', $user);
    $check(metaIsadSyncTermStore::isIgnored('place', 'Marília'), 'ignored');
    $check($pending - 2 === count(metaIsadSyncTermStore::listPending()), 'ignore removes the pending term');

    $ignored = metaIsadSyncTermStore::listIgnored();
    metaIsadSyncTermStore::unignore($ignored[0]['id']);
    $check(!metaIsadSyncTermStore::isIgnored('place', 'Marília'), 'unignore');

    metaIsadSyncTermStore::ignore('subject', 'Brasilia', $user);
    metaIsadSyncTermStore::addMapping('subject', 'Brasilia', $term, $user);
    $check(!metaIsadSyncTermStore::isIgnored('subject', 'Brasilia'), 'mapping clears an ignore of the same value');

    $mappings = metaIsadSyncTermStore::listMappings();
    metaIsadSyncTermStore::deleteMapping($mappings[0]['id']);
    $check(null === metaIsadSyncTermStore::findMapping('subject', 'Brasilia'), 'mapping deleted');

    // Re-sync of a description
    metaIsadSyncTermStore::clearOccurrences($io);
    $check($base === count(metaIsadSyncTermStore::listPending()), 'clearOccurrences drops orphan pending terms');

    try {
        metaIsadSyncTermStore::recordPending('unknown', 'x', $io, 'subjectAccessPoints');
        $check(false, 'unknown vocabulary rejected');
    } catch (InvalidArgumentException $e) {
        $check(true, 'unknown vocabulary rejected');
    }

    // METS checksums
    $uuid = '1b4e28ba-2fa1-11d2-883f-0016d3cca427';
    $check(null === metaIsadSyncChecksumStore::get($uuid), 'no checksum yet');
    metaIsadSyncChecksumStore::set($uuid, '<mets>1</mets>');
    $check(metaIsadSyncChecksumStore::isUnchanged($uuid, '<mets>1</mets>'), 'same METS is unchanged');
    $check(!metaIsadSyncChecksumStore::isUnchanged($uuid, '<mets>2</mets>'), 'changed METS detected');
    metaIsadSyncChecksumStore::set($uuid, '<mets>2</mets>');
    $check(metaIsadSyncChecksumStore::isUnchanged($uuid, '<mets>2</mets>'), 'checksum updated');
} catch (Exception $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage().PHP_EOL;
    ++$failures;
}

$connection->rollBack();

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
