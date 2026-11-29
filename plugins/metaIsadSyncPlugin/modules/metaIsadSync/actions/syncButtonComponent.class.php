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
 * Sync button, rendered through the "footer" component slot
 * (metaIsadSyncPluginConfiguration::addSyncButtonSlot()).
 *
 * Renders nothing unless the current page shows a description created by a
 * DIP import and the user can edit it (specification, section "Triggers").
 */
class metaIsadSyncSyncButtonComponent extends sfComponent
{
    public function execute($request)
    {
        $route = $request->getAttribute('sf_route');

        if (!isset($route->resource) || !$route->resource instanceof QubitInformationObject) {
            return sfView::NONE;
        }

        $this->resource = $route->resource;

        if (!QubitAcl::check($this->resource, 'update')) {
            return sfView::NONE;
        }

        if (null === metaIsadSyncAip::getAipUuid($this->resource)) {
            return sfView::NONE;
        }

        // Gives the POST a CSRF token when AtoM has one configured
        $this->form = new sfForm();
    }
}
