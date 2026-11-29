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
 * Named addTerm, not add: AtoM's route "add" (/:module/add) sends every
 * "add" action to "edit" (apps/qubit/config/routing.yml, v2.10.2).
 *
 * "Add" (POST id) and "Add all" (POST all=1): creates the term or authority
 * record of Pending terms the user is allowed to create. The value then
 * resolves by name at the next Sync.
 */
class metaIsadSyncPendingTermsAddTermAction extends sfAction
{
    public function execute($request)
    {
        metaIsadSyncWeb::checkPendingTermsAccess();
        metaIsadSyncWeb::requirePost($this, $request);

        $i18n = $this->context->i18n;

        if ($request->getParameter('all')) {
            $rows = metaIsadSyncTermStore::listPending();
        } else {
            $row = metaIsadSyncTermStore::getPending($request->getParameter('id'));
            $this->forward404Unless(null !== $row);
            $rows = [$row];
        }

        $added = 0;
        $denied = 0;

        foreach ($rows as $row) {
            if (!metaIsadSyncTermResolver::canCreate($row['vocabulary'])) {
                ++$denied;

                continue;
            }

            // Created by someone else in the meantime: just drop the pending term
            if (null === metaIsadSyncTermResolver::findByName($row['vocabulary'], $row['value'])) {
                metaIsadSyncTermResolver::create($row['vocabulary'], $row['value']);
            }

            metaIsadSyncTermStore::removePending($row['vocabulary'], $row['value']);
            ++$added;
        }

        $message = $i18n->__('%1% term(s) added. Sync the affected descriptions to apply them.', ['%1%' => $added]);

        if (0 < $denied) {
            $message .= ' '.$i18n->__('%1% term(s) not added: you are not allowed to create them.', ['%1%' => $denied]);
        }

        $this->getUser()->setFlash(0 < $denied ? 'error' : 'notice', $message);

        $this->redirect(['module' => 'metaIsadSyncPendingTerms', 'action' => 'index']);
    }
}
