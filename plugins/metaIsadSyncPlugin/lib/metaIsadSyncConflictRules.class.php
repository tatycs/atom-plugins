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
 * The three Conflict rules of the specification (section "Conflict rules").
 *
 * They are stored as AtoM settings (QubitSetting) so the settings page, the
 * Sync button and the command line read the same values. The command line can
 * override them for one run.
 */
class metaIsadSyncConflictRules
{
    // Kind of Conflict => setting name
    public const ON_DIFFERENT = 'meta_isad_sync_on_different';
    public const ON_EMPTY_IN_ATOM = 'meta_isad_sync_on_empty_in_atom';
    public const ON_EMPTIED_IN_METS = 'meta_isad_sync_on_emptied_in_mets';

    /**
     * Allowed values and default of each rule.
     *
     * @var array<string, array{options: string[], default: string, cli: string}>
     */
    public static $RULES = [
        self::ON_DIFFERENT => [
            'options' => ['update', 'keep'],
            'default' => 'keep',
            'cli' => 'on-different',
        ],
        self::ON_EMPTY_IN_ATOM => [
            'options' => ['fill', 'skip'],
            'default' => 'fill',
            'cli' => 'on-empty-in-atom',
        ],
        self::ON_EMPTIED_IN_METS => [
            'options' => ['clear', 'keep'],
            'default' => 'keep',
            'cli' => 'on-emptied-in-mets',
        ],
    ];

    public static function names()
    {
        return array_keys(self::$RULES);
    }

    public static function isValid($name, $value)
    {
        return isset(self::$RULES[$name])
            && in_array($value, self::$RULES[$name]['options'], true);
    }

    /**
     * Current rules from AtoM settings, with defaults for unset or invalid values.
     *
     * @return array<string, string>
     */
    public static function load()
    {
        $rules = [];

        foreach (self::$RULES as $name => $rule) {
            $value = null;

            if (null !== $setting = QubitSetting::getByName($name)) {
                $value = $setting->getValue(['sourceCulture' => true]);
            }

            $rules[$name] = self::isValid($name, $value) ? $value : $rule['default'];
        }

        return $rules;
    }

    /**
     * Applies one-run overrides given as [cli option name => value].
     *
     * @throws InvalidArgumentException on an unknown value
     *
     * @return array<string, string>
     */
    public static function override(array $rules, array $cliValues)
    {
        foreach (self::$RULES as $name => $rule) {
            if (empty($cliValues[$rule['cli']])) {
                continue;
            }

            $value = $cliValues[$rule['cli']];

            if (!self::isValid($name, $value)) {
                throw new InvalidArgumentException(sprintf(
                    '--%s must be one of: %s.',
                    $rule['cli'],
                    implode(', ', $rule['options'])
                ));
            }

            $rules[$name] = $value;
        }

        return $rules;
    }
}
