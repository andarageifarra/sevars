<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use ZipArchive;

class OutgoingLetterMasterPackageService
{
    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PACKAGE_RELATIONSHIP_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const CONTENT_TYPE_NS = 'http://schemas.openxmlformats.org/package/2006/content-types';

    public function mergeBody(string $generatedPath, string $masterPath): string
    {
        $outputPath = tempnam(sys_get_temp_dir(), 'sevars-master-docx-');
        if ($outputPath === false) {
            throw new RuntimeException('Berkas sementara master Word tidak dapat dibuat.');
        }

        if (! copy($masterPath, $outputPath)) {
            unlink($outputPath);
            throw new RuntimeException('Master Word tidak dapat disiapkan untuk ekspor.');
        }

        $master = new ZipArchive;
        $generated = new ZipArchive;
        $masterOpened = false;
        $generatedOpened = false;
        try {
            if ($master->open($outputPath) !== true) {
                throw new RuntimeException('Master Word tidak dapat dibuka.');
            }
            $masterOpened = true;
            if ($generated->open($generatedPath) !== true) {
                throw new RuntimeException('Dokumen Word hasil render tidak dapat dibuka.');
            }
            $generatedOpened = true;

            $masterDocument = $this->loadXml($master->getFromName('word/document.xml'), 'Master Word');
            $generatedDocument = $this->loadXml($generated->getFromName('word/document.xml'), 'Hasil render Word');
            $masterContentTypes = $this->loadXml($master->getFromName('[Content_Types].xml'), 'Tipe konten master Word');
            $generatedContentTypes = $this->loadXml($generated->getFromName('[Content_Types].xml'), 'Tipe konten hasil render Word');
            $masterBody = $masterDocument->getElementsByTagNameNS(self::WORD_NS, 'body')->item(0);
            $generatedBody = $generatedDocument->getElementsByTagNameNS(self::WORD_NS, 'body')->item(0);
            if ($masterBody === null || $generatedBody === null) {
                throw new RuntimeException('Bagian isi dokumen Word tidak ditemukan.');
            }

            $relationshipMap = $this->mergeBodyRelationships(
                $master,
                $generated,
                $generatedBody,
                $masterContentTypes,
                $generatedContentTypes
            );
            $this->replaceBody($masterDocument, $masterBody, $generatedDocument, $generatedBody, $relationshipMap);
            $this->mergeStyles($master, $generated);
            $this->mergeContentTypes($master, $masterContentTypes, $generatedContentTypes);

            $documentXml = $masterDocument->saveXML();
            if ($documentXml === false || ! $master->addFromString('word/document.xml', $documentXml)) {
                throw new RuntimeException('Isi dokumen tidak dapat disimpan ke master Word.');
            }
            if (! $generated->close()) {
                throw new RuntimeException('Dokumen Word hasil render tidak dapat ditutup dengan benar.');
            }
            $generatedOpened = false;
            if (! $master->close()) {
                throw new RuntimeException('Master Word hasil ekspor tidak dapat ditutup dengan benar.');
            }
            $masterOpened = false;

            $document = file_get_contents($outputPath);
            if ($document === false) {
                throw new RuntimeException('Dokumen Word berbasis master tidak dapat dibaca.');
            }

            return $document;
        } finally {
            if ($generatedOpened) {
                $generated->close();
            }
            if ($masterOpened) {
                $master->close();
            }
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function mergeBodyRelationships(
        ZipArchive $master,
        ZipArchive $generated,
        DOMNode $body,
        DOMDocument $masterContentTypes,
        DOMDocument $generatedContentTypes
    ): array {
        $usedIds = [];
        $elements = [$body];
        while ($elements !== []) {
            $element = array_pop($elements);
            if (! $element instanceof DOMElement) {
                foreach ($element->childNodes as $child) {
                    $elements[] = $child;
                }

                continue;
            }
            foreach (['id', 'embed', 'link'] as $attribute) {
                $value = $element->getAttributeNS(self::RELATIONSHIP_NS, $attribute);
                if ($value !== '') {
                    $usedIds[$value] = true;
                }
            }
            foreach ($element->childNodes as $child) {
                $elements[] = $child;
            }
        }

        if ($usedIds === []) {
            return [];
        }

        $masterRelationships = $this->loadXml($master->getFromName('word/_rels/document.xml.rels'), 'Relasi master Word');
        $generatedRelationships = $this->loadXml($generated->getFromName('word/_rels/document.xml.rels'), 'Relasi hasil render');
        $relationshipsNode = $masterRelationships->documentElement;
        if ($relationshipsNode === null) {
            throw new RuntimeException('Daftar relasi master Word tidak ditemukan.');
        }

        $nextId = 1;
        foreach ($masterRelationships->getElementsByTagNameNS(self::PACKAGE_RELATIONSHIP_NS, 'Relationship') as $relationship) {
            if (preg_match('/^rId(\d+)$/', $relationship->getAttribute('Id'), $matches) === 1) {
                $nextId = max($nextId, (int) $matches[1] + 1);
            }
        }

        $mapping = [];
        foreach (array_keys($usedIds) as $usedId) {
            $relationship = $this->relationshipById($generatedRelationships, $usedId);
            if ($relationship === null) {
                throw new RuntimeException("Relasi dokumen Word '{$usedId}' tidak ditemukan.");
            }

            $newId = 'rId'.$nextId++;
            $copy = $masterRelationships->importNode($relationship, true);
            if (! $copy instanceof DOMElement) {
                throw new RuntimeException('Relasi dokumen Word tidak dapat disalin.');
            }
            $copy->setAttribute('Id', $newId);

            if ($copy->getAttribute('TargetMode') !== 'External') {
                $sourcePart = $this->resolvePackagePath($copy->getAttribute('Target'));
                $partContent = $generated->getFromName($sourcePart);
                if ($partContent === false) {
                    throw new RuntimeException("Bagian dokumen Word '{$sourcePart}' tidak ditemukan.");
                }
                $targetPath = $this->newPackageTarget($sourcePart, $nextId);
                if (! $master->addFromString($targetPath, $partContent)) {
                    throw new RuntimeException("Bagian dokumen Word '{$sourcePart}' tidak dapat disalin.");
                }
                $copy->setAttribute('Target', substr($targetPath, strlen('word/')));
                $this->copyContentType($masterContentTypes, $generatedContentTypes, $sourcePart, $targetPath);
            }

            $relationshipsNode->appendChild($copy);
            $mapping[$usedId] = $newId;
        }

        $xml = $masterRelationships->saveXML();
        if ($xml === false || ! $master->addFromString('word/_rels/document.xml.rels', $xml)) {
            throw new RuntimeException('Relasi dokumen Word tidak dapat disimpan.');
        }

        return $mapping;
    }

    /**
     * @param  array<string, string>  $relationshipMap
     */
    private function replaceBody(
        DOMDocument $masterDocument,
        DOMNode $masterBody,
        DOMDocument $generatedDocument,
        DOMNode $generatedBody,
        array $relationshipMap
    ): void {
        $sectionProperties = null;
        foreach (iterator_to_array($masterBody->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->localName === 'sectPr') {
                $sectionProperties = $child;

                continue;
            }
            $masterBody->removeChild($child);
        }
        if ($sectionProperties === null) {
            throw new RuntimeException('Pengaturan halaman master Word tidak ditemukan.');
        }

        foreach ($generatedBody->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'sectPr') {
                continue;
            }

            $copy = $masterDocument->importNode($child, true);
            $this->remapRelationships($copy, $relationshipMap);
            $masterBody->insertBefore($copy, $sectionProperties);
        }
    }

    /**
     * @param  array<string, string>  $relationshipMap
     */
    private function remapRelationships(DOMNode $node, array $relationshipMap): void
    {
        $elements = [$node];
        while ($elements !== []) {
            $element = array_pop($elements);
            if ($element instanceof DOMElement) {
                foreach (['id', 'embed', 'link'] as $attribute) {
                    $oldId = $element->getAttributeNS(self::RELATIONSHIP_NS, $attribute);
                    if (isset($relationshipMap[$oldId])) {
                        $element->setAttributeNS(
                            self::RELATIONSHIP_NS,
                            'r:'.$attribute,
                            $relationshipMap[$oldId]
                        );
                    }
                }
            }
            foreach ($element->childNodes as $child) {
                $elements[] = $child;
            }
        }
    }

    private function mergeStyles(ZipArchive $master, ZipArchive $generated): void
    {
        $generatedXml = $generated->getFromName('word/styles.xml');
        $masterXml = $master->getFromName('word/styles.xml');
        if ($generatedXml !== false && $masterXml !== false) {
            $generatedStyles = $this->loadXml($generatedXml, 'Style hasil render');
            $masterStyles = $this->loadXml($masterXml, 'Style master Word');
            $targetRoot = $masterStyles->documentElement;
            if ($targetRoot === null) {
                throw new RuntimeException('Daftar style master Word tidak ditemukan.');
            }

            $existingIds = [];
            foreach ($masterStyles->getElementsByTagNameNS(self::WORD_NS, 'style') as $style) {
                $existingIds[$style->getAttributeNS(self::WORD_NS, 'styleId')] = true;
            }
            foreach ($generatedStyles->getElementsByTagNameNS(self::WORD_NS, 'style') as $style) {
                $styleId = $style->getAttributeNS(self::WORD_NS, 'styleId');
                if ($styleId !== '' && ! isset($existingIds[$styleId])) {
                    $targetRoot->appendChild($masterStyles->importNode($style, true));
                    $existingIds[$styleId] = true;
                }
            }

            $xml = $masterStyles->saveXML();
            if ($xml === false || ! $master->addFromString('word/styles.xml', $xml)) {
                throw new RuntimeException('Style dokumen Word tidak dapat disimpan ke master.');
            }
        }

        $numbering = $generated->getFromName('word/numbering.xml');
        if ($numbering !== false && ! $master->addFromString('word/numbering.xml', $numbering)) {
            throw new RuntimeException('Penomoran dokumen Word tidak dapat disimpan ke master.');
        }
    }

    private function mergeContentTypes(
        ZipArchive $master,
        DOMDocument $masterTypes,
        DOMDocument $generatedTypes
    ): void {
        $targetRoot = $masterTypes->documentElement;
        if ($targetRoot === null) {
            throw new RuntimeException('Tipe konten master Word tidak valid.');
        }

        foreach ($generatedTypes->getElementsByTagNameNS(self::CONTENT_TYPE_NS, 'Default') as $sourceDefault) {
            $extension = strtolower($sourceDefault->getAttribute('Extension'));
            if ($extension === '' || $this->defaultByExtension($masterTypes, $extension) !== null) {
                continue;
            }
            $targetRoot->appendChild($masterTypes->importNode($sourceDefault, true));
        }

        $xml = $masterTypes->saveXML();
        if ($xml === false || ! $master->addFromString('[Content_Types].xml', $xml)) {
            throw new RuntimeException('Tipe konten dokumen Word tidak dapat disimpan.');
        }
    }

    private function copyContentType(
        DOMDocument $masterTypes,
        DOMDocument $generatedTypes,
        string $sourcePart,
        string $targetPart
    ): void {
        $sourceName = '/'.$sourcePart;
        $targetName = '/'.$targetPart;
        foreach ($generatedTypes->getElementsByTagNameNS(self::CONTENT_TYPE_NS, 'Override') as $override) {
            if ($override->getAttribute('PartName') === $sourceName) {
                $copy = $masterTypes->importNode($override, true);
                if ($copy instanceof DOMElement) {
                    $copy->setAttribute('PartName', $targetName);
                    $masterTypes->documentElement?->appendChild($copy);
                }

                return;
            }
        }

        $extension = strtolower(pathinfo($sourcePart, PATHINFO_EXTENSION));
        $sourceDefault = $this->defaultByExtension($generatedTypes, $extension);
        if ($sourceDefault !== null && $this->defaultByExtension($masterTypes, $extension) === null) {
            $masterTypes->documentElement?->appendChild($masterTypes->importNode($sourceDefault, true));
        }
    }

    private function relationshipById(DOMDocument $relationships, string $id): ?DOMElement
    {
        foreach ($relationships->getElementsByTagNameNS(self::PACKAGE_RELATIONSHIP_NS, 'Relationship') as $relationship) {
            if ($relationship->getAttribute('Id') === $id) {
                return $relationship;
            }
        }

        return null;
    }

    private function defaultByExtension(DOMDocument $types, string $extension): ?DOMElement
    {
        foreach ($types->getElementsByTagNameNS(self::CONTENT_TYPE_NS, 'Default') as $default) {
            if (strtolower($default->getAttribute('Extension')) === $extension) {
                return $default;
            }
        }

        return null;
    }

    private function resolvePackagePath(string $target): string
    {
        $path = str_starts_with($target, '/') ? substr($target, 1) : 'word/'.$target;
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);

                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    private function newPackageTarget(string $sourcePart, int $sequence): string
    {
        $relativePath = substr($sourcePart, strlen('word/'));
        $directory = dirname($relativePath);
        $filename = 'sevars-'.$sequence.'-'.basename($relativePath);

        return 'word/'.($directory === '.' ? '' : $directory.'/').$filename;
    }

    private function loadXml(string|false $xml, string $description): DOMDocument
    {
        if (! is_string($xml)) {
            throw new RuntimeException("{$description} tidak dapat dibaca.");
        }

        $document = new DOMDocument;
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException("{$description} tidak valid.");
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        return $document;
    }
}
