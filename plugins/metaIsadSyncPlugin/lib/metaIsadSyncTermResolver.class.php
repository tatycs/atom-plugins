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
 * Finds the AtoM term or authority record named by an ISAD value, without
 * ever creating one during a Sync (ADR 0005).
 *
 * Order: Term mapping, Ignored term, exact name, otherwise Pending term.
 * Names are compared ignoring case but not accents (collation
 * utf8mb4_0900_as_ci): "brasília" finds "Brasília", but "Brasilia" does not,
 * so joining spellings stays a decision recorded as a Term mapping. A term
 * matches by its name in any culture, preferring its source culture.
 * Suggestions on the pending terms page ignore case and accents
 * (utf8mb4_0900_ai_ci, AtoM's collation).
 */
class metaIsadSyncTermResolver
{
    public const FOUND = 'found';
    public const MAPPED = 'mapped';
    public const IGNORED = 'ignored';
    public const PENDING = 'pending';

    /**
     * @return array{status: string, id: null|int}
     */
    public static function resolve($vocabulary, $value)
    {
        $value = trim((string) $value);

        if (null !== $id = metaIsadSyncTermStore::findMapping($vocabulary, $value)) {
            if (self::exists($vocabulary, $id)) {
                return ['status' => self::MAPPED, 'id' => $id];
            }
        }

        if (metaIsadSyncTermStore::isIgnored($vocabulary, $value)) {
            return ['status' => self::IGNORED, 'id' => null];
        }

        if (null !== $id = self::findByName($vocabulary, $value)) {
            return ['status' => self::FOUND, 'id' => $id];
        }

        return ['status' => self::PENDING, 'id' => null];
    }

    /**
     * Id of the term (or authority record) with this exact name, or null.
     *
     * @return null|int
     */
    public static function findByName($vocabulary, $name)
    {
        $rows = self::search($vocabulary, $name, 1, 'utf8mb4_0900_as_ci', false);

        return 0 < count($rows) ? (int) $rows[0]['id'] : null;
    }

    /**
     * Terms whose name contains $query, ignoring case and accents.
     *
     * @return array[] rows with id and name
     */
    public static function suggest($vocabulary, $query, $limit = 20)
    {
        return self::search($vocabulary, $query, $limit, 'utf8mb4_0900_ai_ci', true);
    }

    /**
     * True when $id is a term of the vocabulary's taxonomy (or an authority
     * record for the "actor" vocabulary).
     */
    public static function exists($vocabulary, $id)
    {
        if (null === $taxonomyId = metaIsadSyncVocabulary::taxonomyId($vocabulary)) {
            return false !== QubitPdo::fetchColumn(
                'SELECT a.id FROM '.QubitActor::TABLE_NAME.' a JOIN '.QubitObject::TABLE_NAME.' o ON o.id = a.id
                WHERE a.id = ? AND o.class_name = ?',
                [(int) $id, 'QubitActor']
            );
        }

        return false !== QubitPdo::fetchColumn(
            'SELECT id FROM '.QubitTerm::TABLE_NAME.' WHERE id = ? AND taxonomy_id = ?',
            [(int) $id, $taxonomyId]
        );
    }

    /**
     * Display names of term or authority record ids, in the given order.
     *
     * @param int[] $ids
     *
     * @return string[]
     */
    public static function names($vocabulary, array $ids)
    {
        $names = [];

        foreach ($ids as $id) {
            $object = null === metaIsadSyncVocabulary::taxonomyId($vocabulary)
                ? QubitActor::getById($id)
                : QubitTerm::getById($id);

            $names[] = null === $object ? '#'.$id : (string) (null === metaIsadSyncVocabulary::taxonomyId($vocabulary)
                ? $object->getAuthorizedFormOfName(['cultureFallback' => true])
                : $object->getName(['cultureFallback' => true]));
        }

        return $names;
    }

    /**
     * Creates the term or authority record for a Pending term ("Add").
     * Permission checks are the caller's job (canCreate()).
     *
     * @return int id of the new term or authority record
     */
    public static function create($vocabulary, $value)
    {
        $value = trim((string) $value);
        $culture = sfContext::hasInstance() ? sfContext::getInstance()->user->getCulture() : sfConfig::get('sf_default_culture', 'en');

        if (null === $taxonomyId = metaIsadSyncVocabulary::taxonomyId($vocabulary)) {
            $actor = new QubitActor();
            $actor->parentId = QubitActor::ROOT_ID;
            $actor->sourceCulture = $culture;
            $actor->setAuthorizedFormOfName($value, ['culture' => $culture]);
            $actor->save();

            return (int) $actor->id;
        }

        $term = new QubitTerm();
        $term->taxonomyId = $taxonomyId;
        $term->parentId = QubitTerm::ROOT_ID;
        $term->sourceCulture = $culture;
        $term->setName($value, ['culture' => $culture]);
        $term->save();

        return (int) $term->id;
    }

    /**
     * Whether the current user may create a value of this vocabulary
     * (specification, "Pending terms page"): AtoM's createTerm permission on
     * the taxonomy, create permission on authority records, and administrators
     * only for new levels of description.
     */
    public static function canCreate($vocabulary)
    {
        $user = sfContext::getInstance()->getUser();

        if (metaIsadSyncVocabulary::LEVEL_OF_DESCRIPTION === $vocabulary) {
            return $user->isAdministrator();
        }

        if (null === $taxonomyId = metaIsadSyncVocabulary::taxonomyId($vocabulary)) {
            return QubitAcl::check(QubitActor::getById(QubitActor::ROOT_ID), 'create');
        }

        return QubitAcl::check(QubitTaxonomy::getById($taxonomyId), 'createTerm');
    }

    /**
     * @param bool $contains true: name contains $query; false: name equals $query
     *
     * @return array[] rows with id and name
     */
    private static function search($vocabulary, $query, $limit, $collation, $contains)
    {
        $query = trim((string) $query);

        if ('' === $query) {
            return [];
        }

        $operator = $contains ? 'LIKE' : '=';
        $parameter = $contains ? '%'.addcslashes($query, '%_\\').'%' : $query;
        $limit = max(1, (int) $limit);

        // One row per culture; fetch more than needed, keep one row per id
        if (null === $taxonomyId = metaIsadSyncVocabulary::taxonomyId($vocabulary)) {
            $rows = QubitPdo::fetchAll(
                'SELECT a.id, ai.authorized_form_of_name AS name
                FROM '.QubitActor::TABLE_NAME.' a
                JOIN '.QubitObject::TABLE_NAME.' o ON o.id = a.id AND o.class_name = ?
                JOIN '.QubitActorI18n::TABLE_NAME.' ai ON ai.id = a.id
                WHERE a.id <> ? AND ai.authorized_form_of_name COLLATE '.$collation.' '.$operator.' ?
                ORDER BY (ai.culture = a.source_culture) DESC, ai.authorized_form_of_name
                LIMIT '.($limit * 5),
                ['QubitActor', QubitActor::ROOT_ID, $parameter],
                ['fetchMode' => PDO::FETCH_ASSOC]
            );
        } else {
            $rows = QubitPdo::fetchAll(
                'SELECT t.id, ti.name
                FROM '.QubitTerm::TABLE_NAME.' t
                JOIN '.QubitTermI18n::TABLE_NAME.' ti ON ti.id = t.id
                WHERE t.taxonomy_id = ? AND ti.name COLLATE '.$collation.' '.$operator.' ?
                ORDER BY (ti.culture = t.source_culture) DESC, ti.name
                LIMIT '.($limit * 5),
                [$taxonomyId, $parameter],
                ['fetchMode' => PDO::FETCH_ASSOC]
            );
        }

        $unique = [];

        foreach ($rows as $row) {
            if (!isset($unique[$row['id']])) {
                $unique[$row['id']] = $row;
            }
        }

        return array_slice(array_values($unique), 0, $limit);
    }
}
