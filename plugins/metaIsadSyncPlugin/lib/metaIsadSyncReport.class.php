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
 * Result of a Sync (specification, section "Recording and reporting").
 */
class metaIsadSyncReport
{
    // Field outcomes
    public const UPDATED = 'updated';               // different values, rule "update"
    public const FILLED = 'filled';                 // empty in AtoM, rule "fill"
    public const CLEARED = 'cleared';               // emptied in Archivematica, rule "clear"
    public const KEPT_DIFFERENT = 'kept-different'; // different values, rule "keep"
    public const NOT_FILLED = 'not-filled';         // empty in AtoM, rule "skip"
    public const KEPT_EMPTIED = 'kept-emptied';     // emptied in Archivematica, rule "keep"

    public $aipUuid;
    public $user;
    public $rules = [];
    public $dryRun = false;
    public $startedAt;

    /** @var array[] description, field, outcome, old, new */
    public $fields = [];

    /** @var array[] row (file UUID or "objects"), reason */
    public $skippedRows = [];

    /** @var array[] description, field, value, reason */
    public $invalidValues = [];

    /** @var array[] description, field, value, reason (valid values left out on purpose) */
    public $ignoredValues = [];

    /** @var array[] description, field, vocabulary, value (values not found in AtoM) */
    public $pendingTerms = [];

    /** @var array[] description, columns (synced columns not handled yet) */
    public $deferredColumns = [];

    /** @var array[] description, columns (removed in a metadata reingest, ADR 0010) */
    public $removedColumns = [];

    /** @var array[] description, elements (unknown isad_* names) */
    public $unknownElements = [];

    /** @var string[] */
    public $errors = [];

    public function __construct($aipUuid, $user, array $rules, $dryRun = false)
    {
        $this->aipUuid = $aipUuid;
        $this->user = $user;
        $this->rules = $rules;
        $this->dryRun = (bool) $dryRun;
        $this->startedAt = date('Y-m-d H:i:s');
    }

    public function addField($description, $field, $outcome, $old, $new)
    {
        $this->fields[] = [
            'description' => $description,
            'field' => $field,
            'outcome' => $outcome,
            'old' => $old,
            'new' => $new,
        ];
    }

    public static function isChange($outcome)
    {
        return in_array($outcome, [self::UPDATED, self::FILLED, self::CLEARED], true);
    }

    /**
     * @return array[] field entries that changed AtoM
     */
    public function changes()
    {
        return array_values(array_filter($this->fields, function ($entry) {
            return self::isChange($entry['outcome']);
        }));
    }

    /**
     * @return array[] field entries kept by a conflict rule
     */
    public function conflictsKept()
    {
        return array_values(array_filter($this->fields, function ($entry) {
            return !self::isChange($entry['outcome']);
        }));
    }

    /**
     * Plain-text report for the terminal and the AtoM job output.
     *
     * @return string
     */
    public function toText()
    {
        $lines = [];
        $lines[] = sprintf('AIP %s%s', $this->aipUuid, $this->dryRun ? ' (dry run: nothing saved)' : '');
        $lines[] = sprintf('Started %s by %s', $this->startedAt, $this->user);

        $rules = [];
        foreach ($this->rules as $name => $value) {
            $rules[] = metaIsadSyncConflictRules::$RULES[$name]['cli'].'='.$value;
        }
        $lines[] = 'Rules: '.implode(', ', $rules);

        $sections = [
            'Changes' => $this->changes(),
            'Conflicts kept' => $this->conflictsKept(),
        ];

        foreach ($sections as $title => $entries) {
            $lines[] = sprintf('%s: %d', $title, count($entries));

            foreach ($entries as $entry) {
                $lines[] = sprintf(
                    '  [%s] %s: %s | AtoM: %s | Archivematica: %s',
                    $entry['description'],
                    $entry['field'],
                    $entry['outcome'],
                    self::shorten($entry['old']),
                    self::shorten($entry['new'])
                );
            }
        }

        $lines[] = sprintf('Pending terms: %d', count($this->pendingTerms));
        foreach ($this->pendingTerms as $entry) {
            $lines[] = sprintf('  [%s] %s: "%s" (%s)', $entry['description'], $entry['field'], $entry['value'], $entry['vocabulary']);
        }

        $lines[] = sprintf('Invalid values: %d', count($this->invalidValues));
        foreach ($this->invalidValues as $entry) {
            $lines[] = sprintf('  [%s] %s: "%s" (%s)', $entry['description'], $entry['field'], $entry['value'], $entry['reason']);
        }

        foreach ($this->ignoredValues as $entry) {
            $lines[] = sprintf('Left out in [%s] %s: "%s" (%s)', $entry['description'], $entry['field'], $entry['value'], $entry['reason']);
        }

        $lines[] = sprintf('Rows skipped: %d', count($this->skippedRows));
        foreach ($this->skippedRows as $entry) {
            $lines[] = sprintf('  %s (%s)', $entry['row'], $entry['reason']);
        }

        foreach ($this->removedColumns as $entry) {
            $lines[] = sprintf('Removed in Archivematica (reingest) in [%s]: %s', $entry['description'], implode(', ', $entry['columns']));
        }

        foreach ($this->unknownElements as $entry) {
            $lines[] = sprintf('Unknown ISAD elements in [%s]: %s', $entry['description'], implode(', ', $entry['elements']));
        }

        foreach ($this->deferredColumns as $entry) {
            $lines[] = sprintf('Not synced yet in [%s]: %s', $entry['description'], implode(', ', $entry['columns']));
        }

        foreach ($this->errors as $error) {
            $lines[] = 'Error: '.$error;
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private static function shorten($value)
    {
        if (is_array($value)) {
            $value = implode(' | ', $value);
        }

        $value = str_replace(["\r\n", "\n"], ' ', (string) $value);

        if ('' === $value) {
            return '(empty)';
        }

        return mb_strlen($value) > 80 ? mb_substr($value, 0, 77).'...' : $value;
    }
}
