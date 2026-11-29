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
 * Reads the Dublin Core and ISAD metadata of each file and of the SIP-level
 * "objects" directory from an Archivematica AIP METS (specification, sections
 * "Input" and "Source of the METS").
 *
 * Structure followed (Archivematica v1.18.0, metsrw 0.6.1):
 * - metadata.csv rows become dmdSecs: dc.* / dcterms.* columns in one
 *   MDTYPE="DC" dmdSec (<dcterms:dublincore>), other columns in one
 *   MDTYPE="OTHER" OTHERMDTYPE="CUSTOM" dmdSec whose xmlData children are named
 *   by normalizeNonDcElementName() (create_mets_v2.py,
 *   createDmdSecsFromCSVParsedMetadata());
 * - the dmdSecs are linked through the DMDID attribute of the file's or
 *   directory's div in the physical structMap;
 * - a metadata reingest appends dmdSecs with STATUS="update" and marks the
 *   older ones of the same type "<status>-superseded" (metsrw
 *   FSEntry.add_dmdsec(); archivematicaCreateMETSReingest.py,
 *   update_metadata_csv()); a removed dmdSec gets STATUS="deleted".
 *
 * For each div and each type (DC, CUSTOM) the current dmdSec is the one that
 * is neither superseded nor deleted with the latest CREATED; on a tie, the
 * last one listed in DMDID (reingest appends).
 *
 * As in AtoM (QubitMetsParser, v2.10.2): files are identified by the UUID in
 * the PREMIS objectIdentifier of their amdSec (fileGrp USE="original"), and
 * the SIP-level row is the first div below the physical structMap's root div.
 */
class metaIsadSyncMetsReader
{
    public const NS_METS = 'http://www.loc.gov/METS/';
    public const NS_DC = 'http://purl.org/dc/elements/1.1/';
    public const NS_DCTERMS = 'http://purl.org/dc/terms/';

    public const TYPE_DC = 'dc';
    public const TYPE_CUSTOM = 'custom';

    /** @var DOMDocument */
    private $document;

    /** @var DOMXPath */
    private $xpath;

    /** @var array<string, DOMElement> dmdSec ID => element */
    private $dmdSecs = [];

    /**
     * @param string $xml raw METS
     */
    public function __construct($xml)
    {
        $this->document = new DOMDocument();

        $previous = libxml_use_internal_errors(true);
        $loaded = $this->document->loadXML((string) $xml, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            throw new InvalidArgumentException(sprintf(
                'Invalid METS XML: %s',
                isset($errors[0]) ? trim($errors[0]->message) : 'unknown error'
            ));
        }

        $this->xpath = new DOMXPath($this->document);
        $this->xpath->registerNamespace('m', self::NS_METS);

        foreach ($this->xpath->query('//m:dmdSec[@ID]') as $dmdSec) {
            $this->dmdSecs[$dmdSec->getAttribute('ID')] = $dmdSec;
        }
    }

    /**
     * Metadata of every original file that has DC or ISAD metadata.
     *
     * @return array<string, array> file UUID => entry (see entry())
     */
    public function getFiles()
    {
        $uuids = $this->fileUuids();
        $files = [];

        foreach ($this->xpath->query('//m:structMap[@TYPE="physical"]//m:div[m:fptr][@DMDID]') as $div) {
            $fileId = $this->xpath->query('m:fptr', $div)->item(0)->getAttribute('FILEID');

            if (!isset($uuids[$fileId])) {
                continue; // not an original file
            }

            $entry = $this->entry($div);

            if (null !== $entry) {
                $files[$uuids[$fileId]] = $entry;
            }
        }

        return $files;
    }

    /**
     * Metadata of the SIP-level row ("objects" directory), or null.
     *
     * @return null|array entry (see entry())
     */
    public function getSipLevel()
    {
        $structMap = $this->xpath->query('//m:structMap[@TYPE="physical"]')->item(0);

        if (null === $structMap) {
            return null;
        }

        $div = $this->xpath->query('m:div/m:div', $structMap)->item(0);

        if (null === $div || !$div->hasAttribute('DMDID')) {
            return null;
        }

        return $this->entry($div);
    }

    /**
     * metadata.csv rows of subfolders of "objects" that carry ISAD metadata.
     * Archivematica writes them (create_mets_v2.py), but AtoM's DIP import never
     * applies folder metadata: without an arrangement it creates no folder
     * descriptions, and with one it sets only title and level
     * (qtPackageExtractorMETSArchivematicaDIP, v2.10.2). These rows are
     * reported, never applied.
     *
     * @return string[] paths such as "objects/imagens/"
     */
    public function getDirectoryRows()
    {
        $rows = [];
        $objects = $this->xpath->query('//m:structMap[@TYPE="physical"]/m:div/m:div')->item(0);

        if (null === $objects) {
            return $rows;
        }

        foreach ($this->xpath->query('.//m:div[not(m:fptr)][@DMDID]', $objects) as $div) {
            $entry = $this->entry($div);

            if (null === $entry || (0 === count($entry['isad']) && 0 === count($entry['unknownIsad']))) {
                continue;
            }

            // Path from the labels of the divs between "objects" and this one
            $labels = [];
            for ($node = $div; null !== $node && $node !== $objects; $node = $node->parentNode) {
                array_unshift($labels, $node->getAttribute('LABEL'));
            }

            $rows[] = 'objects/'.implode('/', $labels).'/';
        }

        return $rows;
    }

    /**
     * Current dmdSec of each type among the ids of a DMDID attribute.
     *
     * @param string $dmdIds space-separated ids
     *
     * @return array<string, null|DOMElement> TYPE_DC / TYPE_CUSTOM => dmdSec
     */
    public function currentDmdSecs($dmdIds)
    {
        $current = [self::TYPE_DC => null, self::TYPE_CUSTOM => null];

        foreach (preg_split('/\s+/', trim((string) $dmdIds), -1, PREG_SPLIT_NO_EMPTY) as $id) {
            if (!isset($this->dmdSecs[$id])) {
                continue;
            }

            $dmdSec = $this->dmdSecs[$id];
            $status = strtolower($dmdSec->getAttribute('STATUS'));

            if ('deleted' === $status || '-superseded' === substr($status, -11)) {
                continue;
            }

            if (null === $type = $this->dmdSecType($dmdSec)) {
                continue;
            }

            // ">=": on a tie the later id in DMDID wins
            if (null === $current[$type]
                || $dmdSec->getAttribute('CREATED') >= $current[$type]->getAttribute('CREATED')) {
                $current[$type] = $dmdSec;
            }
        }

        return $current;
    }

    /**
     * Splits values in AtoM's "|" convention, trims them and drops empty ones.
     * Values from repeated columns are already separate.
     *
     * @param string[] $values
     *
     * @return string[]
     */
    public static function splitValues(array $values)
    {
        $split = [];

        foreach ($values as $value) {
            foreach (explode('|', $value) as $part) {
                if ('' !== $part = trim($part)) {
                    $split[] = $part;
                }
            }
        }

        return $split;
    }

    /**
     * Metadata attached to a structMap div.
     *
     * @return null|array{
     *     dc: array<string, string[]>,
     *     isad: array<string, string[]>,
     *     unknownIsad: string[],
     *     dmdSecIds: array<string, null|string>
     * } null when the div has neither DC nor ISAD metadata
     */
    private function entry(DOMElement $div)
    {
        $current = $this->currentDmdSecs($div->getAttribute('DMDID'));

        $dc = null !== $current[self::TYPE_DC] ? $this->readDc($current[self::TYPE_DC]) : [];
        list($isad, $unknown) = null !== $current[self::TYPE_CUSTOM]
            ? $this->readIsad($current[self::TYPE_CUSTOM])
            : [[], []];

        // ADR 0010: Archivematica drops empty metadata.csv cells, so a value
        // removed in a metadata reingest shows only as a column that the
        // superseded CUSTOM dmdSec had and the current one lacks. Such a column
        // counts as emptied in Archivematica ([]), under the conflict rules.
        $removed = [];
        if (null !== $current[self::TYPE_CUSTOM]
            && null !== $previous = $this->previousCustomDmdSec($div->getAttribute('DMDID'), $current[self::TYPE_CUSTOM])) {
            list($previousIsad) = $this->readIsad($previous);

            foreach (array_keys($previousIsad) as $column) {
                if (!array_key_exists($column, $isad)) {
                    $isad[$column] = [];
                    $removed[] = $column;
                }
            }
        }

        if (0 === count($dc) && 0 === count($isad) && 0 === count($unknown)) {
            return null;
        }

        return [
            'dc' => $dc,
            'isad' => $isad,
            'removedIsad' => $removed,
            'unknownIsad' => $unknown,
            'dmdSecIds' => [
                self::TYPE_DC => null !== $current[self::TYPE_DC] ? $current[self::TYPE_DC]->getAttribute('ID') : null,
                self::TYPE_CUSTOM => null !== $current[self::TYPE_CUSTOM] ? $current[self::TYPE_CUSTOM]->getAttribute('ID') : null,
            ],
        ];
    }

    /**
     * The CUSTOM dmdSec the current one replaced: the most recent superseded
     * CUSTOM dmdSec among the div's DMDIDs, created no later than the current
     * one. Null when the current dmdSec is the first one.
     *
     * @return null|DOMElement
     */
    private function previousCustomDmdSec($dmdIds, DOMElement $current)
    {
        $previous = null;

        foreach (preg_split('/\s+/', trim((string) $dmdIds), -1, PREG_SPLIT_NO_EMPTY) as $id) {
            if (!isset($this->dmdSecs[$id]) || $this->dmdSecs[$id] === $current) {
                continue;
            }

            $dmdSec = $this->dmdSecs[$id];

            if ('-superseded' !== substr(strtolower($dmdSec->getAttribute('STATUS')), -11)
                || self::TYPE_CUSTOM !== $this->dmdSecType($dmdSec)
                || $dmdSec->getAttribute('CREATED') > $current->getAttribute('CREATED')) {
                continue;
            }

            if (null === $previous || $dmdSec->getAttribute('CREATED') >= $previous->getAttribute('CREATED')) {
                $previous = $dmdSec;
            }
        }

        return $previous;
    }

    /**
     * @return null|string TYPE_DC, TYPE_CUSTOM or null for other dmdSecs
     */
    private function dmdSecType(DOMElement $dmdSec)
    {
        $mdWrap = $this->xpath->query('m:mdWrap', $dmdSec)->item(0);

        if (null === $mdWrap) {
            return null;
        }

        $mdType = strtoupper($mdWrap->getAttribute('MDTYPE'));

        if ('DC' === $mdType) {
            return self::TYPE_DC;
        }

        if ('OTHER' === $mdType && 'CUSTOM' === strtoupper($mdWrap->getAttribute('OTHERMDTYPE'))) {
            return self::TYPE_CUSTOM;
        }

        return null;
    }

    /**
     * DC element local name => values (dc: and dcterms: elements, as written
     * by Archivematica inside <dcterms:dublincore>).
     *
     * @return array<string, string[]>
     */
    private function readDc(DOMElement $dmdSec)
    {
        $values = [];

        foreach ($this->xpath->query('m:mdWrap/m:xmlData//*', $dmdSec) as $element) {
            if (!in_array($element->namespaceURI, [self::NS_DC, self::NS_DCTERMS], true)
                || 'dublincore' === $element->localName) {
                continue;
            }

            if ('' !== $value = trim($element->textContent)) {
                $values[$element->localName][] = $value;
            }
        }

        return $values;
    }

    /**
     * ISAD template column => values, and the isad_* element names that are
     * not synced columns (typos or excluded columns, for the report).
     *
     * A column present with only blank values maps to [] ("emptied in
     * Archivematica"); a column absent from the dmdSec is not in the result,
     * so the conflict rule for emptied values never touches it. List columns
     * (metaIsadSyncFields::$MULTI_VALUED) are split on "|"; free-text columns
     * keep it.
     *
     * @return array{0: array<string, string[]>, 1: string[]}
     */
    private function readIsad(DOMElement $dmdSec)
    {
        $values = [];
        $unknown = [];

        foreach ($this->customElements($dmdSec) as $element) {
            $name = $element->localName;

            if (0 !== strpos(strtolower($name), metaIsadSyncFields::ELEMENT_PREFIX)) {
                continue; // other custom columns
            }

            if (null === $column = metaIsadSyncFields::columnForElement($name)) {
                $unknown[] = $name;

                continue;
            }

            if (!isset($values[$column])) {
                $values[$column] = [];
            }

            if (metaIsadSyncFields::isAligned($column)) {
                $parts = self::splitAligned($element->textContent);
            } elseif (metaIsadSyncFields::isMultiValued($column)) {
                $parts = self::splitValues([$element->textContent]);
            } else {
                $value = trim(str_replace("\r\n", "\n", $element->textContent));
                $parts = '' === $value ? [] : [$value];
            }

            foreach ($parts as $part) {
                $values[$column][] = $part;
            }
        }

        // An aligned column whose positions are all empty is "emptied"
        foreach ($values as $column => $parts) {
            if (metaIsadSyncFields::isAligned($column) && '' === implode('', $parts)) {
                $values[$column] = [];
            }
        }

        return [$values, array_values(array_unique($unknown))];
    }

    /**
     * Child elements of a CUSTOM dmdSec's xmlData.
     *
     * A metadata reingest in Archivematica v1.18.0 writes the new CUSTOM
     * dmdSec with a nested <mets:xmlData><mets:xmlData>...: update_metadata_csv()
     * (archivematicaCreateMETSReingest.py) passes the xmlData element itself to
     * metsrw's FSEntry.add_dmdsec(), which wraps it in another xmlData. Seen on
     * the teaching VM, 2026-11-29. Nested xmlData levels are walked through.
     *
     * @return DOMElement[]
     */
    private function customElements(DOMElement $dmdSec)
    {
        $elements = [];
        $queue = iterator_to_array($this->xpath->query('m:mdWrap/m:xmlData/*', $dmdSec));

        while (null !== $element = array_shift($queue)) {
            if (self::NS_METS === $element->namespaceURI && 'xmlData' === $element->localName) {
                foreach ($this->xpath->query('*', $element) as $child) {
                    $queue[] = $child;
                }

                continue;
            }

            $elements[] = $element;
        }

        return $elements;
    }

    /**
     * Splits an aligned column value on "|", trimming each position and
     * keeping empty positions as "" (the literal "NULL" counts as empty, as in
     * AtoM's CSV import). A blank value gives no position.
     *
     * @param string $value
     *
     * @return string[]
     */
    public static function splitAligned($value)
    {
        if ('' === trim((string) $value)) {
            return [];
        }

        return array_map(function ($part) {
            $part = trim($part);

            return 'NULL' === $part ? '' : $part;
        }, explode('|', (string) $value));
    }

    /**
     * FILEID => UUID of the original files.
     *
     * @return array<string, string>
     */
    private function fileUuids()
    {
        $uuids = [];

        foreach ($this->xpath->query('//m:fileSec/m:fileGrp[@USE="original"]/m:file[@ID][@ADMID]') as $file) {
            foreach (preg_split('/\s+/', trim($file->getAttribute('ADMID'))) as $admId) {
                // IDs are XML NCNames; anything else would break the XPath string
                if (1 !== preg_match('/^[A-Za-z_][\w.-]*$/', $admId)) {
                    continue;
                }

                $identifiers = $this->xpath->query(
                    '//m:amdSec[@ID="'.$admId.'"]//*[local-name()="objectIdentifier"]'
                );

                foreach ($identifiers as $identifier) {
                    $type = $this->xpath->query('*[local-name()="objectIdentifierType"]', $identifier)->item(0);
                    $value = $this->xpath->query('*[local-name()="objectIdentifierValue"]', $identifier)->item(0);

                    if (null !== $type && null !== $value && 'UUID' === trim($type->textContent)
                        && metaIsadSyncAip::isUuid(trim($value->textContent))) {
                        $uuids[$file->getAttribute('ID')] = strtolower(trim($value->textContent));

                        continue 3;
                    }
                }
            }
        }

        return $uuids;
    }
}
