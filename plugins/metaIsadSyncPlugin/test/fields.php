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
 * Test of languages and scripts, alternative identifiers, events and the
 * revision-history line. Uses descriptions that are never saved; plugin rows
 * are written in a transaction that is rolled back. From the AtoM root:
 *
 *   php symfony tools:run plugins/metaIsadSyncPlugin/test/fields.php
 */

$failures = 0;
$check = function ($condition, $label) use (&$failures) {
    echo ($condition ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    $failures += $condition ? 0 : 1;
};

$defaults = [
    metaIsadSyncConflictRules::ON_DIFFERENT => 'keep',
    metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM => 'fill',
    metaIsadSyncConflictRules::ON_EMPTIED_IN_METS => 'keep',
];

$run = function (array $isad, array $dc = [], $io = null, array $rules = null) use ($defaults) {
    if (null === $io) {
        $io = new QubitInformationObject();
        $io->sourceCulture = 'pt_BR';
    }

    $rules = null === $rules ? $defaults : $rules;
    $report = new metaIsadSyncReport('test', 'tatiana', $rules);
    $changed = (new metaIsadSyncEngine($rules, 'tatiana', true))->applyEntry($io, ['dc' => $dc, 'isad' => $isad, 'unknownIsad' => []], $report);

    $fields = [];
    foreach ($report->fields as $entry) {
        $fields[$entry['field']] = $entry;
    }

    return [$changed, $report, $fields, $io];
};

$connection = Propel::getConnection();
$connection->beginTransaction();

try {
    // Aligned columns keep empty positions
    $check(['Ana', '', 'Bia'] === metaIsadSyncMetsReader::splitAligned('Ana||Bia'), 'aligned split keeps empty positions');
    $check(['', 'x'] === metaIsadSyncMetsReader::splitAligned('NULL|x'), '"NULL" counts as empty');
    $check([] === metaIsadSyncMetsReader::splitAligned('  '), 'blank value gives no position');

    // Languages and scripts
    list($changed, $report, $fields) = $run(['language' => ['pt', 'EN', 'xx-invalid'], 'script' => ['Latn']]);
    $check(['pt', 'en'] === $fields['language']['new'], 'valid language codes kept, case normalised');
    $check(1 === count($report->invalidValues) && 'xx-invalid' === $report->invalidValues[0]['value'], 'invalid language code reported');
    $check(['Latn'] === $fields['script']['new'], 'script code accepted');

    list(, , $fields) = $run(['language' => ['pt']], ['language' => ['en']]);
    $check(['en'] === $fields['language']['new'], 'dc:language prevails');

    list(, , $fields) = $run(['language' => ['pt']], ['language' => ['English']]);
    $check(['pt'] === $fields['language']['new'], 'invalid dc:language falls back to ISAD');

    list($changed, $report) = $run(['language' => ['nonsense']]);
    $check(!$changed && 0 === count($report->fields), 'only invalid codes: nothing changed');

    // Alternative identifiers
    list($changed, $report) = $run(['alternativeIdentifiers' => ['A1', 'B2'], 'alternativeIdentifierLabels' => ['Antigo']]);
    $check(!$changed && 1 === count($report->invalidValues), 'identifier and label counts must match');

    list($changed, , $fields) = $run(['alternativeIdentifiers' => ['A1', 'B2'], 'alternativeIdentifierLabels' => ['Antigo', 'Fundo']]);
    $check($changed && ['Antigo: A1', 'Fundo: B2'] === $fields['alternativeIdentifiers']['new'], 'alternative identifiers filled as label: identifier');

    // Events
    $creation = QubitTerm::getById(QubitTerm::CREATION_ID)->getName(['cultureFallback' => true]);
    $other = QubitPdo::fetchOne(
        'SELECT t.id, ti.name FROM term t JOIN term_i18n ti ON ti.id = t.id AND ti.culture = t.source_culture
        WHERE t.taxonomy_id = ? AND t.id <> ? ORDER BY t.id LIMIT 1',
        [QubitTaxonomy::EVENT_TYPE_ID, QubitTerm::CREATION_ID]
    );

    list($changed, $report, $fields) = $run([
        'eventDates' => ['1965', 'c. 1970'],
        'eventStartDates' => ['1965-01-01', '1970-13-45'],
        'eventEndDates' => ['1965-12-31', ''],
        'eventTypes' => ['', $other->name],
    ]);
    $check($changed && 2 === count($fields['events']['new']), 'two events expected');
    $check(0 === strpos($fields['events']['new'][0], $creation), 'missing type defaults to creation');
    $check(1 === count($report->invalidValues) && '1970-13-45' === $report->invalidValues[0]['value'], 'invalid start date reported');

    list($changed, $report, $fields) = $run(
        ['eventDates' => ['1965', '1980'], 'eventTypes' => ['', $other->name]],
        ['creator' => ['Faculdade'], 'date' => ['1965']]
    );
    $check(1 === count($fields['events']['new']) && 1 === count($report->ignoredValues), 'DC creation prevails; ISAD creation event left out');

    list($changed, $report) = $run(['eventActors' => ['Pessoa que não existe'], 'eventDates' => ['1965']]);
    $check(!$changed && 1 === count($report->pendingTerms) && 'actor' === $report->pendingTerms[0]['vocabulary'], 'unknown actor: pending, event not created');

    list($changed, $report) = $run(['eventTypes' => ['Tipo inexistente'], 'eventDates' => ['1965']]);
    $check(!$changed && 'eventType' === $report->pendingTerms[0]['vocabulary'], 'unknown event type: pending');

    list(, $report) = $run(['eventActorHistories' => ['Biografia sem ator']]);
    $check(1 === count($report->invalidValues), 'history without actor reported');

    $actor = QubitPdo::fetchOne(
        "SELECT a.id, ai.authorized_form_of_name AS name FROM actor a JOIN object o ON o.id = a.id AND o.class_name = 'QubitActor'
        JOIN actor_i18n ai ON ai.id = a.id AND ai.culture = a.source_culture
        WHERE a.id <> ? AND ai.authorized_form_of_name IS NOT NULL LIMIT 1",
        [QubitActor::ROOT_ID]
    );
    if ($actor) {
        list($changed, $report, $fields) = $run([
            'eventActors' => [$actor->name],
            'eventActorHistories' => ['Nova biografia de teste'],
            'eventDates' => ['1965'],
        ]);
        $check(isset($fields['events']) && false !== strpos($fields['events']['new'][0], $actor->name), 'existing actor linked to the event');
        $historyField = 'eventActorHistories ('.QubitActor::getById($actor->id)->getAuthorizedFormOfName(['cultureFallback' => true]).')';
        $check(isset($fields[$historyField]), 'actor history compared under the conflict rules');
    } else {
        echo "SKIP actor checks (no authority record in AtoM)\n";
    }

    // Revision history
    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    $io->__set('revisionHistory', "Revisado em 2025.\nUpdated via Archivematica sync on 2026-01-02 by sergio", ['sourceCulture' => true]);
    list($changed, $report, $fields, $io) = $run(['revisionHistory' => ['Revisado em 2025.']], [], $io);
    $check(!$changed && 0 === count($report->fields), 'plugin lines ignored when comparing revisionHistory');

    $io = new QubitInformationObject();
    $io->sourceCulture = 'pt_BR';
    $io->__set('revisionHistory', "Antigo.\nUpdated via Archivematica sync on 2026-01-02 by sergio", ['sourceCulture' => true]);
    $update = [
        metaIsadSyncConflictRules::ON_DIFFERENT => 'update',
        metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM => 'fill',
        metaIsadSyncConflictRules::ON_EMPTIED_IN_METS => 'keep',
    ];
    list($changed, , , $io) = $run(['revisionHistory' => ['Novo.'], 'title' => ['Título']], [], $io, $update);
    $lines = explode("\n", $io->__get('revisionHistory', ['sourceCulture' => true]));
    $check($changed && 'Novo.' === $lines[0], 'synced revisionHistory value first');
    $check('Updated via Archivematica sync on 2026-01-02 by sergio' === $lines[1], 'earlier plugin lines kept');
    $check(1 === preg_match('/^Updated via Archivematica sync on \d{4}-\d{2}-\d{2} by tatiana$/', end($lines)), 'new plugin line appended last');

    list($changed, , , $io) = $run(['title' => ['Título']], [], $io, $update);
    $check(!$changed && 3 === count(explode("\n", $io->__get('revisionHistory', ['sourceCulture' => true]))), 'no line added when nothing changed');
} catch (Exception $e) {
    echo 'ERROR '.get_class($e).': '.$e->getMessage().' @'.$e->getFile().':'.$e->getLine().PHP_EOL;
    ++$failures;
}

$connection->rollBack();

echo 0 === $failures ? 'All checks passed.'.PHP_EOL : $failures.' check(s) failed.'.PHP_EOL;
