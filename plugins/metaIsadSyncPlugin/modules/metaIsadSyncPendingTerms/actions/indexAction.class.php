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
 * Pending terms page (specification, section "Pending terms page").
 *
 * Scaffold: the list is empty until the plugin storage exists (handoff, next
 * step 2). The actions Add, Use existing term, Ignore, Add all and Sync
 * affected descriptions are added with it.
 */
class metaIsadSyncPendingTermsIndexAction extends sfAction
{
    public function execute($request)
    {
        // Same rule as AtoM's own term and actor creation screens
        if (!QubitAcl::check(QubitTerm::getById(QubitTerm::ROOT_ID), 'create')
            && !QubitAcl::check(QubitActor::getById(QubitActor::ROOT_ID), 'create')) {
            QubitAcl::forwardUnauthorized();
        }

        $this->pendingTerms = [];
    }
}
