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
 * "Use existing term": GET shows suggestions (same vocabulary, ignoring case
 * and accents) and a search; POST target=<id> stores the Term mapping
 * (ADR 0006).
 */
class metaIsadSyncPendingTermsMapAction extends sfAction
{
    public function execute($request)
    {
        metaIsadSyncPendingTermsIndexAction::checkAccess();

        $this->pending = metaIsadSyncTermStore::getPending($request->getParameter('id'));
        $this->forward404Unless(null !== $this->pending);

        $vocabulary = $this->pending['vocabulary'];

        if ($request->isMethod('post')) {
            metaIsadSyncWeb::requirePost($this, $request);

            $target = (int) $request->getParameter('target');

            if (!metaIsadSyncTermResolver::exists($vocabulary, $target)) {
                $this->forward404();
            }

            metaIsadSyncTermStore::addMapping($vocabulary, $this->pending['value'], $target, $this->getUser()->getUserID());

            $names = metaIsadSyncTermResolver::names($vocabulary, [$target]);
            $this->getUser()->setFlash('notice', $this->context->i18n->__(
                '"%1%" now maps to "%2%". Sync the affected descriptions to apply it.',
                ['%1%' => $this->pending['value'], '%2%' => $names[0]]
            ));

            $this->redirect(['module' => 'metaIsadSyncPendingTerms', 'action' => 'index']);
        }

        $this->vocabularyLabel = metaIsadSyncWeb::vocabularyLabel($vocabulary);
        $this->query = trim((string) $request->getParameter('q', ''));
        $this->candidates = metaIsadSyncTermResolver::suggest(
            $vocabulary,
            '' !== $this->query ? $this->query : $this->pending['value']
        );
        $this->form = new sfForm();
    }
}
