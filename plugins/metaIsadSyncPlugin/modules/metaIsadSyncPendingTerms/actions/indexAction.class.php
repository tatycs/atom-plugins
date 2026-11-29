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
 * Pending terms page (specification, section "Pending terms page"): each
 * Pending term with its vocabulary, the affected descriptions and the actions
 * Add, Use existing term and Ignore; Add all for the terms the user may create.
 */
class metaIsadSyncPendingTermsIndexAction extends sfAction
{
    // Descriptions listed per pending term; the rest are counted
    public const DESCRIPTIONS_SHOWN = 5;

    public function execute($request)
    {
        self::checkAccess();

        $this->missingTables = metaIsadSyncSchema::missingTables();
        $this->pendingTerms = [];
        $this->canCreateAny = false;
        $this->form = new sfForm();

        if (0 < count($this->missingTables)) {
            return;
        }

        foreach (metaIsadSyncTermStore::listPending() as $row) {
            $descriptions = [];

            foreach (metaIsadSyncTermStore::pendingOccurrences($row['id']) as $occurrence) {
                $id = (int) $occurrence['information_object_id'];

                if (!isset($descriptions[$id]) && count($descriptions) < self::DESCRIPTIONS_SHOWN
                    && null !== $io = QubitInformationObject::getById($id)) {
                    $descriptions[$id] = $io;
                }
            }

            $canCreate = metaIsadSyncTermResolver::canCreate($row['vocabulary']);
            $this->canCreateAny = $this->canCreateAny || $canCreate;

            $this->pendingTerms[] = [
                'id' => (int) $row['id'],
                'vocabulary' => metaIsadSyncWeb::vocabularyLabel($row['vocabulary']),
                'value' => $row['value'],
                'count' => (int) $row['descriptions'],
                'descriptions' => array_values($descriptions),
                'canCreate' => $canCreate,
            ];
        }
    }

    /**
     * Same rule as AtoM's term and authority record creation screens: the
     * user can create terms in some taxonomy or create authority records.
     */
    public static function checkAccess()
    {
        $user = sfContext::getInstance()->getUser();

        if ($user->isAdministrator()) {
            return;
        }

        foreach (metaIsadSyncVocabulary::$TAXONOMIES as $vocabulary => $taxonomyId) {
            if (metaIsadSyncTermResolver::canCreate($vocabulary)) {
                return;
            }
        }

        QubitAcl::forwardUnauthorized();
    }
}
