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
 * Starts metaIsadSyncJob for the AIP of the description, which syncs every
 * description of that AIP (specification, section "Triggers").
 */
class metaIsadSyncSyncAction extends sfAction
{
    public function execute($request)
    {
        $this->resource = $this->getRoute()->resource;

        $this->forward404Unless($this->resource instanceof QubitInformationObject);

        if (!QubitAcl::check($this->resource, 'update')) {
            QubitAcl::forwardUnauthorized();
        }

        metaIsadSyncWeb::requirePost($this, $request);

        $aipUuid = metaIsadSyncAip::getAipUuid($this->resource);

        $this->forward404Unless(null !== $aipUuid);

        metaIsadSyncWeb::startJob($this, [$aipUuid], $this->resource->id);

        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }
}
