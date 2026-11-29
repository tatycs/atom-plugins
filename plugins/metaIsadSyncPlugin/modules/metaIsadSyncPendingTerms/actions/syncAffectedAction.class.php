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
 * "Sync affected descriptions" (POST): starts metaIsadSyncJob for exactly the
 * descriptions that have pending terms and that the user can edit (not their
 * whole AIPs).
 */
class metaIsadSyncPendingTermsSyncAffectedAction extends sfAction
{
    public function execute($request)
    {
        metaIsadSyncWeb::checkPendingTermsAccess();
        metaIsadSyncWeb::requirePost($this, $request);

        $aipUuids = [];
        $descriptionIds = [];
        $notAllowed = 0;

        foreach (metaIsadSyncTermStore::affectedDescriptionIds() as $id) {
            if (null === $io = QubitInformationObject::getById($id)) {
                continue;
            }

            if (!QubitAcl::check($io, 'update')) {
                ++$notAllowed;

                continue;
            }

            if (null !== $uuid = metaIsadSyncAip::getAipUuid($io)) {
                $aipUuids[$uuid] = $uuid;
                $descriptionIds[] = (int) $io->id;
            }
        }

        if (0 === count($aipUuids)) {
            $this->getUser()->setFlash('error', $this->context->i18n->__('No description you can edit has pending terms.'));
        } else {
            metaIsadSyncWeb::startJob($this, array_values($aipUuids), ['descriptionIds' => $descriptionIds]);
        }

        if (0 < $notAllowed) {
            $this->getUser()->setFlash('info', $this->context->i18n->__('%1% affected description(s) left out: you cannot edit them.', ['%1%' => $notAllowed]));
        }

        $this->redirect(['module' => 'metaIsadSyncPendingTerms', 'action' => 'index']);
    }
}
