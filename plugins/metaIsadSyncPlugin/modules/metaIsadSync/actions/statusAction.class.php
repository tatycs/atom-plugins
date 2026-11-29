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
 * Status of a Sync job, polled by the description page while the job runs:
 * GET /metaIsadSync/status?job=<id> returns {"status": "running" | "completed"
 * | "error"}. Only for the job's owner and administrators.
 */
class metaIsadSyncStatusAction extends sfAction
{
    public function execute($request)
    {
        $this->getResponse()->setContentType('application/json');
        $this->getResponse()->setHttpHeader('Cache-Control', 'no-store');

        $job = QubitJob::getById((int) $request->getParameter('job'));
        $user = $this->getUser();

        if (null === $job || metaIsadSyncJob::NAME !== $job->name) {
            $this->forward404();
        }

        if (!$user->isAdministrator() && (int) $job->userId !== (int) $user->getUserID()) {
            $this->getResponse()->setStatusCode(403);

            return $this->renderText(json_encode(['status' => 'forbidden']));
        }

        switch ((int) $job->statusId) {
            case QubitTerm::JOB_STATUS_IN_PROGRESS_ID:
                $status = 'running';

                break;

            case QubitTerm::JOB_STATUS_ERROR_ID:
                $status = 'error';

                break;

            default:
                $status = 'completed';
        }

        return $this->renderText(json_encode(['status' => $status]));
    }
}
