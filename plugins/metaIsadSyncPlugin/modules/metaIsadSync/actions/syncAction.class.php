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
 * Target of the Sync button: /<slug>/metaIsadSync/sync (POST).
 *
 * Starts metaIsadSyncJob for this description and its descendants: an item
 * syncs only itself, a file or fonds everything below it, across all the
 * AIPs those descriptions came from (specification, section "Triggers").
 */
class metaIsadSyncSyncAction extends sfAction
{
    public function execute($request)
    {
        $this->resource = $this->getRoute()->resource;

        $this->forward404Unless($this->resource instanceof QubitInformationObject);

        if (!metaIsadSyncPermissions::canRun($this->getUser()) || !QubitAcl::check($this->resource, 'update')) {
            QubitAcl::forwardUnauthorized();
        }

        metaIsadSyncWeb::requirePost($this, $request);

        // This description and its descendants, from every AIP they came from
        $aipUuids = metaIsadSyncAip::getAipUuidsFor(metaIsadSyncAip::getSubtreeIds($this->resource));

        $this->forward404Unless(0 < count($aipUuids));

        metaIsadSyncWeb::startJob($this, $aipUuids, ['scopeRootIds' => [$this->resource->id]], $this->resource->id);

        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }
}
