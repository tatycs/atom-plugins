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
 * Test of metaIsadSyncMetsReader against test/fixtures/METS.reingested.xml and
 * of the path helpers of metaIsadSyncStorageService. Reads nothing from the
 * database and the network. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/metsReader.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$reader = new metaIsadSyncMetsReader(file_get_contents(__DIR__.'/fixtures/METS.reingested.xml'));

$foto1 = '11111111-1111-4111-8111-111111111111';
$foto2 = '22222222-2222-4222-8222-222222222222';
$doc = '33333333-3333-4333-8333-333333333333';
$preservation = '44444444-4444-4444-8444-444444444444';

// SIP level
$sip = $reader->getSipLevel();
$check(null !== $sip, 'SIP-level row found');
$check(['Série'] === $sip['isad']['levelOfDescription'], 'SIP level: levelOfDescription');
$check(['Fotografias de eventos acadêmicos.'] === $sip['isad']['scopeAndContent'], 'SIP level: scopeAndContent');
$check(['Fotografias da Faculdade'] === $sip['dc']['title'], 'SIP level: DC title');
$check('dmdSec_2' === $sip['dmdSecIds']['custom'], 'logical structMap ignored for the SIP level');

// Files
$files = $reader->getFiles();
$check([$foto1, $foto2] === array_keys($files), 'only original files with metadata (no preservation copy, no doc.pdf)');
$check(!isset($files[$doc]) && !isset($files[$preservation]), 'doc.pdf and preservation file absent');

// Reingest: superseded dmdSecs ignored
$check('dmdSec_7' === $files[$foto1]['dmdSecIds']['dc'], 'foto1: DC update wins over superseded original');
$check('dmdSec_8' === $files[$foto1]['dmdSecIds']['custom'], 'foto1: CUSTOM update wins over superseded original');
$check(['Formatura de 1965'] === $files[$foto1]['isad']['title'], 'foto1: title from the update');
$check(['1965'] === $files[$foto1]['dc']['date'], 'foto1: DC date');

// Multiple values: repeated columns and "|"
$check(
    ['Formaturas', 'Ensino superior', 'Universidades'] === $files[$foto1]['isad']['subjectAccessPoints'],
    'foto1: repeated column and "|" values'
);
$check(['Marília'] === $files[$foto1]['isad']['placeAccessPoints'], 'foto1: accents kept');
$check(['1965-12-10'] === $files[$foto1]['isad']['eventStartDates'], 'foto1: eventStartDates');
$check([] === $files[$foto1]['isad']['generalNote'], 'foto1: blank column kept as [] (emptied in Archivematica)');
$check(!isset($files[$foto1]['isad']['archivalHistory']), 'foto1: absent column not in the result');

// ADR 0010: a column of the superseded dmdSec missing from the update is emptied
$check([] === $files[$foto1]['isad']['arrangement'], 'foto1: column removed in the reingest counts as emptied');
$check(['arrangement'] === $files[$foto1]['removedIsad'], 'foto1: removed column listed');
$check(['Formatura de 1965'] === $files[$foto1]['isad']['title'], 'foto1: column kept in the reingest keeps the new value');
$check([] === $files[$foto2]['removedIsad'], 'foto2: nothing removed');
$check(['Cerimônia | colação de grau'] === $files[$foto1]['isad']['scopeAndContent'], 'foto1: "|" kept in free text');

// Unknown isad_* elements reported, other custom columns ignored
$unknown = $files[$foto1]['unknownIsad'];
sort($unknown);
$check(['isad_legacyid', 'isad_scopeandcontnt'] === $unknown, 'foto1: excluded column and typo reported');
$check(!isset($files[$foto1]['isad']['legacyId']), 'foto1: excluded column not synced');

// Tie on CREATED and deleted dmdSec
$check('dmdSec_9' === $files[$foto2]['dmdSecIds']['custom'], 'foto2: CREATED tie, later DMDID wins');
$check(['Segunda nota (vence o empate)'] === $files[$foto2]['isad']['generalNote'], 'foto2: generalNote from the winner');
$check('dmdSec_5' === $files[$foto2]['dmdSecIds']['dc'], 'foto2: deleted DC dmdSec ignored');
$check(['Marília'] === $files[$foto2]['dc']['spatial'], 'foto2: dcterms element read');

// Subfolder rows: the fixture's "sub" folder has no metadata
$check([] === $reader->getDirectoryRows(), 'no subfolder row with metadata in the fixture');

// Splitting helper
$check(['a', 'b', 'c'] === metaIsadSyncMetsReader::splitValues([' a |b', '', ' | c ']), 'splitValues');

// Invalid XML
try {
    new metaIsadSyncMetsReader('<mets:mets');
    $check(false, 'invalid XML rejected');
} catch (InvalidArgumentException $e) {
    $check(true, 'invalid XML rejected');
}

// Entities are not expanded from external sources
$xxe = '<?xml version="1.0"?><!DOCTYPE m [<!ENTITY x SYSTEM "file:///etc/passwd">]>'
    .'<mets:mets xmlns:mets="http://www.loc.gov/METS/"><mets:dmdSec ID="d1"><mets:mdWrap MDTYPE="OTHER" OTHERMDTYPE="CUSTOM">'
    .'<mets:xmlData><isad_title>&x;</isad_title></mets:xmlData></mets:mdWrap></mets:dmdSec>'
    .'<mets:structMap TYPE="physical"><mets:div><mets:div DMDID="d1"/></mets:div></mets:structMap></mets:mets>';
$xxeSip = (new metaIsadSyncMetsReader($xxe))->getSipLevel();
$check(null === $xxeSip || !isset($xxeSip['isad']['title']) || false === strpos(implode('', $xxeSip['isad']['title']), 'root:'), 'external entities not loaded');

// Storage Service path helpers
$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$check('fotos-'.$uuid === metaIsadSyncStorageService::directoryNameFromPath('1a2b/3c4d/fotos-'.$uuid.'.7z'), 'directory name from .7z path');
$check('fotos-'.$uuid === metaIsadSyncStorageService::directoryNameFromPath('x/fotos-'.$uuid.'.tar.gz'), 'directory name from .tar.gz path');
$check('fotos-'.$uuid === metaIsadSyncStorageService::directoryNameFromPath('x/fotos-'.$uuid.'/'), 'directory name from uncompressed AIP');
$check(
    'fotos-'.$uuid.'/data/METS.'.$uuid.'.xml' === metaIsadSyncStorageService::metsPathWithinAip('fotos-'.$uuid, strtoupper($uuid)),
    'METS path within AIP'
);

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
