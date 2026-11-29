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
 * Plugin configuration.
 *
 * $summary and $version are read by sfPluginAdminPlugin (Admin > Plugins).
 */
class metaIsadSyncPluginConfiguration extends sfPluginConfiguration
{
    public static $summary = 'Syncs ISAD metadata from Archivematica AIP METS files to AtoM descriptions created by a DIP import.';
    public static $version = '0.1.0';

    public function initialize()
    {
        $enabledModules = sfConfig::get('sf_enabled_modules');
        array_push(
            $enabledModules,
            'metaIsadSync',
            'metaIsadSyncSettings',
            'metaIsadSyncPendingTerms'
        );
        sfConfig::set('sf_enabled_modules', $enabledModules);

        // AtoM's description templates have no extension point for action
        // buttons, so the Sync button is rendered through the "footer"
        // component slot (apps/qubit/templates/_footer.php, AtoM v2.10.2) and
        // moved next to the description actions by the component itself.
        //
        // "view.configure_format" cannot be used: it fires before
        // sfPHPView::configure(), whose compiled view.yml resets the slot
        // (apps/qubit/config/view.yml declares "footer: []").
        // "template.filter_parameters" fires when the action template is
        // rendered, after configure() and before the layout calls
        // get_component_slot('footer').
        $this->dispatcher->connect('template.filter_parameters', [$this, 'addSyncButtonSlot']);
    }

    /**
     * Listener for "template.filter_parameters" (sfViewParameterHolder::toArray(),
     * symfony 1.4). Returns the parameters unchanged.
     *
     * The slot is added to full-page "index" views when no other plugin uses it;
     * the component decides whether the current resource is a description
     * created by a DIP import.
     *
     * @param array $parameters
     *
     * @return array
     */
    public function addSyncButtonSlot(sfEvent $event, $parameters)
    {
        if (!sfContext::hasInstance()) {
            return $parameters;
        }

        $context = sfContext::getInstance();

        if (!$context->has('view_instance')) {
            return $parameters;
        }

        $view = $context->get('view_instance');

        if (!$view instanceof sfPHPView || $view instanceof sfPartialView || 'index' !== $view->getActionName()) {
            return $parameters;
        }

        if (!in_array($context->getRequest()->getRequestFormat(), [null, 'html'], true)) {
            return $parameters;
        }

        $slot = $view->getComponentSlot('footer');

        if (empty($slot[0])) {
            $view->setComponentSlot('footer', 'metaIsadSync', 'syncButton');
        }

        return $parameters;
    }
}
