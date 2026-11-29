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
 * Applies the ISAD metadata of an AIP METS to the descriptions created from
 * that AIP (specification, sections "Where metadata is applied", "Precedence"
 * and "Conflict rules").
 *
 * Handled so far: free-text columns and notes (metaIsadSyncFieldMap). Other
 * synced columns present in the METS are listed in the report as not synced
 * yet.
 *
 * Only columns present in the row's CUSTOM dmdSec are considered, so a column
 * that never was in metadata.csv never clears an AtoM field. When a Dublin
 * Core element of the same row reaches the same AtoM field, its value is the
 * expected value (ADR 0003). Values are read and written in the description's
 * source culture.
 */
class metaIsadSyncEngine
{
    public const REVISION_LINE_FORMAT = 'Updated via Archivematica sync on %s by %s';
    public const REVISION_LINE_PATTERN = '/^Updated via Archivematica sync on \d{4}-\d{2}-\d{2} by .+$/';

    private $rules;
    private $userName;
    private $dryRun;

    /** @var array<string, QubitNote[]> description object hash => notes to delete on save */
    private $notesToDelete = [];

    /** @var array<string, QubitNote[]> description object hash => notes to create on save */
    private $notesToCreate = [];

    /** @var array<string, object[]> description object hash => access point relations to delete on save */
    private $relationsToDelete = [];

    /** @var array<string, array[]> description object hash => [column, target id] to create on save */
    private $relationsToCreate = [];

    /** @var array<string, array<string, string[]>> description object hash => language/script property => codes */
    private $propertiesToSet = [];

    /** @var array<string, array> description object hash => [delete => QubitProperty[], create => [label, id][]] */
    private $alternativeIdentifiers = [];

    /** @var array<string, array> description object hash => [delete => QubitEvent[], create => array[]] */
    private $events = [];

    /** @var array<string, array<int, string>> description object hash => actor id => history */
    private $actorHistories = [];

    /**
     * @param array<string, string> $rules    metaIsadSyncConflictRules values
     * @param string                $userName AtoM user recorded as the author
     * @param bool                  $dryRun   compute the report without saving
     */
    public function __construct(array $rules, $userName, $dryRun = false)
    {
        $this->rules = $rules;
        $this->userName = (string) $userName;
        $this->dryRun = (bool) $dryRun;
    }

    /**
     * Syncs the descriptions of an AIP: all of them, or only those in $scope
     * (the description where the Sync was started and its descendants).
     *
     * @param string     $aipUuid
     * @param null|string $metsXml METS content; fetched from the Storage Service when null
     * @param null|int[] $scope   description ids to sync; null for the whole AIP
     *
     * @return metaIsadSyncReport
     */
    public function syncAip($aipUuid, $metsXml = null, array $scope = null)
    {
        $inScope = null === $scope ? null : array_flip(array_map('intval', $scope));

        $aipUuid = strtolower($aipUuid);
        $report = new metaIsadSyncReport($aipUuid, $this->userName, $this->rules, $this->dryRun);

        try {
            if (null === $metsXml) {
                $metsXml = (new metaIsadSyncStorageService())->fetchAipMets($aipUuid);
            }

            $reader = new metaIsadSyncMetsReader($metsXml);
        } catch (Exception $e) {
            $report->errors[] = $e->getMessage();

            return $report;
        }

        $descriptions = metaIsadSyncAip::getDescriptions($aipUuid);

        $rows = [];

        if (null !== $sipLevel = $reader->getSipLevel()) {
            $rows['objects'] = [$sipLevel, $descriptions['sipLevel']];
        }

        foreach ($reader->getFiles() as $fileUuid => $entry) {
            $rows[$fileUuid] = [$entry, isset($descriptions['files'][$fileUuid]) ? $descriptions['files'][$fileUuid] : null];
        }

        // Subfolder rows: reported when the whole AIP or its intermediate
        // description is synced, so the archivist knows they were not applied
        if (null === $inScope || (null !== $descriptions['sipLevel'] && isset($inScope[$descriptions['sipLevel']]))) {
            foreach ($reader->getDirectoryRows() as $path) {
                $report->skippedRows[] = [
                    'row' => $path,
                    'reason' => 'subfolder: AtoM never applies folder metadata (no folder descriptions without an arrangement; title and level only with one)',
                ];
            }
        }

        foreach ($rows as $row => list($entry, $descriptionId)) {
            if (0 === count($entry['isad']) && 0 === count($entry['unknownIsad'])) {
                continue; // Dublin Core only: AtoM's DIP import already applied it
            }

            // Outside the part of the tree where the Sync was started
            if (null !== $inScope && (null === $descriptionId || !isset($inScope[(int) $descriptionId]))) {
                continue;
            }

            if (null === $descriptionId || null === $io = QubitInformationObject::getById($descriptionId)) {
                $report->skippedRows[] = [
                    'row' => $row,
                    'reason' => 'objects' === $row
                        ? 'no intermediate description (the DIP was imported with an arrangement or without the SIP-level row)'
                        : 'no AtoM description for this file',
                ];

                continue;
            }

            try {
                if ($this->applyEntry($io, $entry, $report) && !$this->dryRun) {
                    $this->save($io);
                }
            } catch (Exception $e) {
                $report->errors[] = sprintf('[%s] %s', self::label($io), $e->getMessage());
            }
        }

        return $report;
    }

    /**
     * Applies one METS row to a description, without saving it.
     *
     * @param array $entry metaIsadSyncMetsReader entry (dc, isad, unknownIsad)
     *
     * @return bool true when at least one field changed
     */
    public function applyEntry(QubitInformationObject $io, array $entry, metaIsadSyncReport $report)
    {
        $label = self::label($io);
        $changed = false;
        $deferred = [];

        // Occurrences are recorded again below; values fixed in Archivematica
        // or resolved since the last Sync stop being pending
        if (null !== $io->id && !$this->dryRun) {
            metaIsadSyncTermStore::clearOccurrences($io->id);
        }

        // Column groups read together
        $grouped = array_merge(metaIsadSyncFieldMap::$EVENT_COLUMNS, metaIsadSyncFieldMap::$ALTERNATIVE_IDENTIFIER_COLUMNS);

        if (0 < count(array_intersect_key($entry['isad'], array_flip(metaIsadSyncFieldMap::$EVENT_COLUMNS)))) {
            $changed = $this->applyEvents($io, $entry['isad'], $entry['dc'], $report, $label) || $changed;
        }

        if (0 < count(array_intersect_key($entry['isad'], array_flip(metaIsadSyncFieldMap::$ALTERNATIVE_IDENTIFIER_COLUMNS)))) {
            $changed = $this->applyAlternativeIdentifiers($io, $entry['isad'], $report, $label) || $changed;
        }

        foreach ($entry['isad'] as $column => $values) {
            if (in_array($column, $grouped, true)) {
                continue;
            }

            if (metaIsadSyncFieldMap::isText($column)) {
                $changed = $this->applyText($io, $column, $values, $entry['dc'], $report, $label) || $changed;
            } elseif (metaIsadSyncFieldMap::isNote($column)) {
                $changed = $this->applyNotes($io, $column, $values, $report, $label) || $changed;
            } elseif (metaIsadSyncFieldMap::isVocabulary($column)) {
                $changed = $this->applyVocabulary($io, $column, $values, $entry['dc'], $report, $label) || $changed;
            } elseif (metaIsadSyncFieldMap::isCode($column)) {
                $changed = $this->applyCodes($io, $column, $values, $entry['dc'], $report, $label) || $changed;
            } else {
                $deferred[] = $column;
            }
        }

        if (0 < count($deferred)) {
            $report->deferredColumns[] = ['description' => $label, 'columns' => $deferred];
        }

        if (0 < count($entry['unknownIsad'])) {
            $report->unknownElements[] = ['description' => $label, 'elements' => $entry['unknownIsad']];
        }

        // ADR 0010: columns removed in a metadata reingest
        if (!empty($entry['removedIsad'])) {
            $report->removedColumns[] = ['description' => $label, 'columns' => $entry['removedIsad']];
        }

        // Specification, "Recording and reporting": one line per Sync that
        // changed the description, after the synced revisionHistory value
        if ($changed) {
            $this->appendRevisionLine($io);
        }

        return $changed;
    }

    /**
     * Line appended to the revision history, e.g.
     * "Updated via Archivematica sync on 2026-11-29 by tatiana".
     */
    public function revisionLine()
    {
        return sprintf(self::REVISION_LINE_FORMAT, date('Y-m-d'), $this->userName);
    }

    /**
     * Splits a revision history into the plugin's own lines and the rest, so
     * the synced value is compared without them (otherwise every Sync would
     * see a difference and add another line).
     *
     * @return array{0: string, 1: string[]} text without plugin lines, plugin lines
     */
    public static function splitRevisionHistory($text)
    {
        $kept = [];
        $pluginLines = [];

        foreach (explode("\n", self::normalize($text)) as $line) {
            if (1 === preg_match(self::REVISION_LINE_PATTERN, trim($line))) {
                $pluginLines[] = trim($line);
            } else {
                $kept[] = $line;
            }
        }

        return [self::normalize(implode("\n", $kept)), $pluginLines];
    }

    /**
     * Outcome of a comparison under the Conflict rules.
     *
     * @param bool $atomEmpty
     * @param bool $expectedEmpty
     * @param bool $equal
     *
     * @return null|string metaIsadSyncReport outcome, null when values are equal
     */
    public function decide($atomEmpty, $expectedEmpty, $equal)
    {
        if ($equal || ($atomEmpty && $expectedEmpty)) {
            return null;
        }

        if ($atomEmpty) {
            return 'fill' === $this->rules[metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM]
                ? metaIsadSyncReport::FILLED
                : metaIsadSyncReport::NOT_FILLED;
        }

        if ($expectedEmpty) {
            return 'clear' === $this->rules[metaIsadSyncConflictRules::ON_EMPTIED_IN_METS]
                ? metaIsadSyncReport::CLEARED
                : metaIsadSyncReport::KEPT_EMPTIED;
        }

        return 'update' === $this->rules[metaIsadSyncConflictRules::ON_DIFFERENT]
            ? metaIsadSyncReport::UPDATED
            : metaIsadSyncReport::KEPT_DIFFERENT;
    }

    /**
     * Normalised form used to compare values: trimmed, "\n" line endings.
     *
     * @param mixed $value
     *
     * @return string
     */
    public static function normalize($value)
    {
        return trim(str_replace(["\r\n", "\r"], "\n", (string) $value));
    }

    private function applyText(QubitInformationObject $io, $column, array $values, array $dc, metaIsadSyncReport $report, $label)
    {
        $property = metaIsadSyncFieldMap::$TEXT[$column];

        // ADR 0003: a Dublin Core value for the same field prevails
        $dcValue = metaIsadSyncFieldMap::dcValueFor($column, $dc);
        $expected = self::normalize(null !== $dcValue ? $dcValue : implode("\n", $values));
        $current = self::normalize($io->__get($property, ['sourceCulture' => true]));
        $pluginLines = [];

        // The plugin's own revision lines are not part of the synced value
        if ('revisionHistory' === $column) {
            list($current, $pluginLines) = self::splitRevisionHistory($current);
        }

        $outcome = $this->decide('' === $current, '' === $expected, $current === $expected);

        if (null === $outcome) {
            return false;
        }

        $report->addField($label, $column, $outcome, $current, $expected);

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        // Synced value first, then the plugin lines already there
        $value = self::normalize(implode("\n", array_merge('' === $expected ? [] : [$expected], $pluginLines)));
        $io->__set($property, '' === $value ? null : $value, ['sourceCulture' => true]);

        return true;
    }

    private function appendRevisionLine(QubitInformationObject $io)
    {
        $current = self::normalize($io->__get('revisionHistory', ['sourceCulture' => true]));
        $line = $this->revisionLine();

        $io->__set('revisionHistory', '' === $current ? $line : $current."\n".$line, ['sourceCulture' => true]);
    }

    /**
     * Language and script columns (ISO 639 / ISO 15924 codes). Invalid codes
     * are reported and left out (specification, "Value formats").
     */
    private function applyCodes(QubitInformationObject $io, $column, array $values, array $dc, metaIsadSyncReport $report, $label)
    {
        $kind = metaIsadSyncFieldMap::$CODES[$column];
        $culture = sfCultureInfo::getInstance();
        $vocabulary = array_keys('script' === $kind ? $culture->getScripts() : $culture->getLanguages());
        $lower = array_map('strtolower', $vocabulary);

        $validate = function (array $candidates, $reportInvalid) use ($vocabulary, $lower, $report, $label, $column) {
            $codes = [];

            foreach ($candidates as $candidate) {
                if (false !== $index = array_search(strtolower(trim($candidate)), $lower, true)) {
                    $codes[$vocabulary[$index]] = $vocabulary[$index];
                } elseif ($reportInvalid) {
                    $report->invalidValues[] = [
                        'description' => $label,
                        'field' => $column,
                        'value' => $candidate,
                        'reason' => 'not a valid code',
                    ];
                }
            }

            return array_values($codes);
        };

        // ADR 0003: a valid dc:language prevails (AtoM keeps the last one)
        $expected = [];
        if (null !== $dcValues = metaIsadSyncFieldMap::dcValuesFor($column, $dc)) {
            $expected = $validate([end($dcValues)], false);
        }

        if (0 === count($expected)) {
            $expected = $validate($values, true);

            if (0 === count($expected) && 0 < count($values)) {
                return false; // only invalid codes: nothing to compare
            }
        }

        $current = $io->__get($column, ['sourceCulture' => true]);
        $current = is_array($current) ? array_values($current) : [];

        $sortedCurrent = $current;
        $sortedExpected = $expected;
        sort($sortedCurrent);
        sort($sortedExpected);

        $outcome = $this->decide(0 === count($current), 0 === count($expected), $sortedCurrent === $sortedExpected);

        if (null === $outcome) {
            return false;
        }

        $report->addField($label, $column, $outcome, $current, $expected);

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        $this->propertiesToSet[spl_object_hash($io)][$column] = $expected;

        return true;
    }

    /**
     * alternativeIdentifiers with alternativeIdentifierLabels, compared as a
     * set of (label, identifier) pairs.
     */
    private function applyAlternativeIdentifiers(QubitInformationObject $io, array $isad, metaIsadSyncReport $report, $label)
    {
        $ids = isset($isad['alternativeIdentifiers']) ? $isad['alternativeIdentifiers'] : [];
        $labels = isset($isad['alternativeIdentifierLabels']) ? $isad['alternativeIdentifierLabels'] : [];

        // AtoM's CSV import refuses rows where the counts differ
        if (count($ids) !== count($labels)) {
            $report->invalidValues[] = [
                'description' => $label,
                'field' => 'alternativeIdentifiers',
                'value' => implode(' | ', $ids),
                'reason' => sprintf('%d identifier(s) but %d label(s)', count($ids), count($labels)),
            ];

            return false;
        }

        $expected = [];
        foreach ($ids as $i => $id) {
            if ('' === $id && '' === $labels[$i]) {
                continue;
            }

            if ('' === $id) {
                $report->invalidValues[] = ['description' => $label, 'field' => 'alternativeIdentifiers', 'value' => $labels[$i], 'reason' => 'label without identifier'];

                continue;
            }

            $expected[] = $labels[$i]."\t".$id;
        }

        $current = [];
        $existing = [];

        if (null !== $io->id) {
            $criteria = new Criteria();
            $criteria->add(QubitProperty::OBJECT_ID, $io->id);
            $criteria->add(QubitProperty::SCOPE, metaIsadSyncFieldMap::ALTERNATIVE_IDENTIFIER_SCOPE);

            foreach (QubitProperty::get($criteria) as $property) {
                $existing[] = $property;
                $current[] = $property->name."\t".self::normalize($property->getValue(['sourceCulture' => true]));
            }
        }

        $sortedCurrent = $current;
        $sortedExpected = $expected;
        sort($sortedCurrent);
        sort($sortedExpected);

        $outcome = $this->decide(0 === count($current), 0 === count($expected), $sortedCurrent === $sortedExpected);

        if (null === $outcome) {
            return false;
        }

        $show = function (array $pairs) {
            return array_map(function ($pair) { return str_replace("\t", ': ', $pair); }, $pairs);
        };

        $report->addField($label, 'alternativeIdentifiers', $outcome, $show($current), $show($expected));

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        $key = spl_object_hash($io);
        $this->alternativeIdentifiers[$key] = [
            'delete' => $existing,
            'create' => array_map(function ($pair) { return explode("\t", $pair, 2); }, $expected),
        ];

        return true;
    }

    /**
     * Event columns (specification, "Precedence" and "Fields with special
     * handling"). Events are compared as a set of (type, actor, date, start,
     * end). When the row has dc:creator or dc:date, the creation event AtoM
     * built from them prevails: ISAD creation events are left out and AtoM's
     * creation events are not touched; events of other types are synced.
     * Types and actors are never created (ADR 0005).
     */
    private function applyEvents(QubitInformationObject $io, array $isad, array $dc, metaIsadSyncReport $report, $label)
    {
        $column = function ($name, $i) use ($isad) {
            return isset($isad[$name][$i]) ? trim($isad[$name][$i]) : '';
        };

        $count = 0;
        foreach (metaIsadSyncFieldMap::$EVENT_COLUMNS as $name) {
            $count = max($count, isset($isad[$name]) ? count($isad[$name]) : 0);
        }

        $dcCreation = !empty($dc['creator']) || !empty($dc['date']);
        $expected = [];
        $histories = [];
        $unresolved = 0;

        for ($i = 0; $i < $count; ++$i) {
            $actorName = $column('eventActors', $i);
            $history = $column('eventActorHistories', $i);
            $type = $column('eventTypes', $i);
            $date = $column('eventDates', $i);
            $start = $column('eventStartDates', $i);
            $end = $column('eventEndDates', $i);

            if ('' === $actorName.$history.$type.$date.$start.$end) {
                continue;
            }

            // Creation is the default type, as in AtoM's CSV import
            $typeId = QubitTerm::CREATION_ID;
            if ('' !== $type) {
                $typeId = $this->resolveForEvent('eventType', $type, $io, 'eventTypes', $report, $label);

                if (null === $typeId) {
                    ++$unresolved;

                    continue;
                }
            }

            if ($dcCreation && QubitTerm::CREATION_ID == $typeId) {
                $report->ignoredValues[] = [
                    'description' => $label,
                    'field' => 'events',
                    'value' => trim($actorName.' '.$date),
                    'reason' => 'the creation event from Dublin Core prevails',
                ];

                continue;
            }

            $actorId = null;
            if ('' !== $actorName) {
                $actorId = $this->resolveForEvent('actor', $actorName, $io, 'eventActors', $report, $label);

                if (null === $actorId && !metaIsadSyncTermStore::isIgnored('actor', $actorName)) {
                    ++$unresolved;

                    continue;
                }
            } elseif ('' !== $history) {
                $report->invalidValues[] = ['description' => $label, 'field' => 'eventActorHistories', 'value' => $history, 'reason' => 'history without actor'];
            }

            $expected[] = [
                'typeId' => (int) $typeId,
                'actorId' => $actorId,
                'date' => $date,
                'startDate' => $this->validDate($start, 'eventStartDates', $report, $label),
                'endDate' => $this->validDate($end, 'eventEndDates', $report, $label),
            ];

            if (null !== $actorId && '' !== $history) {
                $histories[$actorId] = $history;
            }
        }

        $changed = false;

        // Actor histories follow the conflict rules on their own
        if (isset($isad['eventActorHistories'])) {
            foreach ($histories as $actorId => $history) {
                $changed = $this->applyActorHistory($io, $actorId, $history, $report, $label) || $changed;
            }
        }

        if (0 === count($expected) && 0 < $unresolved) {
            return $changed;
        }

        // Current events managed by the Sync
        $existing = [];
        $current = [];

        if (null !== $io->id) {
            $criteria = new Criteria();
            $criteria->add(QubitEvent::OBJECT_ID, $io->id);

            foreach (QubitEvent::get($criteria) as $event) {
                if ($dcCreation && QubitTerm::CREATION_ID == $event->typeId) {
                    continue;
                }

                $existing[] = $event;
                $current[] = [
                    'typeId' => (int) $event->typeId,
                    'actorId' => null === $event->actorId ? null : (int) $event->actorId,
                    'date' => self::normalize($event->__get('date', ['sourceCulture' => true])),
                    'startDate' => self::dateOnly($event->startDate),
                    'endDate' => self::dateOnly($event->endDate),
                ];
            }
        }

        $keys = function (array $events) {
            $result = array_map(function ($event) {
                return implode('|', [$event['typeId'], (string) $event['actorId'], $event['date'], (string) $event['startDate'], (string) $event['endDate']]);
            }, $events);
            sort($result);

            return $result;
        };

        $outcome = $this->decide(0 === count($current), 0 === count($expected), $keys($current) === $keys($expected));

        if (null === $outcome) {
            return $changed;
        }

        $report->addField($label, 'events', $outcome, self::describeEvents($current), self::describeEvents($expected));

        if (!metaIsadSyncReport::isChange($outcome)) {
            return $changed;
        }

        $this->events[spl_object_hash($io)] = ['delete' => $existing, 'create' => $expected];

        return true;
    }

    /**
     * eventActorHistories: updates the history of an existing authority
     * record under the conflict rules. The record is shared, so the change
     * shows in every description linked to it.
     */
    private function applyActorHistory(QubitInformationObject $io, $actorId, $history, metaIsadSyncReport $report, $label)
    {
        if (null === $actor = QubitActor::getById($actorId)) {
            return false;
        }

        $current = self::normalize($actor->__get('history', ['sourceCulture' => true]));
        $expected = self::normalize($history);

        $outcome = $this->decide('' === $current, '' === $expected, $current === $expected);

        if (null === $outcome) {
            return false;
        }

        $name = (string) $actor->getAuthorizedFormOfName(['cultureFallback' => true]);
        $report->addField($label, 'eventActorHistories ('.$name.')', $outcome, $current, $expected);

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        $this->actorHistories[spl_object_hash($io)][$actorId] = $expected;

        return true;
    }

    /**
     * Resolves an event type or actor; records and reports it when pending.
     *
     * @return null|int
     */
    private function resolveForEvent($vocabulary, $value, QubitInformationObject $io, $field, metaIsadSyncReport $report, $label)
    {
        $resolution = metaIsadSyncTermResolver::resolve($vocabulary, $value);

        if (metaIsadSyncTermResolver::PENDING === $resolution['status']) {
            $report->pendingTerms[] = ['description' => $label, 'field' => $field, 'vocabulary' => $vocabulary, 'value' => $value];

            if (null !== $io->id && !$this->dryRun) {
                metaIsadSyncTermStore::recordPending($vocabulary, $value, $io->id, $field);
            }
        }

        return $resolution['id'];
    }

    /**
     * YYYY-MM-DD date, or null (reported) when invalid or empty.
     *
     * @return null|string
     */
    private function validDate($value, $field, metaIsadSyncReport $report, $label)
    {
        if ('' === $value) {
            return null;
        }

        if (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        $report->invalidValues[] = ['description' => $label, 'field' => $field, 'value' => $value, 'reason' => 'not a YYYY-MM-DD date'];

        return null;
    }

    private static function dateOnly($value)
    {
        if (null === $value || '' === (string) $value) {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    private static function describeEvents(array $events)
    {
        return array_map(function ($event) {
            $type = QubitTerm::getById($event['typeId']);
            $actor = null === $event['actorId'] ? null : QubitActor::getById($event['actorId']);
            $dates = trim($event['startDate'].' / '.$event['endDate'], ' /');

            $parts = array_filter([
                null === $actor ? '' : (string) $actor->getAuthorizedFormOfName(['cultureFallback' => true]),
                (string) $event['date'],
                '' === $dates ? '' : '('.$dates.')',
            ], 'strlen');

            return sprintf(
                '%s: %s',
                null === $type ? '#'.$event['typeId'] : $type->getName(['cultureFallback' => true]),
                implode(' ', $parts)
            );
        }, $events);
    }

    private function applyNotes(QubitInformationObject $io, $column, array $values, metaIsadSyncReport $report, $label)
    {
        $typeId = metaIsadSyncFieldMap::notes()[$column];

        $existing = [];
        if (null !== $io->id) {
            foreach ($io->getNotesByType(['noteTypeId' => $typeId]) as $note) {
                $existing[] = $note;
            }
        }

        $current = [];
        foreach ($existing as $note) {
            if ('' !== $content = self::normalize($note->__get('content', ['sourceCulture' => true]))) {
                $current[] = $content;
            }
        }

        $expected = array_values(array_filter(array_map([__CLASS__, 'normalize'], $values), 'strlen'));

        $outcome = $this->decide(0 === count($current), 0 === count($expected), $current === $expected);

        if (null === $outcome) {
            return false;
        }

        $report->addField($label, $column, $outcome, $current, $expected);

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        // Replace the notes of this type; old ones are deleted when saving
        foreach ($existing as $note) {
            $this->notesToDelete[spl_object_hash($io)][] = $note;
        }

        // Created after the description is saved, as AtoM's CSV import does
        // (QubitFlatfileImport, v2.10.2)
        foreach ($expected as $content) {
            $note = new QubitNote();
            $note->typeId = $typeId;
            $note->sourceCulture = $io->sourceCulture;
            $note->__set('content', $content, ['sourceCulture' => true]);

            $this->notesToCreate[spl_object_hash($io)][] = $note;
        }

        return true;
    }

    /**
     * Controlled-vocabulary columns (ADR 0005): values are resolved to
     * existing terms or authority records; unknown values become Pending
     * terms and are left out. Level of description follows ADR 0004.
     */
    private function applyVocabulary(QubitInformationObject $io, $column, array $values, array $dc, metaIsadSyncReport $report, $label)
    {
        $vocabulary = metaIsadSyncVocabulary::forField($column);
        $single = isset(metaIsadSyncFieldMap::$TERM_FIELDS[$column]);

        // ADR 0003: Dublin Core subjects and coverage prevail
        if (null !== $dcValues = metaIsadSyncFieldMap::dcValuesFor($column, $dc)) {
            $values = $dcValues;
        }

        // A single-term field keeps the last value, as AtoM's imports do
        if ($single && 1 < count($values)) {
            $values = [end($values)];
        }

        $expected = [];
        $unresolved = 0;

        foreach ($values as $value) {
            $resolution = metaIsadSyncTermResolver::resolve($vocabulary, $value);

            if (null !== $resolution['id']) {
                $expected[$resolution['id']] = $resolution['id'];

                continue;
            }

            ++$unresolved;

            if (metaIsadSyncTermResolver::PENDING === $resolution['status']) {
                $report->pendingTerms[] = [
                    'description' => $label,
                    'field' => $column,
                    'vocabulary' => $vocabulary,
                    'value' => $value,
                ];

                if (null !== $io->id && !$this->dryRun) {
                    metaIsadSyncTermStore::recordPending($vocabulary, $value, $io->id, $column);
                }
            }
        }

        $expected = array_values($expected);

        // Values given but none resolved: nothing to compare until they are
        // added, mapped or ignored
        if (0 === count($expected) && 0 < $unresolved) {
            return false;
        }

        list($current, $relations) = $this->currentVocabulary($io, $column, $vocabulary);

        $sortedCurrent = $current;
        $sortedExpected = $expected;
        sort($sortedCurrent);
        sort($sortedExpected);

        if ('levelOfDescription' === $column && 0 < count($expected)) {
            // ADR 0004: a non-empty level always replaces the AtoM value
            $outcome = $sortedCurrent === $sortedExpected
                ? null
                : (0 === count($current) ? metaIsadSyncReport::FILLED : metaIsadSyncReport::UPDATED);
        } else {
            $outcome = $this->decide(0 === count($current), 0 === count($expected), $sortedCurrent === $sortedExpected);
        }

        if (null === $outcome) {
            return false;
        }

        $report->addField(
            $label,
            $column,
            $outcome,
            metaIsadSyncTermResolver::names($vocabulary, $current),
            metaIsadSyncTermResolver::names($vocabulary, $expected)
        );

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        if ($single) {
            $io->__set(metaIsadSyncFieldMap::$TERM_FIELDS[$column], 0 < count($expected) ? $expected[0] : null);

            return true;
        }

        // Replace the access points of this kind with the expected ones
        $key = spl_object_hash($io);

        foreach ($relations as $id => $relation) {
            if (!in_array($id, $expected)) {
                $this->relationsToDelete[$key][] = $relation;
            }
        }

        foreach ($expected as $id) {
            if (!in_array($id, $current)) {
                $this->relationsToCreate[$key][] = [$column, $id];
            }
        }

        return true;
    }

    /**
     * Current ids of a vocabulary column and, for access points, the
     * relation objects by target id.
     *
     * @return array{0: int[], 1: array<int, object>}
     */
    private function currentVocabulary(QubitInformationObject $io, $column, $vocabulary)
    {
        if (isset(metaIsadSyncFieldMap::$TERM_FIELDS[$column])) {
            $id = $io->__get(metaIsadSyncFieldMap::$TERM_FIELDS[$column]);

            return [null === $id ? [] : [(int) $id], []];
        }

        if (null === $io->id) {
            return [[], []];
        }

        $relations = [];

        if (metaIsadSyncFieldMap::NAME_ACCESS_POINTS === $column) {
            foreach ($io->getNameAccessPoints() as $relation) {
                $relations[(int) $relation->objectId] = $relation;
            }
        } else {
            $criteria = new Criteria();
            $criteria->add(QubitObjectTermRelation::OBJECT_ID, $io->id);
            $criteria->addJoin(QubitObjectTermRelation::TERM_ID, QubitTerm::ID);
            $criteria->add(QubitTerm::TAXONOMY_ID, metaIsadSyncVocabulary::taxonomyId($vocabulary));

            foreach (QubitObjectTermRelation::get($criteria) as $relation) {
                $relations[(int) $relation->termId] = $relation;
            }
        }

        return [array_keys($relations), $relations];
    }

    private function save(QubitInformationObject $io)
    {
        $key = spl_object_hash($io);

        foreach (isset($this->notesToDelete[$key]) ? $this->notesToDelete[$key] : [] as $note) {
            $note->delete();
        }

        foreach (isset($this->relationsToDelete[$key]) ? $this->relationsToDelete[$key] : [] as $relation) {
            $relation->delete();
        }

        $io->save();

        foreach (isset($this->notesToCreate[$key]) ? $this->notesToCreate[$key] : [] as $note) {
            $note->objectId = $io->id;
            $note->save();
        }

        foreach (isset($this->relationsToCreate[$key]) ? $this->relationsToCreate[$key] : [] as list($column, $id)) {
            if (metaIsadSyncFieldMap::NAME_ACCESS_POINTS === $column) {
                $relation = new QubitRelation();
                $relation->subjectId = $io->id;
                $relation->objectId = $id;
                $relation->typeId = QubitTerm::NAME_ACCESS_POINT_ID;
            } else {
                $relation = new QubitObjectTermRelation();
                $relation->objectId = $io->id;
                $relation->termId = $id;
            }

            $relation->save();
        }

        // Languages and scripts: serialized properties, written as AtoM's CSV
        // import does (QubitFlatfileImport::storeSerializedPropertyUsingControlledVocabulary())
        foreach (isset($this->propertiesToSet[$key]) ? $this->propertiesToSet[$key] : [] as $name => $codes) {
            $criteria = new Criteria();
            $criteria->add(QubitProperty::OBJECT_ID, $io->id);
            $criteria->add(QubitProperty::NAME, $name);
            $property = QubitProperty::getOne($criteria);

            if (0 === count($codes)) {
                if (null !== $property) {
                    $property->delete();
                }

                continue;
            }

            if (null === $property) {
                $property = new QubitProperty();
                $property->objectId = $io->id;
                $property->name = $name;
                $property->sourceCulture = $io->sourceCulture;
            }

            $property->setValue(serialize($codes), ['sourceCulture' => true]);
            $property->save();
        }

        if (isset($this->alternativeIdentifiers[$key])) {
            foreach ($this->alternativeIdentifiers[$key]['delete'] as $property) {
                $property->delete();
            }

            foreach ($this->alternativeIdentifiers[$key]['create'] as list($label, $identifier)) {
                $property = new QubitProperty();
                $property->objectId = $io->id;
                $property->scope = metaIsadSyncFieldMap::ALTERNATIVE_IDENTIFIER_SCOPE;
                $property->name = $label;
                $property->sourceCulture = $io->sourceCulture;
                $property->setValue($identifier, ['sourceCulture' => true]);
                $property->save();
            }
        }

        if (isset($this->events[$key])) {
            foreach ($this->events[$key]['delete'] as $event) {
                $event->delete();
            }

            foreach ($this->events[$key]['create'] as $data) {
                $event = new QubitEvent();
                $event->objectId = $io->id;
                $event->typeId = $data['typeId'];
                $event->actorId = $data['actorId'];
                $event->startDate = $data['startDate'];
                $event->endDate = $data['endDate'];
                $event->sourceCulture = $io->sourceCulture;

                if ('' !== $data['date']) {
                    $event->__set('date', $data['date'], ['sourceCulture' => true]);
                }

                $event->save();
            }
        }

        foreach (isset($this->actorHistories[$key]) ? $this->actorHistories[$key] : [] as $actorId => $history) {
            if (null !== $actor = QubitActor::getById($actorId)) {
                $actor->__set('history', '' === $history ? null : $history, ['sourceCulture' => true]);
                $actor->save();
            }
        }

        // Events, properties and relations do not all reindex the description
        QubitSearch::getInstance()->update($io);

        unset(
            $this->notesToDelete[$key],
            $this->notesToCreate[$key],
            $this->relationsToDelete[$key],
            $this->relationsToCreate[$key],
            $this->propertiesToSet[$key],
            $this->alternativeIdentifiers[$key],
            $this->events[$key],
            $this->actorHistories[$key]
        );
    }

    private static function label(QubitInformationObject $io)
    {
        if (null !== $io->slug) {
            return $io->slug;
        }

        return null !== $io->id ? '#'.$io->id : 'new description';
    }
}
