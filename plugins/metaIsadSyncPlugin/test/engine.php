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
 * Test of metaIsadSyncEngine: conflict rules, Dublin Core precedence, free-text
 * fields and notes. Uses descriptions that are never saved, and a dry run of
 * syncAip() with the fixture METS for an AIP that has no descriptions, so the
 * database is only read. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/engine.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$rules = function ($different, $empty, $emptied) {
    return [
        metaIsadSyncConflictRules::ON_DIFFERENT => $different,
        metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM => $empty,
        metaIsadSyncConflictRules::ON_EMPTIED_IN_METS => $emptied,
    ];
};

$newDescription = function (array $fields) {
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';

    foreach ($fields as $name => $value) {
        $io->__set($name, $value, ['sourceCulture' => true]);
    }

    return $io;
};

$outcomes = function (metaIsadSyncReport $report) {
    $result = [];
    foreach ($report->fields as $entry) {
        $result[$entry['field']] = $entry['outcome'];
    }

    return $result;
};

$defaults = $rules('keep', 'fill', 'keep');
$permissive = $rules('update', 'fill', 'clear');
$strict = $rules('keep', 'skip', 'keep');

// decide(): the conflict rule table of the specification
$engine = new metaIsadSyncEngine($defaults, 'test');
$check(null === $engine->decide(false, false, true), 'equal values: nothing');
$check(null === $engine->decide(true, true, true), 'both empty: nothing');
$check(metaIsadSyncReport::KEPT_DIFFERENT === $engine->decide(false, false, false), 'default: different values kept');
$check(metaIsadSyncReport::FILLED === $engine->decide(true, false, false), 'default: empty in AtoM filled');
$check(metaIsadSyncReport::KEPT_EMPTIED === $engine->decide(false, true, false), 'default: emptied in Archivematica kept');
$engine = new metaIsadSyncEngine($permissive, 'test');
$check(metaIsadSyncReport::UPDATED === $engine->decide(false, false, false), 'update: different values updated');
$check(metaIsadSyncReport::CLEARED === $engine->decide(false, true, false), 'clear: emptied value cleared');
$engine = new metaIsadSyncEngine($strict, 'test');
$check(metaIsadSyncReport::NOT_FILLED === $engine->decide(true, false, false), 'skip: empty in AtoM not filled');

// Free-text fields with the default rules
$entry = [
    'dc' => [],
    'isad' => [
        'title' => ['Novo título'],
        'scopeAndContent' => ['Primeiro parágrafo', 'Segundo parágrafo'],
        'archivalHistory' => [],
        'appraisal' => ["Igual\r\n"],
    ],
    'unknownIsad' => ['isad_scopeandcontnt'],
];
$io = $newDescription([
    'title' => 'Título antigo',
    'archivalHistory' => 'História no AtoM',
    'appraisal' => 'Igual',
    'arrangement' => 'Não está no METS',
]);
$report = new metaIsadSyncReport('test', 'test', $defaults);
$changed = (new metaIsadSyncEngine($defaults, 'test'))->applyEntry($io, $entry, $report);
$result = $outcomes($report);
$check($changed, 'default rules: description changed');
$check(metaIsadSyncReport::KEPT_DIFFERENT === $result['title'], 'default rules: title kept');
$check('Título antigo' === $io->__get('title', ['sourceCulture' => true]), 'default rules: title value unchanged');
$check(metaIsadSyncReport::FILLED === $result['scopeAndContent'], 'default rules: scopeAndContent filled');
$check(
    "Primeiro parágrafo\nSegundo parágrafo" === $io->__get('scopeAndContent', ['sourceCulture' => true]),
    'repeated free-text column joined with a line break'
);
$check(metaIsadSyncReport::KEPT_EMPTIED === $result['archivalHistory'], 'default rules: emptied value kept');
$check(!isset($result['appraisal']), 'CRLF and trailing space ignored when comparing');
$check(!isset($result['arrangement']), 'column absent from the METS not touched');
$check('Não está no METS' === $io->__get('arrangement', ['sourceCulture' => true]), 'absent column value unchanged');
$check(1 === count($report->unknownElements), 'unknown ISAD element reported');

// Same row with the permissive rules
$io = $newDescription(['title' => 'Título antigo', 'archivalHistory' => 'História no AtoM']);
$report = new metaIsadSyncReport('test', 'test', $permissive);
(new metaIsadSyncEngine($permissive, 'test'))->applyEntry($io, $entry, $report);
$result = $outcomes($report);
$check(metaIsadSyncReport::UPDATED === $result['title'], 'update rule: title updated');
$check('Novo título' === $io->__get('title', ['sourceCulture' => true]), 'update rule: new title written');
$check(metaIsadSyncReport::CLEARED === $result['archivalHistory'], 'clear rule: archivalHistory cleared');
$check('' === (string) $io->__get('archivalHistory', ['sourceCulture' => true]), 'clear rule: value removed');

// Strict rules
$io = $newDescription([]);
$report = new metaIsadSyncReport('test', 'test', $strict);
$changed = (new metaIsadSyncEngine($strict, 'test'))->applyEntry($io, ['dc' => [], 'isad' => ['title' => ['X']], 'unknownIsad' => []], $report);
$check(!$changed && metaIsadSyncReport::NOT_FILLED === $outcomes($report)['title'], 'skip rule: empty field not filled');

// Dublin Core precedence (ADR 0003)
$io = $newDescription([]);
$report = new metaIsadSyncReport('test', 'test', $defaults);
(new metaIsadSyncEngine($defaults, 'test'))->applyEntry($io, [
    'dc' => ['title' => ['Título DC'], 'description' => ['Descrição DC']],
    'isad' => ['title' => ['Título ISAD'], 'scopeAndContent' => ['Âmbito ISAD'], 'identifier' => ['BR-001']],
    'unknownIsad' => [],
], $report);
$check('Título DC' === $io->__get('title', ['sourceCulture' => true]), 'DC title prevails over isad.title');
$check('Descrição DC' === $io->__get('scopeAndContent', ['sourceCulture' => true]), 'DC description prevails over isad.scopeAndContent');
$check('BR-001' === $io->identifier, 'non-i18n field (identifier) written');

// Institution identifier goes to institutionResponsibleIdentifier (csvImportTask columnMap)
$io = $newDescription([]);
(new metaIsadSyncEngine($defaults, 'test'))->applyEntry($io, ['dc' => [], 'isad' => ['institutionIdentifier' => ['UNESP']], 'unknownIsad' => []], new metaIsadSyncReport('test', 'test', $defaults));
$check('UNESP' === $io->__get('institutionResponsibleIdentifier', ['sourceCulture' => true]), 'institutionIdentifier mapped');

// Notes and deferred columns
$io = $newDescription([]);
$report = new metaIsadSyncReport('test', 'test', $defaults);
(new metaIsadSyncEngine($defaults, 'test'))->applyEntry($io, [
    'dc' => [],
    'isad' => ['generalNote' => ['Nota A', 'Nota B']],
    'unknownIsad' => [],
], $report);
$check(metaIsadSyncReport::FILLED === $outcomes($report)['generalNote'], 'notes filled');
$check(['Nota A', 'Nota B'] === $report->fields[0]['new'], 'one note per value');

// Every synced column of the specification is handled
$unsupported = array_diff(metaIsadSyncFields::$SYNCED, metaIsadSyncFieldMap::supportedColumns());
$check(0 === count($unsupported), 'all 44 synced columns handled'.(count($unsupported) ? ': missing '.implode(', ', $unsupported) : ''));

// Full run, dry: fixture METS for an AIP without descriptions
$report = (new metaIsadSyncEngine($defaults, 'test', true))->syncAip(
    'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    file_get_contents(__DIR__.'/fixtures/METS.reingested.xml')
);
$rows = array_map(function ($row) { return $row['row']; }, $report->skippedRows);
sort($rows);
$check(0 === count($report->errors), 'dry run without errors: '.implode('; ', $report->errors));
$check(
    ['11111111-1111-4111-8111-111111111111', '22222222-2222-4222-8222-222222222222', 'objects'] === $rows,
    'rows without AtoM descriptions reported as skipped'
);
$check(false !== strpos($report->toText(), 'dry run'), 'text report mentions the dry run');

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
