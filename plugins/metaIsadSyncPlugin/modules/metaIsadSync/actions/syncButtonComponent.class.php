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
 * Sync button, inserted into description pages by
 * metaIsadSyncPluginConfiguration::insertSyncButton(), which passes the
 * page's description as "resource".
 *
 * Renders nothing unless the user can edit the description and it, or one of
 * its descendants, came from a DIP import (specification, section
 * "Triggers"): the button syncs this description and everything below it.
 */
class metaIsadSyncSyncButtonComponent extends sfComponent
{
    public function execute($request)
    {
        if (!isset($this->resource) || !$this->resource instanceof QubitInformationObject) {
            return sfView::NONE;
        }

        // Groups chosen by the institution (ADR 0011) and AtoM's edit permission
        if (!metaIsadSyncPermissions::canRun($this->getUser()) || !QubitAcl::check($this->resource, 'update')) {
            return sfView::NONE;
        }

        if (!metaIsadSyncAip::hasImportedDescriptions($this->resource)) {
            return sfView::NONE;
        }

        // Last sync started from this description, shown like the "Last run"
        // of AtoM's Calculate dates task (InformationObjectCalculateDatesLinkComponent)
        $criteria = new Criteria();
        $criteria->add(QubitJob::NAME, metaIsadSyncJob::NAME);
        $criteria->add(QubitJob::OBJECT_ID, $this->resource->id);
        $criteria->addDescendingOrderByColumn(QubitJob::ID);

        // A running job is shown with a timer and polled until it ends
        $this->runningJobId = null;

        if (null === $job = QubitJob::getOne($criteria)) {
            $this->lastSync = $this->context->i18n->__('Never');
        } elseif (QubitTerm::JOB_STATUS_IN_PROGRESS_ID == $job->statusId) {
            $this->lastSync = $this->context->i18n->__('In progress');
            $this->runningJobId = (int) $job->id;
        } else {
            $this->lastSync = $job->completedAt;
        }

        // Gives the POST a CSRF token when AtoM has one configured
        $this->form = new sfForm();
    }
}
