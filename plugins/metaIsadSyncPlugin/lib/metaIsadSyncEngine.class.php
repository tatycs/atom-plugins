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
     * Syncs every description of an AIP.
     *
     * @param string      $aipUuid
     * @param null|string $metsXml METS content; fetched from the Storage Service when null
     *
     * @return metaIsadSyncReport
     */
    public function syncAip($aipUuid, $metsXml = null)
    {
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

        foreach ($rows as $row => list($entry, $descriptionId)) {
            if (0 === count($entry['isad']) && 0 === count($entry['unknownIsad'])) {
                continue; // Dublin Core only: AtoM's DIP import already applied it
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

        foreach ($entry['isad'] as $column => $values) {
            if (metaIsadSyncFieldMap::isText($column)) {
                $changed = $this->applyText($io, $column, $values, $entry['dc'], $report, $label) || $changed;
            } elseif (metaIsadSyncFieldMap::isNote($column)) {
                $changed = $this->applyNotes($io, $column, $values, $report, $label) || $changed;
            } elseif (metaIsadSyncFieldMap::isVocabulary($column)) {
                $changed = $this->applyVocabulary($io, $column, $values, $entry['dc'], $report, $label) || $changed;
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

        return $changed;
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

        $outcome = $this->decide('' === $current, '' === $expected, $current === $expected);

        if (null === $outcome) {
            return false;
        }

        $report->addField($label, $column, $outcome, $current, $expected);

        if (!metaIsadSyncReport::isChange($outcome)) {
            return false;
        }

        $io->__set($property, '' === $expected ? null : $expected, ['sourceCulture' => true]);

        return true;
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

        // QubitObjectTermRelation and QubitRelation update the search index of
        // the description themselves on save() and delete() (AtoM v2.10.2)
        unset(
            $this->notesToDelete[$key],
            $this->notesToCreate[$key],
            $this->relationsToDelete[$key],
            $this->relationsToCreate[$key]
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
