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
 * Helpers shared by the plugin's web actions.
 */
class metaIsadSyncWeb
{
    /**
     * Fails with 404 unless the request is a POST with a valid CSRF token
     * (when AtoM has CSRF protection configured).
     */
    public static function requirePost(sfAction $action, sfWebRequest $request)
    {
        $action->forward404Unless($request->isMethod('post'));

        $form = new sfForm();
        $form->getWidgetSchema()->setNameFormat('%s');
        $form->bind($request->getPostParameters());

        // Only the CSRF token is validated; other parameters belong to the action
        if ($form->hasErrors() && $form->isCSRFProtected()) {
            $csrf = $form->getCSRFFieldName();

            if (isset($form[$csrf]) && $form[$csrf]->hasError()) {
                $action->forward404();
            }
        }
    }

    /**
     * Access rule of the pending terms pages: administrators, or users in a
     * group allowed to run the plugin (ADR 0011) who can also create terms in
     * some taxonomy or create authority records (as on AtoM's own term and
     * authority record screens).
     *
     * Lives here, not in an action class, because symfony only loads the
     * file of the action being executed: an action cannot call another
     * action's class.
     */
    public static function checkPendingTermsAccess()
    {
        $user = sfContext::getInstance()->getUser();

        if ($user->isAdministrator()) {
            return;
        }

        // Groups chosen by the institution (ADR 0011)
        if (!metaIsadSyncPermissions::canRun($user)) {
            QubitAcl::forwardUnauthorized();
        }

        foreach (array_keys(metaIsadSyncVocabulary::$TAXONOMIES) as $vocabulary) {
            if (metaIsadSyncTermResolver::canCreate($vocabulary)) {
                return;
            }
        }

        QubitAcl::forwardUnauthorized();
    }

    /**
     * Starts metaIsadSyncJob for some AIPs and sets the flash message (with a
     * link to Admin > Jobs) or the error when no worker can run it.
     *
     * @param string[] $aipUuids
     * @param array    $scope    scopeRootIds or descriptionIds (see metaIsadSyncJob)
     * @param null|int $objectId description the job is shown for ("Last sync")
     *
     * @return null|QubitJob
     */
    public static function startJob(sfAction $action, array $aipUuids, array $scope = [], $objectId = null)
    {
        $i18n = sfContext::getInstance()->i18n;
        $user = $action->getUser();

        // The job keeps its class name as name, like AtoM's own jobs, so the
        // "Last sync" line can find it in any interface language
        $params = array_merge($scope, [
            'aipUuids' => array_values($aipUuids),
            'name' => metaIsadSyncJob::NAME,
            'description' => $i18n->__('Sync of %1% AIP(s): %2%', [
                '%1%' => count($aipUuids),
                '%2%' => implode(', ', $aipUuids),
            ]),
        ]);

        if (null !== $objectId) {
            $params['objectId'] = $objectId;
        }

        try {
            $job = QubitJob::runJob(metaIsadSyncJob::NAME, $params);
        } catch (Exception $e) {
            $user->setFlash('error', $i18n->__('The sync could not be started: no job worker is available for it. Ask a system administrator to restart the AtoM job worker.'));

            return null;
        }

        // Flash messages go through render_value_html() (apps/qubit/templates/_alerts.php)
        $user->setFlash('success', $i18n->__('Sync started for %1% AIP(s). %2%', [
            '%1%' => count($aipUuids),
            '%2%' => sprintf(
                '<a href="%s">%s</a>',
                $action->getController()->genUrl(['module' => 'jobs', 'action' => 'browse']),
                $i18n->__('See the report in Manage jobs.')
            ),
        ]));

        return $job;
    }

    /**
     * Translated label of a vocabulary key.
     */
    public static function vocabularyLabel($vocabulary)
    {
        $i18n = sfContext::getInstance()->i18n;

        $labels = [
            metaIsadSyncVocabulary::SUBJECT => $i18n->__('Subject'),
            metaIsadSyncVocabulary::PLACE => $i18n->__('Place'),
            metaIsadSyncVocabulary::GENRE => $i18n->__('Genre'),
            metaIsadSyncVocabulary::ACTOR => $i18n->__('Name (authority record)'),
            metaIsadSyncVocabulary::LEVEL_OF_DESCRIPTION => $i18n->__('Level of description'),
            metaIsadSyncVocabulary::DESCRIPTION_STATUS => $i18n->__('Description status'),
            metaIsadSyncVocabulary::LEVEL_OF_DETAIL => $i18n->__('Level of detail'),
            metaIsadSyncVocabulary::EVENT_TYPE => $i18n->__('Event type'),
        ];

        return isset($labels[$vocabulary]) ? $labels[$vocabulary] : $vocabulary;
    }
}
