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
 * Settings page, for administrators and the groups chosen on this page
 * (metaIsadSyncPermissions, ADR 0011).
 *
 * Holds the Conflict rules, the groups that may manage the settings and run
 * the plugin, and the lists of Term mappings and Ignored terms. The Storage
 * Service connection is only shown, never duplicated: it belongs to
 * arStorageServicePlugin.
 *
 * Saving is done by SettingsEditAction (apps/qubit/modules/settings/actions/
 * editAction.class.php, AtoM v2.10.2), the same base as arStorageServicePlugin.
 */
class metaIsadSyncSettingsIndexAction extends SettingsEditAction
{
    // Arrays not allowed in class constants
    public static $NAMES = [
        metaIsadSyncConflictRules::ON_DIFFERENT,
        metaIsadSyncConflictRules::ON_EMPTY_IN_ATOM,
        metaIsadSyncConflictRules::ON_EMPTIED_IN_METS,
        metaIsadSyncPermissions::MANAGE,
        metaIsadSyncPermissions::RUN,
    ];

    public function execute($request)
    {
        if (!metaIsadSyncPermissions::canManage($this->getUser())) {
            QubitAcl::forwardUnauthorized();
        }

        parent::execute($request);

        // Read the same settings arStorageServicePlugin uses
        // (extractFileAction.class.php, AtoM v2.10.2). The API key itself is
        // never shown.
        $this->storageService = [
            'url' => $this->readSetting('storage_service_api_url'),
            'username' => $this->readSetting('storage_service_username'),
            'apiKeySet' => '' !== $this->readSetting('storage_service_api_key'),
        ];

        // Plugin tables are created by meta-isad:install (ADR 0009)
        $this->missingTables = metaIsadSyncSchema::missingTables();
        $this->mappings = [];
        $this->ignoredTerms = [];
        $this->listForm = new sfForm();

        if (0 < count($this->missingTables)) {
            return;
        }

        foreach (metaIsadSyncTermStore::listMappings() as $row) {
            $names = metaIsadSyncTermResolver::names($row['vocabulary'], [(int) $row['target_id']]);

            $this->mappings[] = [
                'id' => (int) $row['id'],
                'vocabulary' => metaIsadSyncWeb::vocabularyLabel($row['vocabulary']),
                'value' => $row['value'],
                'target' => $names[0],
            ];
        }

        foreach (metaIsadSyncTermStore::listIgnored() as $row) {
            $this->ignoredTerms[] = [
                'id' => (int) $row['id'],
                'vocabulary' => metaIsadSyncWeb::vocabularyLabel($row['vocabulary']),
                'value' => $row['value'],
            ];
        }
    }

    private function readSetting($name)
    {
        if (null === $setting = QubitSetting::getByName($name)) {
            return '';
        }

        return trim((string) $setting->getValue(['sourceCulture' => true]));
    }

    protected function earlyExecute()
    {
        parent::earlyExecute();

        $this->updateMessage = $this->i18n->__('ISAD sync settings saved.');

        $this->settingDefaults = [];

        foreach (metaIsadSyncConflictRules::$RULES as $name => $rule) {
            $this->settingDefaults[$name] = $rule['default'];
        }
    }

    /**
     * Group lists are stored as JSON in the setting (metaIsadSyncPermissions).
     *
     * @param mixed $field
     */
    protected function processField($field)
    {
        $name = $field->getName();

        if (!in_array($name, [metaIsadSyncPermissions::MANAGE, metaIsadSyncPermissions::RUN], true)) {
            parent::processField($field);

            return;
        }

        if (null === $this->settings[$name]->id) {
            $this->settings[$name]->name = $name;
            $this->settings[$name]->sourceCulture = $this->culture;
            $this->settings[$name]->culture = $this->culture;
        }

        // No box ticked: only administrators
        $value = $field->getValue();
        $groups = array_intersect(
            array_map('intval', is_array($value) ? $value : []),
            array_keys(metaIsadSyncPermissions::selectableGroups())
        );

        $this->settings[$name]->setValue(metaIsadSyncPermissions::encode($groups), ['sourceCulture' => true]);
        $this->settings[$name]->save();
    }

    protected function setFormFieldDefault($name)
    {
        if (in_array($name, [metaIsadSyncPermissions::MANAGE, metaIsadSyncPermissions::RUN], true)) {
            $this->form->setDefault($name, metaIsadSyncPermissions::groups($name));

            return;
        }

        parent::setFormFieldDefault($name);
    }

    protected function addField($name)
    {
        if (in_array($name, [metaIsadSyncPermissions::MANAGE, metaIsadSyncPermissions::RUN], true)) {
            $groups = metaIsadSyncPermissions::selectableGroups();

            $this->form->setValidator($name, new sfValidatorChoice([
                'choices' => array_keys($groups),
                'multiple' => true,
                'required' => false,
            ]));
            $this->form->setWidget($name, new sfWidgetFormSelectCheckbox(
                ['choices' => $groups],
                ['class' => 'checkbox']
            ));

            return;
        }

        $labels = [
            'update' => $this->i18n->__('Update from Archivematica'),
            'keep' => $this->i18n->__('Keep AtoM value'),
            'fill' => $this->i18n->__('Fill'),
            'skip' => $this->i18n->__('Do not fill'),
            'clear' => $this->i18n->__('Clear in AtoM'),
        ];

        $choices = [];

        foreach (metaIsadSyncConflictRules::$RULES[$name]['options'] as $option) {
            $choices[$option] = $labels[$option];
        }

        $this->form->setValidator($name, new sfValidatorChoice([
            'choices' => array_keys($choices),
        ]));
        $this->form->setWidget($name, new sfWidgetFormSelectRadio(
            ['choices' => $choices],
            ['class' => 'radio']
        ));
    }
}
