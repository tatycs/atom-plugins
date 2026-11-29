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
 * Removes a Term mapping (POST id; groups allowed to manage the settings, ADR 0011).
 * The value becomes pending again at the next Sync if it is still not found.
 */
class metaIsadSyncSettingsDeleteMappingAction extends sfAction
{
    public function execute($request)
    {
        if (!metaIsadSyncPermissions::canManage($this->getUser())) {
            QubitAcl::forwardUnauthorized();
        }

        metaIsadSyncWeb::requirePost($this, $request);

        metaIsadSyncTermStore::deleteMapping($request->getParameter('id'));

        $this->getUser()->setFlash('notice', $this->context->i18n->__('Term mapping removed.'));

        $this->redirect(['module' => 'metaIsadSyncSettings', 'action' => 'index']);
    }
}
