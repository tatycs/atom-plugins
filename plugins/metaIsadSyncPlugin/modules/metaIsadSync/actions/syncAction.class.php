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
 * Syncs every description of the AIP the description belongs to. Scaffold:
 * validates the request and redirects back; the sync engine and the AtoM job
 * are added in the handoff's next step 4.
 */
class metaIsadSyncSyncAction extends sfAction
{
    public function execute($request)
    {
        $this->forward404Unless($request->isMethod('post'));

        $this->resource = $this->getRoute()->resource;

        $this->forward404Unless($this->resource instanceof QubitInformationObject);

        if (!QubitAcl::check($this->resource, 'update')) {
            QubitAcl::forwardUnauthorized();
        }

        $form = new sfForm();
        $form->bind($request->getPostParameters());

        if (!$form->isValid()) {
            $this->forward404();
        }

        $aipUuid = metaIsadSyncAip::getAipUuid($this->resource);

        $this->forward404Unless(null !== $aipUuid);

        $this->getUser()->setFlash('notice', $this->context->i18n->__(
            'ISAD sync is not implemented yet (AIP %1%).',
            ['%1%' => $aipUuid]
        ));

        $this->redirect([$this->resource, 'module' => 'informationobject']);
    }
}
