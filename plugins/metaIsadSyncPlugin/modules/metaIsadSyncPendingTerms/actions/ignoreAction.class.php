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
 * "Ignore" (POST id): stores an Ignored term, undoable on the settings page.
 */
class metaIsadSyncPendingTermsIgnoreAction extends sfAction
{
    public function execute($request)
    {
        metaIsadSyncPendingTermsIndexAction::checkAccess();
        metaIsadSyncWeb::requirePost($this, $request);

        $row = metaIsadSyncTermStore::getPending($request->getParameter('id'));
        $this->forward404Unless(null !== $row);

        metaIsadSyncTermStore::ignore($row['vocabulary'], $row['value'], $this->getUser()->getUserID());

        $this->getUser()->setFlash('notice', $this->context->i18n->__(
            '"%1%" will be ignored by later syncs. Undo it on the ISAD sync settings page.',
            ['%1%' => $row['value']]
        ));

        $this->redirect(['module' => 'metaIsadSyncPendingTerms', 'action' => 'index']);
    }
}
