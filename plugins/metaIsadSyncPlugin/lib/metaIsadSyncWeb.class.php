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
