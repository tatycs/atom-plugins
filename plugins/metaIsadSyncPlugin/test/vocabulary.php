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
 * Test of controlled vocabularies: metaIsadSyncTermResolver and the engine's
 * vocabulary columns. Uses existing level-of-description and description
 * status terms, descriptions that are never saved, and plugin rows written in
 * a transaction that is rolled back. No term is created. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/vocabulary.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$termOf = function ($taxonomyId, $skip = 0) {
    return QubitPdo::fetchOne(
        'SELECT t.id, ti.name FROM term t JOIN term_i18n ti ON ti.id = t.id AND ti.culture = t.source_culture
        WHERE t.taxonomy_id = ? ORDER BY t.id LIMIT 1 OFFSET '.(int) $skip,
        [$taxonomyId]
    );
};

$rules = [
    metaIsadSyncConflictRules::ON_DIFFERENT => 'keep',
    metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM => 'fill',
    metaIsadSyncConflictRules::ON_EMPTIED_IN_METS => 'keep',
];

$outcomes = function (metaIsadSyncReport $report) {
    $result = [];
    foreach ($report->fields as $entry) {
        $result[$entry['field']] = $entry;
    }

    return $result;
};

$level1 = $termOf(QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID, 0);
$level2 = $termOf(QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID, 1);
$status = $termOf(QubitTaxonomy::DESCRIPTION_STATUS_ID, 0);

if (!$level1 || !$level2 || !$status) {
    echo "SKIP: this AtoM has no level of description or description status terms\n";

    return;
}

$connection = Propel::getConnection();
$connection->beginTransaction();

try {
    // Resolution by name
    $r = metaIsadSyncTermResolver::resolve('levelOfDescription', $level1->name);
    $check(metaIsadSyncTermResolver::FOUND === $r['status'] && (int) $level1->id === $r['id'], 'exact name found: '.$level1->name);

    $r = metaIsadSyncTermResolver::resolve('levelOfDescription', mb_strtoupper($level1->name));
    $check((int) $level1->id === $r['id'], 'case ignored');

    $r = metaIsadSyncTermResolver::resolve('levelOfDescription', 'Nível que não existe');
    $check(metaIsadSyncTermResolver::PENDING === $r['status'], 'unknown value is pending');

    $r = metaIsadSyncTermResolver::resolve('descriptionStatus', $level1->name);
    $check(metaIsadSyncTermResolver::FOUND !== $r['status'] || (int) $level1->id !== $r['id'], 'lookup stays inside the taxonomy');

    // Accents are not ignored when resolving (they are for suggestions)
    $accented = QubitPdo::fetchOne(
        "SELECT t.id, t.taxonomy_id, ti.name FROM term t JOIN term_i18n ti ON ti.id = t.id
        WHERE t.taxonomy_id IN (?, ?) AND ti.name REGEXP '[áàâãéêíóôõúç]' LIMIT 1",
        [QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID, QubitTaxonomy::DESCRIPTION_STATUS_ID]
    );
    if ($accented) {
        $vocabulary = QubitTaxonomy::LEVEL_OF_DESCRIPTION_ID == $accented->taxonomy_id ? 'levelOfDescription' : 'descriptionStatus';
        $plain = strtr($accented->name, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
        $check(null === metaIsadSyncTermResolver::findByName($vocabulary, $plain), 'accents respected: "'.$plain.'" does not find "'.$accented->name.'"');
        $suggested = array_map('intval', array_column(metaIsadSyncTermResolver::suggest($vocabulary, $plain), 'id'));
        $check(in_array((int) $accented->id, $suggested, true), 'suggestions ignore accents');
    } else {
        echo "SKIP accent checks (no accented level or status term)\n";
    }

    // Mapping and ignore take precedence over lookup
    metaIsadSyncTermStore::addMapping('levelOfDescription', 'Seriezinha', $level2->id);
    $r = metaIsadSyncTermResolver::resolve('levelOfDescription', 'Seriezinha');
    $check(metaIsadSyncTermResolver::MAPPED === $r['status'] && (int) $level2->id === $r['id'], 'term mapping used');

    metaIsadSyncTermStore::ignore('levelOfDescription', 'Nível ignorado');
    $r = metaIsadSyncTermResolver::resolve('levelOfDescription', 'Nível ignorado');
    $check(metaIsadSyncTermResolver::IGNORED === $r['status'], 'ignored term skipped');

    // Engine: level of description always replaces (ADR 0004), even with "keep"
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    $io->levelOfDescriptionId = $level1->id;
    $report = new metaIsadSyncReport('test', 'test', $rules);
    $changed = (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, [
        'dc' => [],
        'isad' => ['levelOfDescription' => [$level2->name], 'descriptionStatus' => [$status->name]],
        'unknownIsad' => [],
    ], $report);
    $result = $outcomes($report);
    $check($changed && (int) $level2->id === (int) $io->levelOfDescriptionId, 'level of description replaced despite "keep"');
    $check(metaIsadSyncReport::UPDATED === $result['levelOfDescription']['outcome'], 'level reported as updated');
    $check(metaIsadSyncReport::FILLED === $result['descriptionStatus']['outcome'] && (int) $status->id === (int) $io->descriptionStatusId, 'description status filled');
    // Names are shown in the current culture, falling back to the source culture
    $displayName = function ($id) { return QubitTerm::getById($id)->getName(['cultureFallback' => true]); };
    $check(
        [$displayName($level1->id)] === $result['levelOfDescription']['old'] && [$displayName($level2->id)] === $result['levelOfDescription']['new'],
        'report shows term names'
    );

    // Other single-term fields follow the conflict rules
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    $io->descriptionStatusId = $status->id;
    $other = $termOf(QubitTaxonomy::DESCRIPTION_STATUS_ID, 1);
    if ($other) {
        $report = new metaIsadSyncReport('test', 'test', $rules);
        (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, ['dc' => [], 'isad' => ['descriptionStatus' => [$other->name]], 'unknownIsad' => []], $report);
        $check((int) $status->id === (int) $io->descriptionStatusId && metaIsadSyncReport::KEPT_DIFFERENT === $outcomes($report)['descriptionStatus']['outcome'], 'description status kept under "keep"');
    }

    // Unknown values: pending, reported, field untouched
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    $io->levelOfDescriptionId = $level1->id;
    $report = new metaIsadSyncReport('test', 'test', $rules);
    $changed = (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, ['dc' => [], 'isad' => ['levelOfDescription' => ['Nível que não existe']], 'unknownIsad' => []], $report);
    $check(!$changed && (int) $level1->id === (int) $io->levelOfDescriptionId, 'unknown level leaves the field as is');
    $check(1 === count($report->pendingTerms) && 'Nível que não existe' === $report->pendingTerms[0]['value'], 'unknown level reported as pending');

    // Ignored and mapped values inside a list
    $report = new metaIsadSyncReport('test', 'test', $rules);
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, ['dc' => [], 'isad' => ['levelOfDescription' => ['Nível ignorado']], 'unknownIsad' => []], $report);
    $check(0 === count($report->pendingTerms) && 0 === count($report->fields), 'ignored value: no pending term, no change');

    $report = new metaIsadSyncReport('test', 'test', $rules);
    (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, ['dc' => [], 'isad' => ['levelOfDescription' => ['Seriezinha']], 'unknownIsad' => []], $report);
    $check((int) $level2->id === (int) $io->levelOfDescriptionId, 'mapped value applied');

    // Access points on a new description: filled through relations created on save
    $report = new metaIsadSyncReport('test', 'test', $rules);
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    (new metaIsadSyncEngine($rules, 'test', true))->applyEntry($io, [
        'dc' => ['subject' => ['Assunto DC inexistente']],
        'isad' => ['subjectAccessPoints' => ['Assunto ISAD inexistente']],
        'unknownIsad' => [],
    ], $report);
    $check(1 === count($report->pendingTerms) && 'Assunto DC inexistente' === $report->pendingTerms[0]['value'], 'DC subjects prevail over isad.subjectAccessPoints');
    $check(0 === count($report->deferredColumns), 'access points are handled (not deferred)');
} catch (Exception $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage().PHP_EOL;
    ++$failures;
}

$connection->rollBack();

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
