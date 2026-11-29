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
        // buttons (ADR 0007). The Sync button is inserted into the finished
        // HTML page, before </footer>, and moved next to the description
        // actions by its own script. AtoM itself uses response.filter_content
        // the same way (sfEacPlugin indexAction, v2.10.2).
        //
        // A first version filled the "footer" component slot from
        // template.filter_parameters; it worked on some pages but never on
        // ISAD description pages (tested on the teaching VM, 2026-11-29).
        $this->dispatcher->connect('response.filter_content', [$this, 'insertSyncButton']);
    }

    /**
     * Listener for "response.filter_content" (sfResponse::sendContent(),
     * symfony 1.4). Returns the content with the Sync button added, or
     * unchanged.
     *
     * Only full HTML pages of a description are touched; the syncButton
     * component decides whether the description was created by a DIP import
     * and whether the user can edit it, and renders nothing otherwise.
     *
     * @param string $content
     *
     * @return string
     */
    public function insertSyncButton(sfEvent $event, $content)
    {
        if (!sfContext::hasInstance()) {
            return $content;
        }

        $response = $event->getSubject();

        if (!$response instanceof sfWebResponse
            || 200 !== (int) $response->getStatusCode()
            || false === stripos((string) $response->getContentType(), 'text/html')
            || false === $position = strripos((string) $content, '</footer>')) {
            return $content;
        }

        $context = sfContext::getInstance();

        // The description comes from the page's action ($this->resource in
        // InformationObjectIndexAction), not from the route: AtoM reuses the
        // matched route object when it generates other links (such as the
        // user menu), which replaces the route's resource before the page is
        // sent (seen on the teaching VM: QubitUser on description pages).
        $resource = null;
        $entry = $context->getActionStack()->getLastEntry();

        if (null !== $entry && null !== $action = $entry->getActionInstance()) {
            $resource = $action->getVar('resource');
        }

        if (!$resource instanceof QubitInformationObject) {
            return $content;
        }

        try {
            $context->getConfiguration()->loadHelpers(['Partial']);
            $button = get_component('metaIsadSync', 'syncButton', ['resource' => $resource]);
        } catch (Exception $e) {
            // Never break a description page because of the button
            return $content;
        }

        if ('' === trim((string) $button)) {
            return $content;
        }

        return substr_replace($content, $button, $position, 0);
    }
}
