<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;
use ZipArchive;

class OutgoingLetterMasterTemplateService
{
    /**
     * @var array<string, string>
     */
    private const FILES = [
        'surat-dispensasi' => 'Format Dispensasi.docx',
        'surat-edaran' => 'Format Edaran.docx',
        'surat-keterangan-siswa' => 'Format Keterangan Siswa.docx',
        'surat-permohonan' => 'Format Permohonan.docx',
        'surat-perjalanan-dinas' => 'Format SPPD.docx',
        'surat-izin' => 'Format Surat Izin.docx',
        'surat-keterangan-bekerja' => 'Format Surat Keterangan Bekerja.docx',
        'surat-perintah' => 'Format Surat Perintah.docx',
        'surat-undangan' => 'Format Undangan.docx',
    ];

    /**
     * @var array<string, array{title: string, variants: list<array{id: string, label: string}>}>
     */
    private const MULTI_FORM_TEMPLATES = [
        'surat-dispensasi' => [
            'title' => 'SURAT DISPENSASI',
            'variants' => [
                ['id' => 'individu', 'label' => 'Format individu'],
                ['id' => 'tabel', 'label' => 'Format tabel'],
            ],
        ],
        'surat-perintah' => [
            'title' => 'SURAT PERINTAH',
            'variants' => [
                ['id' => 'individu', 'label' => 'Format individu'],
                ['id' => 'tabel', 'label' => 'Format tabel'],
            ],
        ],
    ];

    public function pathForKey(?string $key): ?string
    {
        if ($key === null || ! isset(self::FILES[$key])) {
            return null;
        }

        return storage_path('app/templates/word/'.self::FILES[$key]);
    }

    public function documentForKey(?string $key): string
    {
        $path = $this->pathForKey($key);
        if ($path === null) {
            throw new RuntimeException('Master Word untuk template yang dipilih tidak ditemukan.');
        }

        $document = file_get_contents($path);
        if ($document === false) {
            throw new RuntimeException("Master Word untuk template '{$key}' tidak dapat dibaca.");
        }

        return $document;
    }

    public function filenameForKey(?string $key): ?string
    {
        return $key !== null ? (self::FILES[$key] ?? null) : null;
    }

    public function keyForTemplate(?string $key, ?string $templatePath = null): ?string
    {
        if (($key === null || ! isset(self::FILES[$key])) && $templatePath !== null) {
            $filename = basename(str_replace('\\', '/', $templatePath));
            $key = array_search($filename, self::FILES, true) ?: $key;
        }

        return $key !== null && isset(self::FILES[$key]) ? $key : null;
    }

    public function documentVariantsForTemplate(?string $key, ?string $templatePath = null): array
    {
        $key = $this->keyForTemplate($key, $templatePath);
        $definition = $key !== null ? (self::MULTI_FORM_TEMPLATES[$key] ?? null) : null;
        $path = $this->pathForKey($key);
        if ($definition === null || $path === null || ! is_file($path)) {
            return [];
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master Word tidak dapat dibuka untuk membaca variasi dokumen.');
        }

        try {
            $document = $this->loadXml($zip->getFromName('word/document.xml'), 'Variasi master Word');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $pageBreakCount = 0;
            foreach ($document->getElementsByTagNameNS($wordNamespace, 'br') as $break) {
                if ($break instanceof DOMElement && $break->getAttributeNS($wordNamespace, 'type') === 'page') {
                    $pageBreakCount++;
                }
            }

            $titleCount = 0;
            foreach ($document->getElementsByTagNameNS($wordNamespace, 'p') as $paragraph) {
                if ($paragraph instanceof DOMElement
                    && $this->normalizeWordText($this->wordText($paragraph)) === $definition['title']) {
                    $titleCount++;
                }
            }

            return $pageBreakCount > 0 && $titleCount > 1 ? $definition['variants'] : [];
        } finally {
            $zip->close();
        }
    }

    public function htmlForTemplate(
        ?string $key,
        ?string $templatePath = null,
        ?string $variant = null
    ): ?string {
        $key = $this->keyForTemplate($key, $templatePath);
        $html = $this->htmlForKey($key);
        if ($html === null) {
            return null;
        }

        $variants = $this->documentVariantsForTemplate($key);
        if ($variants === []) {
            return $html;
        }

        $variant ??= $variants[0]['id'];
        if (! in_array($variant, array_column($variants, 'id'), true)) {
            throw new RuntimeException('Variasi dokumen master Word tidak dikenal.');
        }

        return $this->htmlForVariant($html, $key, $variant);
    }

    public function headerHtmlForTemplate(?string $key, ?string $templatePath = null): string
    {
        return $this->headerHtmlForKey($this->keyForTemplate($key, $templatePath));
    }

    /**
     * @return array{
     *     width_mm: float,
     *     height_mm: float,
     *     margin_top_mm: float,
     *     margin_right_mm: float,
     *     margin_bottom_mm: float,
     *     margin_left_mm: float,
     *     header_distance_mm: float,
     *     header_top_mm: float,
     *     header_left_mm: float,
     *     header_height_mm: float,
     *     default_font_family: string,
     *     default_font_size_pt: float,
     *     default_line_height: float,
     *     orientation: string,
     *     paper_size: string
     * }|null
     */
    public function pageSetupForTemplate(?string $key, ?string $templatePath = null): ?array
    {
        $path = $this->pathForKey($this->keyForTemplate($key, $templatePath));
        if ($path === null) {
            return null;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master Word tidak dapat dibuka untuk membaca ukuran halaman.');
        }

        try {
            $document = $this->loadXml($zip->getFromName('word/document.xml'), 'Pengaturan halaman master Word');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $sections = $document->getElementsByTagNameNS($wordNamespace, 'sectPr');
            $section = $sections->item($sections->length - 1);
            if (! $section instanceof DOMElement) {
                throw new RuntimeException('Pengaturan halaman pada master Word tidak ditemukan.');
            }

            $pageSize = $section->getElementsByTagNameNS($wordNamespace, 'pgSz')->item(0);
            $margins = $section->getElementsByTagNameNS($wordNamespace, 'pgMar')->item(0);
            if (! $pageSize instanceof DOMElement || ! $margins instanceof DOMElement) {
                throw new RuntimeException('Ukuran atau margin halaman pada master Word tidak ditemukan.');
            }

            $width = $this->twipsToMillimeters($pageSize->getAttributeNS($wordNamespace, 'w'));
            $height = $this->twipsToMillimeters($pageSize->getAttributeNS($wordNamespace, 'h'));
            if ($width <= 0 || $height <= 0) {
                throw new RuntimeException('Ukuran halaman pada master Word tidak valid.');
            }

            $stylesXml = $zip->getFromName('word/styles.xml');
            $styles = is_string($stylesXml) ? $this->loadXml($stylesXml, 'Gaya master Word') : null;
            $defaults = $styles !== null ? $this->defaultDocumentFormatting($styles) : [
                'font_family' => 'Times New Roman',
                'font_size_pt' => 12.0,
                'line_height' => 1.0,
            ];

            $orientation = $pageSize->getAttributeNS($wordNamespace, 'orient');
            if (! in_array($orientation, ['portrait', 'landscape'], true)) {
                $orientation = $width > $height ? 'landscape' : 'portrait';
            }

            $paperSize = 'custom';
            if (abs(min($width, $height) - 210) < 1 && abs(max($width, $height) - 297) < 1) {
                $paperSize = 'a4';
            } elseif (abs(min($width, $height) - 215) < 1 && abs(max($width, $height) - 330) < 1) {
                $paperSize = 'folio';
            }

            $marginTop = $this->twipsToMillimeters($margins->getAttributeNS($wordNamespace, 'top'));
            $marginLeft = $this->twipsToMillimeters($margins->getAttributeNS($wordNamespace, 'left'));
            $headerDistance = $this->twipsToMillimeters($margins->getAttributeNS($wordNamespace, 'header'));
            $headerPosition = $this->headerAnchorPosition($zip, $headerDistance, $marginTop, $marginLeft);

            return [
                'width_mm' => $width,
                'height_mm' => $height,
                'margin_top_mm' => $marginTop,
                'margin_right_mm' => $this->twipsToMillimeters($margins->getAttributeNS($wordNamespace, 'right')),
                'margin_bottom_mm' => $this->twipsToMillimeters($margins->getAttributeNS($wordNamespace, 'bottom')),
                'margin_left_mm' => $marginLeft,
                'header_distance_mm' => $headerDistance,
                'header_top_mm' => $headerPosition['top_mm'],
                'header_left_mm' => $headerPosition['left_mm'],
                'header_height_mm' => $headerPosition['height_mm'],
                'default_font_family' => $defaults['font_family'],
                'default_font_size_pt' => $defaults['font_size_pt'],
                'default_line_height' => $defaults['line_height'],
                'orientation' => $orientation,
                'paper_size' => $paperSize,
            ];
        } finally {
            $zip->close();
        }
    }

    public function headerHtmlForKey(?string $key): string
    {
        $path = $this->pathForKey($key);
        if ($path === null || ! is_file($path)) {
            return '';
        }

        $packageHeader = $this->packageHeaderHtml($path);
        if ($packageHeader !== null) {
            return $packageHeader;
        }

        $document = IOFactory::load($path);
        $section = $document->getSections()[0] ?? null;
        $headers = $section?->getHeaders() ?? [];
        $header = array_values($headers)[0] ?? null;
        if ($section === null || $header === null) {
            return '';
        }

        $sectionElements = $section->getElements();
        $elementsProperty = new \ReflectionProperty(AbstractContainer::class, 'elements');
        $elementsProperty->setAccessible(true);
        $elementsProperty->setValue($section, $header->getElements());

        try {
            return $this->convertDocument($document, $path, $key);
        } finally {
            $elementsProperty->setValue($section, $sectionElements);
        }
    }

    /**
     * @return array{font_family: string, font_size_pt: float, line_height: float}
     */
    private function defaultDocumentFormatting(DOMDocument $styles): array
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $style = $this->defaultParagraphStyle($styles);
        $fontFamily = 'Times New Roman';
        $fontSize = 12.0;
        $lineHeight = 1.0;

        if ($style === null) {
            return ['font_family' => $fontFamily, 'font_size_pt' => $fontSize, 'line_height' => $lineHeight];
        }

        $runProperties = $style->getElementsByTagNameNS($wordNamespace, 'rPr')->item(0);
        if ($runProperties instanceof DOMElement) {
            $fonts = $runProperties->getElementsByTagNameNS($wordNamespace, 'rFonts')->item(0);
            if ($fonts instanceof DOMElement) {
                $fontFamily = $fonts->getAttributeNS($wordNamespace, 'ascii')
                    ?: $fonts->getAttributeNS($wordNamespace, 'hAnsi')
                    ?: $fontFamily;
            }

            $size = $runProperties->getElementsByTagNameNS($wordNamespace, 'sz')->item(0);
            if ($size instanceof DOMElement && is_numeric($size->getAttributeNS($wordNamespace, 'val'))) {
                $fontSize = (float) $size->getAttributeNS($wordNamespace, 'val') / 2;
            }
        }

        $paragraphProperties = $style->getElementsByTagNameNS($wordNamespace, 'pPr')->item(0);
        $spacing = $paragraphProperties instanceof DOMElement
            ? $paragraphProperties->getElementsByTagNameNS($wordNamespace, 'spacing')->item(0)
            : null;
        if ($spacing instanceof DOMElement
            && is_numeric($spacing->getAttributeNS($wordNamespace, 'line'))
            && ($spacing->getAttributeNS($wordNamespace, 'lineRule') ?: 'auto') === 'auto') {
            $lineHeight = max(0.5, (float) $spacing->getAttributeNS($wordNamespace, 'line') / 240);
        }

        return [
            'font_family' => $fontFamily,
            'font_size_pt' => $fontSize,
            'line_height' => $lineHeight,
        ];
    }

    private function twipsToMillimeters(string $twips): float
    {
        return is_numeric($twips) ? round(((float) $twips * 25.4) / 1440, 3) : 0.0;
    }

    /**
     * @return array{top_mm: float, left_mm: float, height_mm: float}
     */
    private function headerAnchorPosition(
        ZipArchive $zip,
        float $headerDistance,
        float $marginTop,
        float $marginLeft
    ): array {
        $headerPath = $this->defaultHeaderPath($zip);
        if ($headerPath === null) {
            return ['top_mm' => $headerDistance, 'left_mm' => $marginLeft, 'height_mm' => 0.0];
        }

        $header = $this->loadXml($zip->getFromName($headerPath), 'Posisi kop master Word');
        $drawingNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing';
        $anchor = $header->getElementsByTagNameNS($drawingNamespace, 'anchor')->item(0);
        if (! $anchor instanceof DOMElement) {
            return ['top_mm' => $headerDistance, 'left_mm' => $marginLeft, 'height_mm' => 0.0];
        }

        $extent = $anchor->getElementsByTagNameNS($drawingNamespace, 'extent')->item(0);
        $heightMm = $extent instanceof DOMElement && is_numeric($extent->getAttribute('cy'))
            ? round(((float) $extent->getAttribute('cy') * 25.4) / 914400, 3)
            : 0.0;
        $vertical = $anchor->getElementsByTagNameNS($drawingNamespace, 'positionV')->item(0);
        $horizontal = $anchor->getElementsByTagNameNS($drawingNamespace, 'positionH')->item(0);
        $verticalOffset = $vertical instanceof DOMElement
            ? $vertical->getElementsByTagNameNS($drawingNamespace, 'posOffset')->item(0)
            : null;
        $horizontalOffset = $horizontal instanceof DOMElement
            ? $horizontal->getElementsByTagNameNS($drawingNamespace, 'posOffset')->item(0)
            : null;
        $verticalBase = $vertical instanceof DOMElement
            ? match ($vertical->getAttribute('relativeFrom')) {
                'page' => 0.0,
                'margin' => max(0, $marginTop),
                default => $headerDistance,
            }
        : $headerDistance;
        $verticalMillimeters = $verticalOffset instanceof DOMElement && is_numeric($verticalOffset->textContent)
            ? ((float) $verticalOffset->textContent * 25.4) / 914400
            : 0.0;
        $horizontalOffsetMillimeters = $horizontalOffset instanceof DOMElement && is_numeric($horizontalOffset->textContent)
            ? ((float) $horizontalOffset->textContent * 25.4) / 914400
            : 0.0;
        $horizontalBase = $horizontal instanceof DOMElement && $horizontal->getAttribute('relativeFrom') === 'page'
            ? 0.0
            : $marginLeft;

        return [
            'top_mm' => round($verticalBase + $verticalMillimeters, 3),
            'left_mm' => round($horizontalBase + $horizontalOffsetMillimeters, 3),
            'height_mm' => $heightMm,
        ];
    }

    private function packageHeaderHtml(string $path): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master Word tidak dapat dibuka untuk membaca kop surat.');
        }

        try {
            $headerPath = $this->defaultHeaderPath($zip);
            if ($headerPath === null) {
                return null;
            }

            $header = $this->loadXml($zip->getFromName($headerPath), 'Kop master Word');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $textBox = $header->getElementsByTagNameNS($wordNamespace, 'txbxContent')->item(0);
            if (! $textBox instanceof DOMElement) {
                return null;
            }

            $stylesXml = $zip->getFromName('word/styles.xml');
            $styles = is_string($stylesXml) ? $this->loadXml($stylesXml, 'Gaya kop master Word') : null;
            $paragraphs = '';
            foreach ($textBox->getElementsByTagNameNS($wordNamespace, 'p') as $paragraph) {
                if ($paragraph instanceof DOMElement) {
                    $paragraphs .= $this->renderWordParagraph($paragraph, $styles);
                }
            }

            $image = $this->packageHeaderImage($zip, $headerPath, $header);
            if ($image === '') {
                return $paragraphs;
            }

            return '<table style="width:100%;border:0;border-collapse:collapse;table-layout:fixed;margin:0">'
                .'<tbody><tr>'
                .'<td style="width:24mm;border:0;padding:0;vertical-align:middle;text-align:center">'.$image.'</td>'
                .'<td style="border:0;padding:0 0 0 2mm;vertical-align:middle;text-align:center">'
                .$paragraphs
                .'</td></tr><tr><td colspan="2" style="height:3px;border-top:1px solid #000;'
                .'border-bottom:2px solid #000;padding:0;line-height:0"></td></tr></tbody></table>';
        } finally {
            $zip->close();
        }
    }

    private function defaultHeaderPath(ZipArchive $zip): ?string
    {
        $document = $this->loadXml($zip->getFromName('word/document.xml'), 'Isi master Word');
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $sections = $document->getElementsByTagNameNS($wordNamespace, 'sectPr');
        $section = $sections->item($sections->length - 1);
        if (! $section instanceof DOMElement) {
            return null;
        }

        $defaultReference = null;
        $fallbackReference = null;
        foreach ($section->getElementsByTagNameNS($wordNamespace, 'headerReference') as $reference) {
            if (! $reference instanceof DOMElement) {
                continue;
            }
            $fallbackReference ??= $reference;
            if ($reference->getAttributeNS($wordNamespace, 'type') === 'default') {
                $defaultReference = $reference;
                break;
            }
        }

        $reference = $defaultReference ?? $fallbackReference;
        if (! $reference instanceof DOMElement) {
            return null;
        }

        $relationshipId = $reference->getAttributeNS(
            'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
            'id'
        );
        $relationships = $this->loadXml(
            $zip->getFromName('word/_rels/document.xml.rels'),
            'Relasi kop master Word'
        );
        foreach ($relationships->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/package/2006/relationships',
            'Relationship'
        ) as $relationship) {
            if ($relationship instanceof DOMElement
                && $relationship->getAttribute('Id') === $relationshipId
                && str_ends_with($relationship->getAttribute('Type'), '/header')) {
                return $this->resolvePackageTarget('word', $relationship->getAttribute('Target'));
            }
        }

        throw new RuntimeException('Relasi kop default pada master Word tidak ditemukan.');
    }

    private function packageHeaderImage(ZipArchive $zip, string $headerPath, DOMDocument $header): string
    {
        return $this->packageImage($zip, $headerPath, $header, 'flex:none');
    }

    private function packageImage(ZipArchive $zip, string $partPath, DOMNode $container, string $style): string
    {
        $blip = $container->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/drawingml/2006/main',
            'blip'
        )->item(0);
        if (! $blip instanceof DOMElement) {
            return '';
        }

        $relationshipId = $blip->getAttributeNS(
            'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
            'embed'
        );
        $relationshipPath = dirname($partPath).'/_rels/'.basename($partPath).'.rels';
        $relationshipsXml = $zip->getFromName($relationshipPath);
        if ($relationshipId === '' || ! is_string($relationshipsXml)) {
            return '';
        }

        $relationships = $this->loadXml($relationshipsXml, 'Relasi gambar kop master Word');
        foreach ($relationships->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/package/2006/relationships',
            'Relationship'
        ) as $relationship) {
            if ($relationship->getAttribute('Id') !== $relationshipId) {
                continue;
            }

            $imagePath = $this->resolvePackageTarget(dirname($partPath), $relationship->getAttribute('Target'));
            $image = $zip->getFromName($imagePath);
            if (! is_string($image)) {
                return '';
            }

            $mime = match (strtolower(pathinfo($imagePath, PATHINFO_EXTENSION))) {
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                default => 'application/octet-stream',
            };

            $pictureNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/picture';
            $drawingNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/main';
            $picture = $container->getElementsByTagNameNS($pictureNamespace, 'pic')->item(0);
            $pictureProperties = $picture instanceof DOMElement
                ? $picture->getElementsByTagNameNS($pictureNamespace, 'spPr')->item(0)
                : null;
            $extent = $pictureProperties instanceof DOMElement
                ? $pictureProperties->getElementsByTagNameNS($drawingNamespace, 'ext')->item(0)
                : null;

            if ($extent instanceof DOMElement
                && is_numeric($extent->getAttribute('cx'))
                && is_numeric($extent->getAttribute('cy'))
                && (float) $extent->getAttribute('cx') > 0
                && (float) $extent->getAttribute('cy') > 0) {
                $widthMm = ((float) $extent->getAttribute('cx') * 25.4) / 914400;
                $heightMm = ((float) $extent->getAttribute('cy') * 25.4) / 914400;
                $crop = $picture?->getElementsByTagNameNS($drawingNamespace, 'srcRect')->item(0);
                $cropRatio = static function (?DOMElement $crop, string $edge): float {
                    $value = $crop?->getAttribute($edge) ?? '';

                    return is_numeric($value) ? min(0.99, max(0.0, (float) $value / 100000)) : 0.0;
                };
                $leftCrop = $cropRatio($crop instanceof DOMElement ? $crop : null, 'l');
                $rightCrop = $cropRatio($crop instanceof DOMElement ? $crop : null, 'r');
                $topCrop = $cropRatio($crop instanceof DOMElement ? $crop : null, 't');
                $bottomCrop = $cropRatio($crop instanceof DOMElement ? $crop : null, 'b');
                if ($leftCrop + $rightCrop >= 0.99 || $topCrop + $bottomCrop >= 0.99) {
                    throw new RuntimeException('Pemotongan logo pada master Word tidak valid.');
                }

                $imageWidthMm = $widthMm / (1 - $leftCrop - $rightCrop);
                $imageHeightMm = $heightMm / (1 - $topCrop - $bottomCrop);
                $display = str_contains($style, 'display:block') ? 'block' : 'inline-block';
                $wrapperStyle = sprintf(
                    'display:%s;position:relative;overflow:hidden;vertical-align:middle;line-height:0;'
                        .'width:%.3fmm;height:%.3fmm;flex:none',
                    $display,
                    $widthMm,
                    $heightMm
                );
                $imageStyle = sprintf(
                    'position:absolute;display:block;max-width:none;width:%.3fmm;height:%.3fmm;left:%.3fmm;top:%.3fmm',
                    $imageWidthMm,
                    $imageHeightMm,
                    -$imageWidthMm * $leftCrop,
                    -$imageHeightMm * $topCrop
                );

                return '<span style="'.$wrapperStyle.'"><img src="data:'.$mime.';base64,'
                    .base64_encode($image).'" alt="" style="'.$imageStyle.'"></span>';
            }

            return '<img src="data:'.$mime.';base64,'.base64_encode($image)
                .'" alt="" style="'.htmlspecialchars($style, ENT_QUOTES, 'UTF-8').'">';
        }

        return '';
    }

    private function resolvePackageTarget(string $baseDirectory, string $target): string
    {
        $path = str_starts_with($target, '/') ? substr($target, 1) : trim($baseDirectory.'/'.$target, '/');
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

    public function htmlForKey(?string $key): ?string
    {
        $path = $this->pathForKey($key);
        if ($path === null) {
            return null;
        }
        if (! is_file($path)) {
            throw new RuntimeException("Master Word untuk template '{$key}' tidak ditemukan.");
        }

        return $this->convertDocument(IOFactory::load($path), $path, $key);
    }

    private function htmlForVariant(string $html, string $key, string $variant): string
    {
        $definition = self::MULTI_FORM_TEMPLATES[$key] ?? null;
        if ($definition === null) {
            throw new RuntimeException('Variasi dokumen master Word tidak tersedia.');
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',
                LIBXML_NONET | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $body = $document->getElementsByTagName('body')->item(0);
        if (! $loaded || $body === null) {
            throw new RuntimeException('Isi variasi dokumen master Word tidak dapat dibaca.');
        }

        $titles = [];
        foreach ($body->getElementsByTagName('p') as $paragraph) {
            if ($this->normalizeWordText($paragraph->textContent) === $definition['title']) {
                $titles[] = $paragraph;
            }
        }
        if (count($titles) < 2) {
            throw new RuntimeException('Batas variasi dokumen tidak ditemukan pada master Word.');
        }

        $ancestors = [];
        for ($node = $titles[0]; $node !== null; $node = $node->parentNode) {
            $ancestors[] = $node;
        }
        $commonAncestor = null;
        for ($node = $titles[1]; $node !== null; $node = $node->parentNode) {
            foreach ($ancestors as $ancestor) {
                if ($node === $ancestor) {
                    $commonAncestor = $node;
                    break 2;
                }
            }
        }
        if ($commonAncestor === null) {
            throw new RuntimeException('Struktur variasi dokumen master Word tidak valid.');
        }

        $secondTitleBranch = $this->branchBelowAncestor($commonAncestor, $titles[1]);
        $splitIndex = null;
        foreach ($commonAncestor->childNodes as $index => $child) {
            if ($child === $secondTitleBranch) {
                $splitIndex = $index;
                break;
            }
        }
        if ($splitIndex === null) {
            throw new RuntimeException('Batas variasi dokumen master Word tidak dapat ditentukan.');
        }

        $selectFirst = $variant === self::MULTI_FORM_TEMPLATES[$key]['variants'][0]['id'];
        $variantContent = $document->createElement('div');
        foreach ($commonAncestor->childNodes as $index => $child) {
            if (($selectFirst && $index >= $splitIndex) || (! $selectFirst && $index < $splitIndex)) {
                continue;
            }
            if ($selectFirst
                && $child instanceof DOMElement
                && str_contains(strtolower($child->getAttribute('style')), 'page-break-before')) {
                continue;
            }

            $variantContent->appendChild($child->cloneNode(true));
        }

        $this->trimLeadingBlankParagraphs($variantContent);
        $this->trimTrailingBlankParagraphs($variantContent);

        return $this->serializeChildren($document, $variantContent);
    }

    private function branchBelowAncestor(DOMNode $ancestor, DOMNode $node): DOMNode
    {
        while ($node->parentNode !== null && $node->parentNode !== $ancestor) {
            $node = $node->parentNode;
        }

        if ($node->parentNode !== $ancestor) {
            throw new RuntimeException('Struktur variasi dokumen master Word tidak valid.');
        }

        return $node;
    }

    private function normalizeWordText(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    private function convertDocument(PhpWord $document, string $path, ?string $key): string
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'sevars-master-html-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Berkas sementara untuk membaca master Word tidak dapat dibuat.');
        }

        try {
            IOFactory::createWriter($document, 'HTML')->save($temporaryPath);
            $html = file_get_contents($temporaryPath);
            if ($html === false) {
                throw new RuntimeException("Isi master Word '{$key}' tidak dapat dikonversi ke editor.");
            }

            $htmlDocument = new DOMDocument('1.0', 'UTF-8');
            $previousErrorMode = libxml_use_internal_errors(true);
            try {
                $loaded = $htmlDocument->loadHTML(
                    '<?xml encoding="UTF-8">'.$html,
                    LIBXML_NONET | LIBXML_HTML_NODEFDTD
                );
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previousErrorMode);
            }

            $body = $htmlDocument->getElementsByTagName('body')->item(0);
            if (! $loaded || $body === null) {
                throw new RuntimeException("Isi master Word '{$key}' tidak dapat dikonversi ke editor.");
            }

            $content = $this->pageContent($body);
            if ($content === null) {
                throw new RuntimeException("Isi master Word '{$key}' tidak dapat dibaca untuk editor.");
            }

            if ($key !== 'surat-perjalanan-dinas') {
                $this->applyWordParagraphFormatting($htmlDocument, $content, $path, $key);
                $this->structureLetterFieldParagraphs($htmlDocument, $content);
            }

            if ($key === 'surat-perjalanan-dinas') {
                $this->keepSppdSignerUnwrapped($content);
                $this->applySppdTableFormatting($content, $path);
                $this->restoreSppdBodyLetterhead($htmlDocument, $content, $path);
                $this->trimBlankParagraphsAfterSppdLetterhead($content);
            }

            $this->trimBlankParagraphsAfterLetterFields($content);
            $this->trimLeadingBlankParagraphs($content);
            $this->trimTrailingBlankParagraphs($content);

            return $this->serializeChildren($htmlDocument, $content);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function applyWordParagraphFormatting(
        DOMDocument $htmlDocument,
        DOMNode $content,
        string $path,
        ?string $key
    ): void {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master Word tidak dapat dibuka untuk membaca format paragraf.');
        }

        try {
            $source = $this->loadXml($zip->getFromName('word/document.xml'), 'Paragraf master Word');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $sourceBody = $source->getElementsByTagNameNS($wordNamespace, 'body')->item(0);
            if (! $sourceBody instanceof DOMElement) {
                throw new RuntimeException('Paragraf isi master Word tidak ditemukan.');
            }

            $sourceParagraphs = $sourceBody->getElementsByTagNameNS($wordNamespace, 'p');
            $renderedParagraphs = $content->getElementsByTagName('p');
            if ($sourceParagraphs->length !== $renderedParagraphs->length) {
                throw new RuntimeException("Paragraf master Word '{$key}' tidak sejajar dengan hasil konversi.");
            }

            for ($index = 0; $index < $sourceParagraphs->length; $index++) {
                $sourceParagraph = $sourceParagraphs->item($index);
                $renderedParagraph = $renderedParagraphs->item($index);
                if (! $sourceParagraph instanceof DOMElement || ! $renderedParagraph instanceof DOMElement) {
                    continue;
                }

                $paragraphProperties = $sourceParagraph->getElementsByTagNameNS($wordNamespace, 'pPr')->item(0);
                if (! $paragraphProperties instanceof DOMElement) {
                    continue;
                }

                $styles = [];
                $spacing = $paragraphProperties->getElementsByTagNameNS($wordNamespace, 'spacing')->item(0);
                if ($spacing instanceof DOMElement) {
                    $line = $spacing->getAttributeNS($wordNamespace, 'line');
                    $lineRule = $spacing->getAttributeNS($wordNamespace, 'lineRule') ?: 'auto';
                    if (is_numeric($line) && $lineRule === 'auto') {
                        $styles[] = 'line-height:'.max(0.5, (float) $line / 240);
                    } elseif (is_numeric($line) && $lineRule === 'exact') {
                        $styles[] = 'line-height:'.round((float) $line / 20, 2).'pt';
                    }

                    foreach (['before' => 'margin-top', 'after' => 'margin-bottom'] as $attribute => $property) {
                        $value = $spacing->getAttributeNS($wordNamespace, $attribute);
                        if (is_numeric($value)) {
                            $styles[] = $property.':'.round((float) $value / 20, 2).'pt';
                        }
                    }
                }

                $indent = $paragraphProperties->getElementsByTagNameNS($wordNamespace, 'ind')->item(0);
                if ($indent instanceof DOMElement) {
                    foreach (['left' => 'margin-left', 'right' => 'margin-right'] as $attribute => $property) {
                        $value = $indent->getAttributeNS($wordNamespace, $attribute);
                        if (is_numeric($value)) {
                            $styles[] = $property.':'.round(max(0, (float) $value) / 20, 2).'pt';
                        }
                    }

                    $firstLine = $indent->getAttributeNS($wordNamespace, 'firstLine');
                    $hanging = $indent->getAttributeNS($wordNamespace, 'hanging');
                    if (is_numeric($firstLine)) {
                        $styles[] = 'text-indent:'.round((float) $firstLine / 20, 2).'pt';
                    } elseif (is_numeric($hanging)) {
                        $styles[] = 'text-indent:-'.round((float) $hanging / 20, 2).'pt';
                    }
                }

                $justification = $paragraphProperties->getElementsByTagNameNS($wordNamespace, 'jc')->item(0);
                if ($justification instanceof DOMElement) {
                    $alignment = match ($justification->getAttributeNS($wordNamespace, 'val')) {
                        'left', 'start' => 'left',
                        'right', 'end' => 'right',
                        'both', 'distribute' => 'justify',
                        default => 'center',
                    };
                    $styles[] = 'text-align:'.$alignment;
                }

                if ($styles !== []) {
                    $existing = trim($renderedParagraph->getAttribute('style'));
                    $renderedParagraph->setAttribute(
                        'style',
                        rtrim($existing, ';').($existing === '' ? '' : ';').implode(';', $styles)
                    );
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function structureLetterFieldParagraphs(DOMDocument $document, DOMNode $content): void
    {
        $paragraphs = [];
        foreach ($content->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'p') {
                $paragraphs[] = $child;
            }
        }

        foreach (array_slice($paragraphs, 0, 20) as $paragraph) {
            $paragraphHtml = $document->saveHTML($paragraph);
            if ($paragraphHtml === false) {
                continue;
            }

            $plainText = preg_replace('/<\s*br\b[^>]*>/i', "\n", $paragraphHtml) ?? $paragraphHtml;
            $plainText = html_entity_decode(strip_tags($plainText), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $segments = preg_split('/(?=\b(?:Nomor|Lampiran|Perihal)\s*:)/iu', $plainText) ?: [];
            $rows = [];
            foreach ($segments as $segment) {
                if (! preg_match('/^\s*(Nomor|Lampiran|Perihal)\s*:\s*(.*?)\s*$/isu', $segment, $match)) {
                    if (trim($segment) !== '') {
                        $rows = [];
                        break;
                    }

                    continue;
                }

                $rows[] = [
                    'label' => $match[1],
                    'value' => trim(preg_replace('/[\t ]+/u', ' ', $match[2]) ?? $match[2]),
                ];
            }

            if ($rows === []) {
                continue;
            }

            $table = $document->createElement('table');
            $tableStyles = [
                'width:100%',
                'border:0',
                'border-collapse:collapse',
                'table-layout:fixed',
                'margin:0',
            ];
            $firstRun = $paragraph->getElementsByTagName('span')->item(0);
            if ($firstRun instanceof DOMElement && $firstRun->getAttribute('style') !== '') {
                $tableStyles[] = $firstRun->getAttribute('style');
            }
            if (preg_match('/(?:^|;)\s*line-height\s*:\s*([^;]+)/i', $paragraph->getAttribute('style'), $lineHeight)) {
                $tableStyles[] = 'line-height:'.trim($lineHeight[1]);
            }
            $table->setAttribute('style', implode(';', $tableStyles));

            $body = $document->createElement('tbody');
            foreach ($rows as $row) {
                $tableRow = $document->createElement('tr');
                $label = $document->createElement('td');
                $label->setAttribute('style', 'width:24mm;border:0;padding:0;vertical-align:top;white-space:nowrap');
                $label->appendChild($document->createTextNode($row['label']));
                $colon = $document->createElement('td');
                $colon->setAttribute('style', 'width:4mm;border:0;padding:0;vertical-align:top;text-align:center');
                $colon->appendChild($document->createTextNode(':'));
                $value = $document->createElement('td');
                $value->setAttribute('style', 'border:0;padding:0;vertical-align:top;overflow-wrap:anywhere');
                $value->appendChild($document->createTextNode($row['value']));
                $tableRow->appendChild($label);
                $tableRow->appendChild($colon);
                $tableRow->appendChild($value);
                $body->appendChild($tableRow);
            }
            $table->appendChild($body);
            $paragraph->parentNode?->insertBefore($table, $paragraph);
            $paragraph->parentNode?->removeChild($paragraph);
        }
    }

    private function trimTrailingBlankParagraphs(DOMNode $content): void
    {
        while ($content->lastChild !== null) {
            $last = $content->lastChild;
            if ($last instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $last->textContent)) === '') {
                $content->removeChild($last);

                continue;
            }

            if (! $last instanceof DOMElement || $last->localName !== 'p'
                || trim(str_replace("\u{00A0}", ' ', $last->textContent)) !== ''
                || preg_match('/(?:page-break|break)-(?:before|after)/i', $last->getAttribute('style'))
                || $last->getElementsByTagName('img')->length > 0
                || $last->getElementsByTagName('table')->length > 0
                || $last->getElementsByTagName('div')->length > 0) {
                break;
            }

            $content->removeChild($last);
        }
    }

    private function trimLeadingBlankParagraphs(DOMNode $content): void
    {
        while ($content->firstChild !== null) {
            $first = $content->firstChild;
            if ($first instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $first->textContent)) === '') {
                $content->removeChild($first);

                continue;
            }

            if (! $this->isBlankParagraph($first)) {
                break;
            }

            $content->removeChild($first);
        }
    }

    private function trimBlankParagraphsAfterSppdLetterhead(DOMNode $content): void
    {
        foreach ($content->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName !== 'table'
                || ! str_contains(
                    $this->normalizeLetterheadText($child->textContent),
                    'PEMERINTAHDAERAHPROVINSIJAWABARAT'
                )) {
                continue;
            }

            $next = $child->nextSibling;
            while ($next !== null) {
                $following = $next->nextSibling;
                if ($next instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $next->textContent)) === '') {
                    $content->removeChild($next);
                } elseif ($this->isBlankParagraph($next)) {
                    $content->removeChild($next);
                } else {
                    break;
                }
                $next = $following;
            }

            return;
        }
    }

    private function trimBlankParagraphsAfterLetterFields(DOMNode $content): void
    {
        foreach ($content->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName !== 'table') {
                continue;
            }

            $text = strtoupper($this->normalizeLetterheadText($child->textContent));
            if (! str_contains($text, 'PERIHAL')) {
                continue;
            }

            $next = $child->nextSibling;
            while ($next !== null) {
                $following = $next->nextSibling;
                if ($next instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $next->textContent)) === '') {
                    $content->removeChild($next);
                } elseif ($this->isBlankParagraph($next)) {
                    $content->removeChild($next);
                } else {
                    break;
                }
                $next = $following;
            }

            return;
        }
    }

    private function isBlankParagraph(DOMNode $node): bool
    {
        return $node instanceof DOMElement
            && $node->localName === 'p'
            && trim(str_replace("\u{00A0}", ' ', $node->textContent)) === ''
            && ! preg_match('/(?:page-break|break)-(?:before|after)/i', $node->getAttribute('style'))
            && $node->getElementsByTagName('img')->length === 0
            && $node->getElementsByTagName('table')->length === 0
            && $node->getElementsByTagName('div')->length === 0;
    }

    private function restoreSppdBodyLetterhead(
        DOMDocument $htmlDocument,
        DOMNode $content,
        string $path
    ): void {
        $letterhead = $this->sppdBodyLetterhead($path);
        $flattenedSourceText = $this->normalizeLetterheadText($letterhead['text']);
        $masterParagraph = null;
        foreach ($content->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName !== 'p') {
                continue;
            }

            if ($this->normalizeLetterheadText($child->textContent) === $flattenedSourceText) {
                $masterParagraph = $child;
                break;
            }
        }

        if ($masterParagraph === null) {
            throw new RuntimeException('Kop surat pada master SPPD tidak dapat dipasangkan ke isi dokumen.');
        }

        $fragmentDocument = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $fragmentDocument->loadHTML(
                '<?xml encoding="UTF-8"><div>'.$letterhead['html'].'</div>',
                LIBXML_NONET | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $fragmentWrapper = $loaded ? $fragmentDocument->getElementsByTagName('div')->item(0) : null;
        if (! $fragmentWrapper instanceof DOMElement) {
            throw new RuntimeException('Kop surat pada master SPPD tidak dapat dibentuk untuk editor.');
        }

        $fragment = $htmlDocument->createDocumentFragment();
        foreach ($fragmentWrapper->childNodes as $child) {
            $imported = $htmlDocument->importNode($child, true);
            if ($imported === false) {
                throw new RuntimeException('Struktur kop surat pada master SPPD tidak dapat disalin.');
            }
            $fragment->appendChild($imported);
        }

        $content->replaceChild($fragment, $masterParagraph);
    }

    private function keepSppdSignerUnwrapped(DOMNode $content): void
    {
        foreach ($content->getElementsByTagName('td') as $cell) {
            if (! $cell instanceof DOMElement
                || ! str_contains($this->normalizeLetterheadText($cell->textContent), 'DADANHERMAWAN,S.Pd.,M.T')) {
                continue;
            }

            $styles = rtrim(trim($cell->getAttribute('style')), ';');
            $cell->setAttribute(
                'style',
                ($styles === '' ? '' : $styles.';')
                    .'min-width:15rem;white-space:nowrap'
            );

            return;
        }
    }

    private function applySppdTableFormatting(DOMNode $content, string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master SPPD tidak dapat dibuka untuk membaca lebar tabel.');
        }

        try {
            $document = $this->loadXml($zip->getFromName('word/document.xml'), 'Tabel master SPPD');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $sourceBody = $document->getElementsByTagNameNS($wordNamespace, 'body')->item(0);
            if (! $sourceBody instanceof DOMElement) {
                throw new RuntimeException('Isi tabel master SPPD tidak ditemukan.');
            }

            $sourceTables = $sourceBody->getElementsByTagNameNS($wordNamespace, 'tbl');
            $renderedTables = $content->getElementsByTagName('table');
            if ($sourceTables->length !== $renderedTables->length) {
                throw new RuntimeException('Tabel master SPPD tidak sejajar dengan hasil konversi.');
            }

            for ($index = 0; $index < $sourceTables->length; $index++) {
                $sourceTable = $sourceTables->item($index);
                $renderedTable = $renderedTables->item($index);
                if (! $sourceTable instanceof DOMElement || ! $renderedTable instanceof DOMElement) {
                    continue;
                }

                $tableWidth = $sourceTable->getElementsByTagNameNS($wordNamespace, 'tblW')->item(0);
                $grid = $sourceTable->getElementsByTagNameNS($wordNamespace, 'tblGrid')->item(0);
                if (! $tableWidth instanceof DOMElement || ! $grid instanceof DOMElement
                    || $tableWidth->getAttributeNS($wordNamespace, 'type') !== 'dxa'
                    || ! is_numeric($tableWidth->getAttributeNS($wordNamespace, 'w'))) {
                    throw new RuntimeException('Ukuran grid tabel master SPPD tidak valid.');
                }

                $widthMm = (float) $tableWidth->getAttributeNS($wordNamespace, 'w') * 25.4 / 1440;
                $columnWidths = [];
                foreach ($grid->getElementsByTagNameNS($wordNamespace, 'gridCol') as $gridColumn) {
                    if (! $gridColumn instanceof DOMElement
                        || ! is_numeric($gridColumn->getAttributeNS($wordNamespace, 'w'))) {
                        throw new RuntimeException('Lebar kolom grid tabel master SPPD tidak valid.');
                    }

                    $columnWidths[] = (float) $gridColumn->getAttributeNS($wordNamespace, 'w') * 25.4 / 1440;
                }
                if ($columnWidths === []) {
                    throw new RuntimeException('Grid kolom tabel master SPPD kosong.');
                }

                $style = trim($renderedTable->getAttribute('style'));
                $style = preg_replace(
                    '/(?:^|;)\s*(?:width|table-layout|border-collapse)\s*:[^;]*/i',
                    '',
                    $style
                ) ?? $style;
                $style = trim($style, " \t\n\r\0\x0B;");
                $renderedTable->setAttribute(
                    'style',
                    ($style === '' ? '' : $style.';').sprintf(
                        'width:%.3fmm;table-layout:fixed;border-collapse:collapse',
                        $widthMm
                    )
                );

                foreach ($renderedTable->getElementsByTagName('tr') as $row) {
                    if (! $row instanceof DOMElement) {
                        continue;
                    }

                    $columnIndex = 0;
                    foreach ($row->childNodes as $cell) {
                        if (! $cell instanceof DOMElement || ! in_array($cell->localName, ['td', 'th'], true)) {
                            continue;
                        }

                        $columnSpan = max(1, (int) $cell->getAttribute('colspan'));
                        $spannedWidths = array_slice($columnWidths, $columnIndex, $columnSpan);
                        if (count($spannedWidths) !== $columnSpan) {
                            throw new RuntimeException('Rentang kolom tabel master SPPD tidak valid.');
                        }

                        $cellStyle = trim($cell->getAttribute('style'));
                        $cellStyle = preg_replace('/(?:^|;)\s*width\s*:[^;]*/i', '', $cellStyle) ?? $cellStyle;
                        $cellStyle = trim($cellStyle, " \t\n\r\0\x0B;");
                        $cell->setAttribute(
                            'style',
                            ($cellStyle === '' ? '' : $cellStyle.';')
                                .sprintf('width:%.3fmm', array_sum($spannedWidths))
                        );
                        $columnIndex += $columnSpan;
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{html: string, text: string}
     */
    private function sppdBodyLetterhead(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Master SPPD tidak dapat dibuka untuk membaca kop surat.');
        }

        try {
            $document = $this->loadXml($zip->getFromName('word/document.xml'), 'Isi master SPPD');
            $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
            $drawingNamespace = 'http://schemas.openxmlformats.org/drawingml/2006/main';
            $textBox = null;
            $drawing = null;

            foreach ($document->getElementsByTagNameNS($wordNamespace, 'drawing') as $candidate) {
                if (! $candidate instanceof DOMElement) {
                    continue;
                }

                foreach ($candidate->getElementsByTagNameNS($wordNamespace, 'txbxContent') as $box) {
                    if ($box instanceof DOMElement && trim($this->wordText($box)) !== '') {
                        $textBox = $box;
                        $drawing = $candidate;
                        break 2;
                    }
                }
            }

            if (! $textBox instanceof DOMElement || ! $drawing instanceof DOMElement) {
                throw new RuntimeException('Kop surat asli pada master SPPD tidak ditemukan.');
            }

            $paragraphs = '';
            $sourceText = '';
            $stylesXml = $zip->getFromName('word/styles.xml');
            $styles = is_string($stylesXml) ? $this->loadXml($stylesXml, 'Gaya kop master SPPD') : null;
            foreach ($textBox->getElementsByTagNameNS($wordNamespace, 'p') as $paragraph) {
                if (! $paragraph instanceof DOMElement) {
                    continue;
                }

                $text = $this->wordText($paragraph);
                $sourceText .= $text;
                if ($text === '') {
                    continue;
                }

                $paragraphs .= $this->renderWordParagraph($paragraph, $styles);
            }

            $image = $this->packageImage(
                $zip,
                'word/document.xml',
                $drawing,
                'display:block;width:80px;height:auto;max-width:100%'
            );
            if ($image === '') {
                throw new RuntimeException('Logo pada kop surat asli master SPPD tidak dapat dibaca.');
            }

            $hasDoubleRule = false;
            foreach ($drawing->getElementsByTagNameNS($drawingNamespace, 'ln') as $line) {
                if ($line instanceof DOMElement && in_array($line->getAttribute('cmpd'), ['thickThin', 'dbl'], true)) {
                    $hasDoubleRule = true;
                    break;
                }
            }
            if (! $hasDoubleRule) {
                throw new RuntimeException('Garis ganda pada kop surat asli master SPPD tidak ditemukan.');
            }

            return [
                'html' => '<table style="width:100%;border:0;border-collapse:collapse;table-layout:fixed;margin:0">'
                    .'<tbody><tr>'
                    .'<td style="width:80px;border:0;padding:0;vertical-align:middle">'.$image.'</td>'
                    .'<td style="border:0;padding:0 0 0 8px;vertical-align:middle;text-align:center">'
                    .$paragraphs
                    .'</td></tr><tr><td colspan="2" style="height:3px;border-top:1px solid #000;'
                    .'border-bottom:2px solid #000;padding:0;line-height:0"></td></tr></tbody></table>',
                'text' => $sourceText,
            ];
        } finally {
            $zip->close();
        }
    }

    private function wordText(DOMNode $node): string
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $text = '';
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== $wordNamespace) {
                continue;
            }

            if ($child->localName === 't') {
                $text .= $child->textContent;
            } elseif ($child->localName === 'tab') {
                $text .= "\t";
            } elseif (in_array($child->localName, ['br', 'cr'], true)) {
                $text .= "\n";
            } elseif (! in_array($child->localName, ['pPr', 'rPr'], true)) {
                $text .= $this->wordText($child);
            }
        }

        return $text;
    }

    private function renderWordParagraph(DOMElement $paragraph, ?DOMDocument $styles = null): string
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $paragraphProperties = null;
        foreach ($paragraph->childNodes as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === $wordNamespace && $child->localName === 'pPr') {
                $paragraphProperties = $child;
                break;
            }
        }

        $paragraphStyle = null;
        $styleId = $paragraphProperties?->getElementsByTagNameNS($wordNamespace, 'pStyle')->item(0);
        if ($styles !== null) {
            $paragraphStyle = $styleId instanceof DOMElement
                ? $this->paragraphStyleById($styles, $styleId->getAttributeNS($wordNamespace, 'val'))
                : $this->defaultParagraphStyle($styles);
        }

        $alignment = 'center';
        $justification = $paragraphProperties?->getElementsByTagNameNS($wordNamespace, 'jc')->item(0)
            ?? $paragraphStyle?->getElementsByTagNameNS($wordNamespace, 'jc')->item(0);
        if ($justification instanceof DOMElement) {
            $alignment = match ($justification->getAttributeNS($wordNamespace, 'val')) {
                'left', 'start' => 'left',
                'right', 'end' => 'right',
                'both', 'distribute' => 'justify',
                default => 'center',
            };
        }

        $styleProperties = $this->paragraphStyleRunProperties($paragraphStyle, $styles);
        $directProperties = $paragraphProperties?->getElementsByTagNameNS($wordNamespace, 'rPr')->item(0);
        if ($directProperties instanceof DOMElement) {
            $styleProperties[] = $directProperties;
        }
        $runStyles = [];
        foreach ($styleProperties as $properties) {
            $runStyles = array_merge($runStyles, $this->wordRunStyles($properties));
        }
        $paragraphStyleAttribute = htmlspecialchars(
            implode(';', array_unique($runStyles)),
            ENT_QUOTES,
            'UTF-8'
        );

        return '<p style="margin:0;text-align:'.$alignment.';line-height:1;font-family:Tahoma,sans-serif'
            .($paragraphStyleAttribute === '' ? '' : ';'.$paragraphStyleAttribute).'">'
            .$this->renderWordInlineNodes($paragraph)
            .'</p>';
    }

    private function paragraphStyleById(DOMDocument $styles, string $styleId): ?DOMElement
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        foreach ($styles->getElementsByTagNameNS($wordNamespace, 'style') as $style) {
            if ($style instanceof DOMElement
                && $style->getAttributeNS($wordNamespace, 'styleId') === $styleId) {
                return $style;
            }
        }

        return null;
    }

    private function defaultParagraphStyle(DOMDocument $styles): ?DOMElement
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        foreach ($styles->getElementsByTagNameNS($wordNamespace, 'style') as $style) {
            if ($style instanceof DOMElement
                && $style->getAttributeNS($wordNamespace, 'type') === 'paragraph'
                && $style->getAttributeNS($wordNamespace, 'default') === '1') {
                return $style;
            }
        }

        return null;
    }

    /**
     * @return list<DOMElement>
     */
    private function paragraphStyleRunProperties(?DOMElement $style, ?DOMDocument $styles): array
    {
        if ($style === null || $styles === null) {
            return [];
        }

        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $chain = [];
        $visited = [];
        $current = $style;
        while ($current instanceof DOMElement) {
            $id = $current->getAttributeNS($wordNamespace, 'styleId');
            if ($id === '' || isset($visited[$id])) {
                break;
            }
            $visited[$id] = true;
            $chain[] = $current;
            $basedOn = $current->getElementsByTagNameNS($wordNamespace, 'basedOn')->item(0);
            $current = $basedOn instanceof DOMElement
                ? $this->paragraphStyleById($styles, $basedOn->getAttributeNS($wordNamespace, 'val'))
                : null;
        }

        $properties = [];
        foreach (array_reverse($chain) as $styleElement) {
            foreach ($styleElement->childNodes as $child) {
                if ($child instanceof DOMElement
                    && $child->namespaceURI === $wordNamespace
                    && $child->localName === 'rPr') {
                    $properties[] = $child;
                    break;
                }
            }
        }

        return $properties;
    }

    private function renderWordInlineNodes(DOMNode $node): string
    {
        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $html = '';
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== $wordNamespace) {
                continue;
            }

            if ($child->localName === 't') {
                $html .= htmlspecialchars($child->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($child->localName === 'tab') {
                $html .= '&emsp;';
            } elseif (in_array($child->localName, ['br', 'cr'], true)) {
                $html .= '<br>';
            } elseif ($child->localName === 'r') {
                $runProperties = null;
                foreach ($child->childNodes as $runChild) {
                    if ($runChild instanceof DOMElement
                        && $runChild->namespaceURI === $wordNamespace
                        && $runChild->localName === 'rPr') {
                        $runProperties = $runChild;
                        break;
                    }
                }

                $runHtml = $this->renderWordInlineNodes($child);
                $styles = $this->wordRunStyles($runProperties);
                $html .= $styles === []
                    ? $runHtml
                    : '<span style="'.htmlspecialchars(implode(';', $styles), ENT_QUOTES, 'UTF-8').'">'.$runHtml.'</span>';
            } elseif (! in_array($child->localName, ['pPr', 'rPr'], true)) {
                $html .= $this->renderWordInlineNodes($child);
            }
        }

        return $html;
    }

    /**
     * @return list<string>
     */
    private function wordRunStyles(?DOMElement $properties): array
    {
        if ($properties === null) {
            return [];
        }

        $wordNamespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $styles = [];
        $font = $properties->getElementsByTagNameNS($wordNamespace, 'rFonts')->item(0);
        if ($font instanceof DOMElement) {
            $fontFamily = $font->getAttributeNS($wordNamespace, 'ascii')
                ?: $font->getAttributeNS($wordNamespace, 'hAnsi');
            if ($fontFamily !== '') {
                $styles[] = 'font-family:'.'"'.htmlspecialchars($fontFamily, ENT_QUOTES, 'UTF-8').'"';
            }
        }

        $size = $properties->getElementsByTagNameNS($wordNamespace, 'sz')->item(0);
        if ($size instanceof DOMElement && is_numeric($size->getAttributeNS($wordNamespace, 'val'))) {
            $styles[] = 'font-size:'.((float) $size->getAttributeNS($wordNamespace, 'val') / 2).'pt';
        }
        if ($this->wordPropertyEnabled($properties, 'b')) {
            $styles[] = 'font-weight:bold';
        }
        if ($this->wordPropertyEnabled($properties, 'i')) {
            $styles[] = 'font-style:italic';
        }

        return $styles;
    }

    private function wordPropertyEnabled(DOMElement $properties, string $property): bool
    {
        $element = $properties->getElementsByTagNameNS(
            'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
            $property
        )->item(0);
        if (! $element instanceof DOMElement) {
            return false;
        }

        return ! in_array(strtolower($element->getAttributeNS(
            'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
            'val'
        )), ['0', 'false', 'off', 'none'], true);
    }

    private function normalizeLetterheadText(string $text): string
    {
        return preg_replace('/[\s\x{00A0}]+/u', '', $text) ?? '';
    }

    public function isMasterDocument(?string $key): bool
    {
        return $key !== null && isset(self::FILES[$key]);
    }

    private function pageContent(DOMElement $body): ?DOMNode
    {
        foreach ($body->childNodes as $child) {
            if ($child instanceof DOMElement
                && $child->localName === 'div'
                && str_contains(strtolower($child->getAttribute('style')), 'page:')) {
                return $child;
            }
        }

        return $body->hasChildNodes() ? $body : null;
    }

    private function serializeChildren(DOMDocument $document, DOMNode $content): string
    {
        $html = '';
        foreach ($content->childNodes as $child) {
            $serialized = $document->saveHTML($child);
            if ($serialized === false) {
                throw new RuntimeException('Struktur master Word tidak dapat diserialisasi untuk editor.');
            }
            $html .= $serialized;
        }

        return $html;
    }
}
