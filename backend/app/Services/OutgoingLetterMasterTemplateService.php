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

    public function __construct(
        private readonly LetterTemplateDocumentStorage $documentStorage
    ) {}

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
        $normalizedPath = str_replace('\\', '/', (string) $templatePath);
        if (($key === null || ! isset(self::FILES[$key]))
            && str_starts_with($normalizedPath, 'templates/word/')) {
            $filename = basename(str_replace('\\', '/', $templatePath));
            $key = array_search($filename, self::FILES, true) ?: $key;
        }

        return $key !== null && isset(self::FILES[$key]) ? $key : null;
    }

    public function pathForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): ?string {
        $storedPath = $this->selectedStoredPath($templatePath, $variantPaths, $variant);
        if ($storedPath !== null) {
            $storedKey = $this->keyForTemplate(null, $storedPath);
            if ($storedKey !== null) {
                return $this->pathForKey($storedKey);
            }

            return $this->documentStorage->absolutePath($storedPath);
        }

        $key = $this->keyForTemplate($key, $templatePath);

        return $key !== null ? $this->pathForKey($key) : null;
    }

    public function storedPathForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): ?string {
        $storedPath = $this->selectedStoredPath($templatePath, $variantPaths, $variant);
        if ($storedPath !== null) {
            $storedKey = $this->keyForTemplate(null, $storedPath);
            if ($storedKey !== null) {
                return 'templates/word/'.self::FILES[$storedKey];
            }

            return $this->documentStorage->absolutePath($storedPath) !== null ? $storedPath : null;
        }

        $key = $this->keyForTemplate($key, $templatePath);

        return $key !== null ? 'templates/word/'.self::FILES[$key] : null;
    }

    public function exportSourcePathForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): ?string {
        return $this->storedPathForTemplate($key, $templatePath, $variantPaths, $variant);
    }

    /**
     * @param  array<string, string>  $variantPaths
     */
    private function selectedStoredPath(?string $templatePath, array $variantPaths, ?string $variant): ?string
    {
        if ($variant !== null) {
            return $variantPaths[$variant] ?? null;
        }
        if ($templatePath !== null) {
            return $templatePath;
        }

        $firstPath = reset($variantPaths);

        return is_string($firstPath) ? $firstPath : null;
    }

    public function documentVariantsForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = []
    ): array {
        $key = $this->keyForTemplate($key, $templatePath);
        if ($key === null && isset($variantPaths['individu'], $variantPaths['tabel'])
            && $this->pathForTemplate(null, $templatePath, $variantPaths, 'individu') !== null
            && $this->pathForTemplate(null, $templatePath, $variantPaths, 'tabel') !== null) {
            return [
                ['id' => 'individu', 'label' => 'Format individu'],
                ['id' => 'tabel', 'label' => 'Format tabel'],
            ];
        }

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
        ?string $variant = null,
        array $variantPaths = []
    ): ?string {
        $key = $this->keyForTemplate($key, $templatePath);
        $variants = $this->documentVariantsForTemplate($key, $templatePath, $variantPaths);
        if ($key === null && $variantPaths !== []) {
            $variant ??= $variants[0]['id'] ?? null;
            if ($variant !== null && ! in_array($variant, array_column($variants, 'id'), true)) {
                throw new RuntimeException('Variasi dokumen template Word tidak dikenal.');
            }
            $path = $this->pathForTemplate(null, $templatePath, $variantPaths, $variant);
            if ($path === null || ! is_file($path)) {
                throw new RuntimeException('File template Word yang dipilih tidak ditemukan.');
            }

            return $this->convertDocument(IOFactory::load($path), $path, null);
        }

        $html = $key !== null ? $this->htmlForKey($key) : $this->htmlForUploadedTemplate($templatePath);
        if ($html === null) {
            return null;
        }

        if ($variants === []) {
            return $html;
        }

        $variant ??= $variants[0]['id'];
        if (! in_array($variant, array_column($variants, 'id'), true)) {
            throw new RuntimeException('Variasi dokumen master Word tidak dikenal.');
        }

        $variantHtml = $this->htmlForVariant($html, $key, $variant);

        return $key !== 'surat-perjalanan-dinas'
            ? $this->ensureMasterLetterhead($variantHtml, $this->pathForKey($key))
            : $variantHtml;
    }

    public function headerHtmlForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): string {
        $resolvedKey = $this->keyForTemplate($key, $templatePath);
        $path = $this->pathForTemplate($resolvedKey, $templatePath, $variantPaths, $variant);

        return $path === null ? '' : $this->headerHtmlForPath($path, $resolvedKey);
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
    public function pageSetupForTemplate(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): ?array {
        $path = $this->pathForTemplate($key, $templatePath, $variantPaths, $variant);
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

        return $path === null ? '' : $this->headerHtmlForPath($path, $key);
    }

    private function headerHtmlForPath(string $path, ?string $key): string
    {
        if (! is_file($path)) {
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
            $headerHtml = $this->convertDocument($document, $path, $key);

            return preg_replace_callback(
                '/<img\b([^>]*)>/i',
                static function (array $matches): string {
                    $attrs = $matches[1];
                    if (preg_match('/style\s*=\s*"([^"]*)"/i', $attrs, $styleMatch) === 1) {
                        $existingStyle = trim($styleMatch[1], " \t\n\r\0\x0B;");
                        if (! str_contains(strtolower($existingStyle), 'max-width')) {
                            $existingStyle .= ($existingStyle === '' ? '' : ';').'max-width:28mm;max-height:36mm;height:auto';
                            $attrs = preg_replace('/style\s*=\s*"[^"]*"/i', 'style="'.$existingStyle.'"', $attrs, 1) ?? $attrs;
                        }

                        return '<img'.$attrs.'>';
                    }

                    return '<img'.$attrs.' style="max-width:28mm;max-height:36mm;height:auto">';
                },
                $headerHtml
            ) ?? $headerHtml;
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
                    $renderedParagraph = $this->renderWordParagraph($paragraph, $styles);
                    $paragraphs .= preg_replace(
                        '/(?:<br\b[^>]*>\s*)+((?:<\/span>\s*)*)<\/p>$/i',
                        '$1</p>',
                        $renderedParagraph
                    ) ?? $renderedParagraph;
                }
            }

            $headerImage = $this->packageHeaderImage($zip, $headerPath, $header);
            if ($headerImage['html'] === '') {
                if (trim(strip_tags($paragraphs)) === '') {
                    return null;
                }

                return '<table class="master-letterhead" style="width:100%;border:0;border-collapse:collapse;table-layout:fixed;margin:0;margin-bottom:8pt">'
                    .'<colgroup><col style="width:100%" /></colgroup><tbody><tr>'
                    .'<td style="width:100%;border:0;border-bottom:3pt double #000;padding:0 0 4pt;vertical-align:middle;text-align:center;line-height:1.15;box-sizing:border-box">'
                    .$paragraphs
                    .'</td></tr></tbody></table>';
            }

            $logoWidth = sprintf('%.3fmm', $headerImage['width_mm']);
            $textWidth = 'calc(100% - '.$logoWidth.')';

            return '<table class="master-letterhead" style="width:100%;border:0;border-collapse:collapse;table-layout:fixed;margin:0;margin-bottom:8pt">'
                .'<colgroup><col style="width:'.$logoWidth.'" /><col style="width:'.$textWidth.'" /></colgroup><tbody><tr>'
                .'<td style="width:'.$logoWidth.';border:0;border-bottom:3pt double #000;padding:0 0 4pt;vertical-align:top;text-align:left;box-sizing:border-box">'
                .$headerImage['html'].'</td>'
                .'<td style="width:'.$textWidth.';border:0;border-bottom:3pt double #000;padding:0 0 4pt;vertical-align:middle;text-align:center;line-height:1.15;box-sizing:border-box">'
                .$paragraphs
                .'</td></tr></tbody></table>';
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

        $hasFirstPageHeader = $section->getElementsByTagNameNS($wordNamespace, 'titlePg')->length > 0;
        $firstReference = null;
        $defaultReference = null;
        $fallbackReference = null;
        foreach ($section->getElementsByTagNameNS($wordNamespace, 'headerReference') as $reference) {
            if (! $reference instanceof DOMElement) {
                continue;
            }
            $fallbackReference ??= $reference;
            $referenceType = $reference->getAttributeNS($wordNamespace, 'type');
            if ($referenceType === 'first') {
                $firstReference = $reference;
            } elseif ($referenceType === 'default') {
                $defaultReference = $reference;
            }
        }

        $reference = ($hasFirstPageHeader ? ($firstReference ?? $defaultReference) : $defaultReference) ?? $fallbackReference;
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

    /**
     * @return array{html: string, width_mm: float, height_mm: float}
     */
    private function packageHeaderImage(ZipArchive $zip, string $headerPath, DOMDocument $header): array
    {
        $image = $this->packageImage($zip, $headerPath, $header, 'display:block');
        if ($image === '') {
            return ['html' => '', 'width_mm' => 0.0, 'height_mm' => 0.0];
        }

        return [
            'html' => $image,
            ...$this->packageImageDimensions($image),
        ];
    }

    /**
     * @return array{width_mm: float, height_mm: float}
     */
    private function packageImageDimensions(string $image): array
    {
        if (preg_match(
            '/<span\b[^>]*style="[^"]*?width:([0-9.]+)mm;height:([0-9.]+)mm/i',
            $image,
            $dimensions
        )) {
            return [
                'width_mm' => (float) $dimensions[1],
                'height_mm' => (float) $dimensions[2],
            ];
        }

        if (preg_match('/<img\b[^>]*style="[^"]*?max-width:([0-9.]+)mm/i', $image, $fallback)) {
            return [
                'width_mm' => (float) $fallback[1],
                'height_mm' => (float) $fallback[1],
            ];
        }

        return ['width_mm' => 24.0, 'height_mm' => 30.0];
    }

    private function packageImage(
        ZipArchive $zip,
        string $partPath,
        DOMNode $container,
        string $style
    ): string {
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

            $constrainedStyle = rtrim($style, ';');
            if (! str_contains(strtolower($constrainedStyle), 'max-width')) {
                $constrainedStyle .= ($constrainedStyle === '' ? '' : ';').'max-width:26mm;max-height:36mm;width:auto;height:auto';
            }

            return '<img src="data:'.$mime.';base64,'.base64_encode($image)
                .'" alt="" style="'.htmlspecialchars($constrainedStyle, ENT_QUOTES, 'UTF-8').'">';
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

    private function htmlForUploadedTemplate(?string $templatePath): ?string
    {
        $path = $this->pathForTemplate(null, $templatePath);
        if ($path === null) {
            return null;
        }
        if (! is_file($path)) {
            throw new RuntimeException('File template Word yang diunggah tidak ditemukan.');
        }

        return $this->convertDocument(IOFactory::load($path), $path, null);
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

            if ($key !== null && $key !== 'surat-perjalanan-dinas') {
                $this->applyWordParagraphFormatting($htmlDocument, $content, $path, $key);
                $this->keepOfficialSignatureLinesUnwrapped($content);
                $this->structureLetterFieldParagraphs($htmlDocument, $content);
            }

            if ($key === 'surat-perjalanan-dinas') {
                $this->keepSppdSignerUnwrapped($content);
                $this->applySppdTableFormatting($content, $path);
                $this->restoreSppdBodyLetterhead($htmlDocument, $content, $path);
                $this->trimBlankParagraphsAfterLetterhead($content);
                $this->structureSppdHeaderAndSignature($content);
            }

            $this->lockDocumentTableLayout($content);
            if ($key !== null) {
                $this->trimBlankParagraphsAfterLetterFields($content);
                $this->trimLeadingBlankParagraphs($content);
                $this->trimTrailingBlankParagraphs($content);
            }

            $htmlContent = $this->serializeChildren($htmlDocument, $content);

            return $key !== null && $key !== 'surat-perjalanan-dinas'
                ? $this->ensureMasterLetterhead($htmlContent, $path)
                : $htmlContent;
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
            if (preg_match('/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', $paragraph->getAttribute('style'), $fontFamily)) {
                $tableStyles[] = 'font-family:'.trim($fontFamily[1]);
            }
            if (preg_match('/(?:^|;)\s*line-height\s*:\s*([^;]+)/i', $paragraph->getAttribute('style'), $lineHeight)) {
                $tableStyles[] = 'line-height:'.trim($lineHeight[1]);
            }
            $tableStyles[] = 'font-size:12pt';
            $tableStyles[] = 'line-height:1.15';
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
            $table->setAttribute('class', 'outgoing-letter-fields');
            $columnGroup = $document->createElement('colgroup');
            foreach (['24mm', '4mm', 'calc(100% - 28mm)'] as $width) {
                $column = $document->createElement('col');
                $column->setAttribute('style', 'width:'.$width);
                $columnGroup->appendChild($column);
            }
            $table->appendChild($body);
            $table->insertBefore($columnGroup, $body);
            $paragraph->parentNode?->insertBefore($table, $paragraph);
            $paragraph->parentNode?->removeChild($paragraph);
        }
    }

    private function keepOfficialSignatureLinesUnwrapped(DOMNode $content): void
    {
        if (! $content instanceof DOMElement) {
            return;
        }

        foreach ($content->getElementsByTagName('p') as $paragraph) {
            if (! $paragraph instanceof DOMElement) {
                continue;
            }

            $text = strtoupper($this->normalizeLetterheadText($paragraph->textContent));
            if (! str_contains($text, 'DADANHERMAWAN')
                && ! str_contains($text, 'HATASKOM')
                && ! str_contains($text, 'NIP197701142014101003')
                && ! str_contains($text, 'NIP1975072120141003')) {
                continue;
            }

            $style = trim($paragraph->getAttribute('style'));
            $paragraph->setAttribute(
                'style',
                rtrim($style, ';').($style === '' ? '' : ';').'white-space:nowrap'
            );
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

    private function trimBlankParagraphsAfterLetterhead(DOMNode $content): void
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

    private function lockDocumentTableLayout(DOMNode $content): void
    {
        foreach ($content->getElementsByTagName('table') as $table) {
            if (! $table instanceof DOMElement) {
                continue;
            }

            $style = trim($table->getAttribute('style'));
            preg_match('/(?:^|;)\s*width\s*:\s*([^;]+)/i', $style, $widthMatch);
            $tableWidth = trim($widthMatch[1] ?? '');
            $style = preg_replace('/(?:^|;)\s*(?:width|table-layout|border-collapse)\s*:[^;]*/i', '', $style) ?? $style;
            $style = trim($style, " \t\n\r\0\x0B;");
            $table->setAttribute(
                'style',
                ($style === '' ? '' : $style.';').'width:'.($tableWidth !== '' ? $tableWidth : '100%').';table-layout:fixed;border-collapse:collapse'
            );
            $this->lockTableColumns($table);

            foreach ($this->tableRows($table) as $row) {
                foreach ($row->childNodes as $cell) {
                    if (! $cell instanceof DOMElement || ! in_array($cell->localName, ['td', 'th'], true)) {
                        continue;
                    }
                    $cellStyle = rtrim(trim($cell->getAttribute('style')), ';');
                    $cellText = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $cell->textContent) ?? '');
                    if (preg_match('/^\d{1,2}\.?$/u', $cellText)) {
                        $cellStyle .= ($cellStyle === '' ? '' : ';').'white-space:nowrap;text-align:center';
                    }
                    $cell->setAttribute(
                        'style',
                        ($cellStyle === '' ? '' : $cellStyle.';')
                            .'box-sizing:border-box;overflow-wrap:break-word;word-break:normal'
                    );
                }
            }
        }
    }

    /**
     * @return list<DOMElement>
     */
    private function tableRows(DOMElement $table): array
    {
        $rows = [];
        foreach ($table->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'tr') {
                $rows[] = $child;
            } elseif (in_array($child->localName, ['tbody', 'thead', 'tfoot'], true)) {
                foreach ($child->childNodes as $row) {
                    if ($row instanceof DOMElement && $row->localName === 'tr') {
                        $rows[] = $row;
                    }
                }
            }
        }

        return $rows;
    }

    private function ensureMasterLetterhead(string $html, ?string $path): string
    {
        if ($path === null
            || preg_match('/\bclass\s*=\s*["\'][^"\']*\b(?:master-letterhead|sppd-letterhead)\b/i', $html) === 1) {
            return $html;
        }

        $letterhead = $this->packageHeaderHtml($path);
        if ($letterhead === null || $letterhead === '') {
            throw new RuntimeException('Kop surat pada master Word tidak dapat dimasukkan ke isi variasi.');
        }

        return $letterhead."\n".$html;
    }

    private function lockTableColumns(DOMElement $table): void
    {
        $rows = $this->tableRows($table);
        $columnCount = 0;
        $firstRow = null;
        foreach ($rows as $row) {
            $rowColumns = 0;
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->localName, ['td', 'th'], true)) {
                    $rowColumns += max(1, (int) $cell->getAttribute('colspan'));
                }
            }
            if ($rowColumns > $columnCount) {
                $columnCount = $rowColumns;
                $firstRow = $row;
            }
        }
        if ($columnCount < 1) {
            return;
        }

        $widths = match ($table->getAttribute('class')) {
            'master-letterhead', 'sppd-letterhead', 'sppd-primary-grid' => $this->inferredTableColumnWidths(
                $table,
                $firstRow,
                $columnCount
            ),
            'sppd-continuation-grid' => ['50%', '50%'],
            'sppd-metadata-grid' => ['2.2cm', '0.35cm', 'calc(100% - 2.55cm)'],
            'sppd-signature-block' => ['52%', '48%'],
            'outgoing-letter-fields' => ['24mm', '4mm', 'calc(100% - 28mm)'],
            default => $this->inferredTableColumnWidths($table, $firstRow, $columnCount),
        };
        if (count($widths) !== $columnCount) {
            $widths = array_fill(0, $columnCount, sprintf('%.4f%%', 100 / $columnCount));
        }

        $columnGroup = null;
        foreach ($table->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'colgroup') {
                $columnGroup = $child;
                break;
            }
        }
        if (! $columnGroup instanceof DOMElement) {
            $columnGroup = $table->ownerDocument->createElement('colgroup');
            $table->insertBefore($columnGroup, $table->firstChild);
        } else {
            while ($columnGroup->firstChild !== null) {
                $columnGroup->removeChild($columnGroup->firstChild);
            }
        }

        foreach ($widths as $width) {
            $column = $table->ownerDocument->createElement('col');
            $column->setAttribute('style', 'width:'.$width);
            $columnGroup->appendChild($column);
        }
    }

    /**
     * @param  list<float>  $widths
     */
    private function setTableColumnGroup(DOMElement $table, array $widths): void
    {
        $columnGroup = null;
        foreach ($table->childNodes as $child) {
            if ($child instanceof DOMElement && $child->localName === 'colgroup') {
                $columnGroup = $child;
                break;
            }
        }

        if (! $columnGroup instanceof DOMElement) {
            $columnGroup = $table->ownerDocument->createElement('colgroup');
            $table->insertBefore($columnGroup, $table->firstChild);
        } else {
            while ($columnGroup->firstChild !== null) {
                $columnGroup->removeChild($columnGroup->firstChild);
            }
        }

        foreach ($widths as $width) {
            $column = $table->ownerDocument->createElement('col');
            $column->setAttribute('style', 'width:'.sprintf('%.4f%%', $width));
            $columnGroup->appendChild($column);
        }
    }

    /**
     * @return list<string>
     */
    private function inferredTableColumnWidths(DOMElement $table, ?DOMElement $firstRow, int $columnCount): array
    {
        foreach ($table->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName !== 'colgroup') {
                continue;
            }
            $widths = [];
            foreach ($child->childNodes as $column) {
                if ($column instanceof DOMElement && $column->localName === 'col') {
                    preg_match('/(?:^|;)\s*width\s*:\s*([^;]+)/i', $column->getAttribute('style'), $match);
                    $widths[] = trim($match[1] ?? $column->getAttribute('width'));
                }
            }
            if (count($widths) === $columnCount && ! in_array('', $widths, true)) {
                return $widths;
            }
        }

        $widths = [];
        if ($firstRow instanceof DOMElement) {
            foreach ($firstRow->childNodes as $cell) {
                if (! $cell instanceof DOMElement || ! in_array($cell->localName, ['td', 'th'], true)) {
                    continue;
                }
                preg_match('/(?:^|;)\s*width\s*:\s*([^;]+)/i', $cell->getAttribute('style'), $match);
                $cellWidth = trim($match[1] ?? $cell->getAttribute('width'));
                $span = max(1, (int) $cell->getAttribute('colspan'));
                if ($cellWidth === '') {
                    return array_fill(0, $columnCount, sprintf('%.4f%%', 100 / $columnCount));
                }
                for ($index = 0; $index < $span; $index++) {
                    $widths[] = $span > 1 && preg_match('/^(\d+(?:\.\d+)?)%$/', $cellWidth, $match)
                        ? sprintf('%.4f%%', (float) $match[1] / $span)
                        : $cellWidth;
                }
            }
        }

        return count($widths) === $columnCount
            ? $widths
            : array_fill(0, $columnCount, sprintf('%.4f%%', 100 / $columnCount));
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

        $letterheadTable = $fragmentDocument->getElementsByTagName('table')->item(0);
        $headerRow = $fragmentDocument->getElementsByTagName('tr')->item(0);
        if (! $letterheadTable instanceof DOMElement || ! $headerRow instanceof DOMElement) {
            throw new RuntimeException('Tabel kop surat master SPPD tidak lengkap.');
        }

        $letterheadCells = [];
        foreach ($headerRow->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->localName, ['td', 'th'], true)) {
                $letterheadCells[] = $child;
            }
        }
        if (count($letterheadCells) !== 2) {
            throw new RuntimeException('Kolom kop surat master SPPD tidak valid.');
        }

        $letterheadTable->setAttribute('class', 'sppd-letterhead');
        $logoWidth = sprintf('%.3fmm', $letterhead['logo_width_mm']);
        $textWidth = 'calc(100% - '.$logoWidth.')';
        $letterheadTable->setAttribute(
            'style',
            'width:100%;margin:0 0 8pt;table-layout:fixed;border-collapse:collapse'
        );
        $letterheadCells[0]->setAttribute(
            'style',
            'width:'.$logoWidth.';border:0;padding:0 6pt 4pt 0;'
                .'vertical-align:top;text-align:left;box-sizing:border-box'
        );
        $letterheadCells[1]->setAttribute(
            'style',
            'width:'.$textWidth.';border:0;padding:0 0 4pt 0;'
                .'vertical-align:middle;text-align:center;line-height:1.15;box-sizing:border-box'
        );

        $letterheadRows = [];
        foreach ($letterheadTable->getElementsByTagName('tr') as $row) {
            if ($row !== $headerRow) {
                $letterheadRows[] = $row;
            }
        }
        foreach ($letterheadRows as $row) {
            if ($this->normalizeLetterheadText($row->textContent) === ''
                && $row->getElementsByTagName('img')->length === 0) {
                foreach ($row->childNodes as $cell) {
                    if ($cell instanceof DOMElement && in_array($cell->localName, ['td', 'th'], true)) {
                        $cell->setAttribute(
                            'style',
                            'height:3pt;border-top:0;border-bottom:3pt double #000;'
                                .'border-left:0;border-right:0;padding:0;line-height:0'
                        );
                    }
                }
            }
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

    private function structureSppdHeaderAndSignature(DOMNode $content): void
    {
        $letterhead = null;
        $title = null;
        foreach ($content->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            if ($child->localName === 'table'
                && str_contains(
                    $this->normalizeLetterheadText($child->textContent),
                    'PEMERINTAHDAERAHPROVINSIJAWABARAT'
                )) {
                $letterhead = $child;
            }

            if ($child->localName === 'p'
                && str_contains(
                    $this->normalizeLetterheadText($child->textContent),
                    'SURATPERJALANANDINAS(SPD)'
                )) {
                $title = $child;
            }
        }

        if ($letterhead === null || $title === null) {
            throw new RuntimeException('Blok kop atau judul pada master SPPD tidak ditemukan.');
        }

        $document = $content->ownerDocument;
        if (! $document instanceof DOMDocument) {
            throw new RuntimeException('Dokumen SPPD tidak dapat diperbarui.');
        }

        $title->setAttribute(
            'style',
            'margin:0 0 8pt;text-align:center;font-weight:700;text-decoration:underline;line-height:1.15'
        );

        $metadata = $document->createElement('table');
        $metadata->setAttribute('class', 'sppd-metadata-grid');
        $metadata->setAttribute(
            'style',
            'width:68mm;margin-left:auto;margin-right:0;margin-bottom:8pt;table-layout:fixed;border-collapse:collapse'
        );
        $metadataBody = $document->createElement('tbody');
        $metadata->appendChild($metadataBody);
        $metadataParagraphs = [];
        for ($node = $letterhead->nextSibling; $node !== null && $node !== $title;) {
            $next = $node->nextSibling;
            if ($node instanceof DOMElement && $node->localName === 'p'
                && ! $this->isBlankParagraph($node)) {
                $metadataParagraphs[] = $node;
            }
            $content->removeChild($node);
            $node = $next;
        }

        $metadataRows = [];
        for ($index = 0; $index < count($metadataParagraphs); $index++) {
            $paragraph = $metadataParagraphs[$index];
            if (! $paragraph instanceof DOMElement) {
                continue;
            }
            $text = preg_replace('/[\s\x{00A0}]+/u', ' ', trim($paragraph->textContent)) ?? '';
            if (! str_contains($text, ':')) {
                continue;
            }
            [$label, $value] = array_map('trim', explode(':', $text, 2));
            $normalizedLabel = strtoupper(str_replace(' ', '', $label));
            $rowKey = match (true) {
                str_contains($normalizedLabel, 'LEMBARKE') => 'lembar',
                str_contains($normalizedLabel, 'KODENO') => 'kode',
                str_contains($normalizedLabel, 'NOMOR') => 'nomor',
                default => null,
            };
            if ($rowKey !== null) {
                if ($rowKey === 'nomor'
                    && isset($metadataParagraphs[$index + 1])
                    && $metadataParagraphs[$index + 1] instanceof DOMElement
                    && str_contains(
                        $this->normalizeLetterheadText($metadataParagraphs[$index + 1]->textContent),
                        'SMKN11BDG/2026'
                    )) {
                    $value .= "\n".trim($metadataParagraphs[$index + 1]->textContent);
                    $metadataParagraphs[$index + 1] = null;
                }
                $metadataRows[$rowKey] = [$label, $value];
            }
        }

        foreach (['lembar', 'kode', 'nomor'] as $rowKey) {
            if (! isset($metadataRows[$rowKey])) {
                throw new RuntimeException('Baris metadata SPPD tidak lengkap.');
            }
            $row = $document->createElement('tr');
            foreach ([
                ['width:2.2cm', $metadataRows[$rowKey][0]],
                ['width:0.35cm', ':'],
                ['width:42.5mm', $metadataRows[$rowKey][1]],
            ] as [$cellWidth, $cellText]) {
                $cell = $document->createElement('td');
                $cell->setAttribute(
                    'style',
                    $cellWidth.';border:0;padding:0;white-space:nowrap;vertical-align:top;text-align:left;'
                        .'font-size:'.($rowKey === 'nomor' && str_contains($cellWidth, '42.5mm') ? '7pt' : '8pt')
                        .';line-height:1.1'
                );
                $paragraph = $document->createElement('p');
                $paragraph->setAttribute('style', 'margin:0;line-height:1.1;white-space:nowrap');
                if ($rowKey === 'nomor' && str_contains($cellWidth, '42.5mm') && str_contains($cellText, "\n")) {
                    [$firstLine, $secondLine] = explode("\n", $cellText, 2);
                    $paragraph->appendChild($document->createTextNode($firstLine));
                    $paragraph->appendChild($document->createElement('br'));
                    $paragraph->appendChild($document->createTextNode($secondLine));
                } else {
                    $paragraph->appendChild($document->createTextNode($cellText));
                }
                $cell->appendChild($paragraph);
                $row->appendChild($cell);
            }
            $metadataBody->appendChild($row);
        }

        if ($metadataBody->childNodes->length === 0) {
            throw new RuntimeException('Metadata halaman SPPD tidak ditemukan.');
        }
        $content->insertBefore($metadata, $title);

        $primaryTable = null;
        $continuationTable = null;
        foreach ($content->getElementsByTagName('table') as $table) {
            if (! $table instanceof DOMElement) {
                continue;
            }
            if ($table->getAttribute('class') === 'sppd-primary-grid') {
                $primaryTable = $table;
            } elseif ($table->getAttribute('class') === 'sppd-continuation-grid') {
                $continuationTable = $table;
            }
        }
        if ($primaryTable === null || $continuationTable === null) {
            throw new RuntimeException('Tabel utama atau tabel lanjutan SPPD tidak ditemukan.');
        }

        for ($node = $title->nextSibling; $node !== null && $node !== $primaryTable;) {
            $next = $node->nextSibling;
            if (($node instanceof \DOMText && trim(str_replace("\u{00A0}", ' ', $node->textContent)) === '')
                || $this->isBlankParagraph($node)) {
                $content->removeChild($node);
            } else {
                break;
            }
            $node = $next;
        }

        $this->alignSppdFollowerRows($primaryTable);
        $this->normalizeSppdContinuationGrid($continuationTable);

        $signature = $document->createElement('table');
        $signature->setAttribute('class', 'sppd-signature-block');
        $signature->setAttribute(
            'style',
            'width:100%;margin-top:4pt;table-layout:fixed;border-collapse:collapse;break-inside:avoid;page-break-inside:avoid'
        );
        $signatureBody = $document->createElement('tbody');
        $signatureRow = $document->createElement('tr');
        $signatureSpacer = $document->createElement('td');
        $signatureSpacer->setAttribute('style', 'width:52%;border:0;padding:0 10mm 0 8.5mm');
        $signatureCell = $document->createElement('td');
        $signatureCell->setAttribute(
            'style',
            'width:48%;border:0;padding:0 0 0 4mm;vertical-align:top'
        );
        $signature->appendChild($signatureBody);
        $signatureBody->appendChild($signatureRow);
        $signatureRow->appendChild($signatureSpacer);
        $signatureRow->appendChild($signatureCell);
        $signatureParagraphs = [];
        for ($node = $primaryTable->nextSibling; $node !== null && $node !== $continuationTable;) {
            $next = $node->nextSibling;
            if ($node instanceof DOMElement && $node->localName === 'p'
                && ! $this->isBlankParagraph($node)) {
                $this->trimLeadingParagraphWhitespace($node);
                $node->setAttribute(
                    'style',
                    'margin:0;text-indent:0;text-align:left;line-height:1.15;white-space:normal'
                );
                $signatureParagraphs[] = $node;
            }
            $content->removeChild($node);
            $node = $next;
        }

        if ($signatureParagraphs === []) {
            throw new RuntimeException('Blok tanda tangan SPPD tidak ditemukan.');
        }
        foreach ($signatureParagraphs as $index => $paragraph) {
            $normalized = $this->normalizeLetterheadText($paragraph->textContent);
            if (str_contains(strtoupper($normalized), 'CORETYANGTIDAKPERLU')) {
                $signatureSpacer->appendChild($paragraph);
            } elseif (str_contains($normalized, 'DADANHERMAWAN')) {
                $paragraph->setAttribute(
                    'style',
                    'margin:0;text-indent:0;text-align:left;line-height:1.15;white-space:nowrap;font-weight:bold'
                );
                $signatureCell->appendChild($paragraph);
            } else {
                $signatureCell->appendChild($paragraph);
            }
            if (str_contains(strtoupper($normalized), 'KEPALASEKOLAH')
                && isset($signatureParagraphs[$index + 1])
                && str_contains(
                    $this->normalizeLetterheadText($signatureParagraphs[$index + 1]->textContent),
                    'DADANHERMAWAN'
                )) {
                $signatureGap = $document->createElement('p');
                $signatureGap->setAttribute('style', 'height:12mm;margin:0;line-height:12mm');
                $signatureCell->appendChild($signatureGap);
            }
        }
        $content->insertBefore($signature, $continuationTable);

        $pageBreak = $document->createElement('p');
        $pageBreak->setAttribute('data-page-break-after', 'true');
        $pageBreak->setAttribute(
            'style',
            'page-break-after:always;break-after:page;height:0;margin:0;line-height:0'
        );
        $content->insertBefore($pageBreak, $continuationTable);

        foreach ([$primaryTable, $continuationTable, $signature] as $table) {
            $tableStyle = trim($table->getAttribute('style'), " \t\n\r\0\x0B;");
            $tableStyle = preg_replace('/(?:^|;)\s*width\s*:[^;]*/i', '', $tableStyle) ?? $tableStyle;
            $tableStyle = trim($tableStyle, " \t\n\r\0\x0B;");
            $table->setAttribute(
                'style',
                ($tableStyle === '' ? '' : $tableStyle.';').'width:100%;table-layout:fixed'
            );
        }
    }

    private function alignSppdFollowerRows(DOMElement $table): void
    {
        foreach ($table->getElementsByTagName('tr') as $row) {
            $cells = [];
            foreach ($row->childNodes as $child) {
                if ($child instanceof DOMElement && in_array($child->localName, ['td', 'th'], true)) {
                    $cells[] = $child;
                }
            }

            if (count($cells) !== 4 || $this->normalizeLetterheadText($cells[0]->textContent) !== '') {
                continue;
            }

            $labels = [];
            foreach ($cells[1]->getElementsByTagName('p') as $paragraph) {
                if ($paragraph instanceof DOMElement && ! $this->isBlankParagraph($paragraph)) {
                    $labels[] = $paragraph;
                }
            }
            if (count($labels) !== 4
                || array_map(
                    fn (DOMElement $paragraph): string => preg_replace(
                        '/[\s\x{00A0}]+/u',
                        '',
                        $paragraph->textContent
                    ) ?? '',
                    $labels
                ) !== ['1.', '2.', '3.', '4.']) {
                continue;
            }

            foreach ($labels as $label) {
                $this->trimLeadingParagraphWhitespace($label);
                $this->prependParagraphText($label, "\u{00A0}\u{00A0}");
            }

            foreach ($cells[1]->getElementsByTagName('p') as $paragraph) {
                if ($paragraph instanceof DOMElement && $this->isBlankParagraph($paragraph)) {
                    $paragraph->parentNode?->removeChild($paragraph);
                }
            }

            foreach ([$cells[0], $cells[2], $cells[3]] as $cell) {
                while ($cell->firstChild !== null) {
                    $cell->removeChild($cell->firstChild);
                }

                foreach ($labels as $label) {
                    $blankParagraph = $label->cloneNode(true);
                    $this->replaceParagraphTextWithSpace($blankParagraph);
                    $cell->appendChild($blankParagraph);
                }
            }

            return;
        }
    }

    private function normalizeSppdContinuationGrid(DOMElement $table): void
    {
        $rowIndex = 0;
        foreach ($table->getElementsByTagName('tr') as $row) {
            $rowIndex++;
            $signatureCell = null;
            $schoolHead = null;
            $signatoryName = null;

            foreach ($row->getElementsByTagName('td') as $cell) {
                $paragraphs = [];
                foreach ($cell->getElementsByTagName('p') as $paragraph) {
                    $paragraphs[] = $paragraph;
                }

                foreach ($paragraphs as $paragraph) {
                    if ($this->isBlankParagraph($paragraph)) {
                        $paragraph->parentNode?->removeChild($paragraph);

                        continue;
                    }

                    $normalized = $this->normalizeLetterheadText($paragraph->textContent);
                    $normalizedUpper = strtoupper($normalized);
                    $isSignature = $rowIndex === 5 && (
                        str_contains($normalizedUpper, 'KEPALASEKOLAH')
                        || str_contains($normalizedUpper, 'DADANHERMAWAN')
                        || str_contains($normalizedUpper, 'NIP.197701142014101003')
                    );
                    $paragraph->setAttribute(
                        'style',
                        'margin:'.($rowIndex === 5 && str_contains($normalizedUpper, 'KEPALASEKOLAH') ? '16pt 0 0' : '0')
                        .';text-indent:0;text-align:'.($isSignature ? 'center' : 'left').';line-height:1.15'
                    );

                    if ($rowIndex === 5 && str_contains($normalizedUpper, 'KEPALASEKOLAH')) {
                        $signatureCell = $cell;
                        $schoolHead = $paragraph;
                    } elseif ($rowIndex === 5 && str_contains($normalizedUpper, 'DADANHERMAWAN')) {
                        $signatureCell = $cell;
                        $signatoryName = $paragraph;
                    }
                }

                $children = [];
                foreach ($cell->childNodes as $child) {
                    $children[] = $child;
                }
                foreach ($children as $child) {
                    if ($child instanceof \DOMText
                        && trim(str_replace("\u{00A0}", ' ', $child->textContent)) === '') {
                        $cell->removeChild($child);
                    }
                }
            }

            if ($schoolHead === null || $signatoryName === null || $signatureCell === null) {
                continue;
            }

            $signatureGap = $table->ownerDocument->createElement('p');
            $signatureGap->setAttribute(
                'style',
                'margin-top:33pt;text-align:center;line-height:0'
            );
            $signatureCell->insertBefore($signatureGap, $signatoryName);
        }
    }

    private function prependParagraphText(DOMNode $paragraph, string $prefix): void
    {
        $firstTextNode = null;
        $walk = function (DOMNode $node) use (&$walk, &$firstTextNode): void {
            if ($node instanceof \DOMText) {
                $firstTextNode = $node;

                return;
            }

            foreach ($node->childNodes as $child) {
                $walk($child);
                if ($firstTextNode !== null) {
                    return;
                }
            }
        };
        $walk($paragraph);

        if ($firstTextNode instanceof \DOMText) {
            $firstTextNode->textContent = $prefix.$firstTextNode->textContent;
        } else {
            $paragraph->appendChild($paragraph->ownerDocument->createTextNode($prefix));
        }
    }

    private function replaceParagraphTextWithSpace(DOMNode $paragraph): void
    {
        $firstTextNode = null;
        $textNodes = [];
        $walk = function (DOMNode $node) use (&$walk, &$firstTextNode, &$textNodes): void {
            if ($node instanceof \DOMText) {
                $firstTextNode ??= $node;
                $textNodes[] = $node;

                return;
            }

            foreach ($node->childNodes as $child) {
                $walk($child);
            }
        };
        $walk($paragraph);

        if ($firstTextNode === null) {
            $paragraph->appendChild($paragraph->ownerDocument->createTextNode("\u{00A0}"));

            return;
        }

        foreach ($textNodes as $textNode) {
            $textNode->textContent = '';
        }
        $firstTextNode->textContent = "\u{00A0}";
    }

    private function trimLeadingParagraphWhitespace(DOMNode $node): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $child->textContent = preg_replace('/^[\s\x{00A0}]+/u', '', $child->textContent) ?? $child->textContent;
                if ($child->textContent !== '') {
                    return;
                }

                continue;
            }

            $this->trimLeadingParagraphWhitespace($child);
            if (trim($child->textContent) !== '') {
                return;
            }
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
                $totalColumnWidth = array_sum($columnWidths);
                $columnPercentages = array_map(
                    static fn (float $width): float => $width / $totalColumnWidth * 100,
                    $columnWidths
                );

                $style = trim($renderedTable->getAttribute('style'));
                $style = preg_replace(
                    '/(?:^|;)\s*(?:width|table-layout|border-collapse)\s*:[^;]*/i',
                    '',
                    $style
                ) ?? $style;
                $style = trim($style, " \t\n\r\0\x0B;");
                $renderedTable->setAttribute(
                    'class',
                    $index === 0 ? 'sppd-primary-grid' : 'sppd-continuation-grid'
                );
                $renderedTable->setAttribute(
                    'style',
                    ($style === '' ? '' : $style.';')
                        .'width:100%;table-layout:fixed;border-collapse:collapse'
                );
                $this->setTableColumnGroup($renderedTable, $columnPercentages);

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
                        $spannedWidths = array_slice($columnPercentages, $columnIndex, $columnSpan);
                        if (count($spannedWidths) !== $columnSpan) {
                            throw new RuntimeException('Rentang kolom tabel master SPPD tidak valid.');
                        }

                        $cellStyle = trim($cell->getAttribute('style'));
                        $cellStyle = preg_replace('/(?:^|;)\s*width\s*:[^;]*/i', '', $cellStyle) ?? $cellStyle;
                        $cellStyle = trim($cellStyle, " \t\n\r\0\x0B;");
                        $cellWidth = sprintf('%.4f%%', array_sum($spannedWidths));
                        $cell->setAttribute(
                            'style',
                            ($cellStyle === '' ? '' : $cellStyle.';')
                                .'width:'.$cellWidth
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
     * @return array{html: string, text: string, logo_width_mm: float}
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
            $logoWidth = sprintf('%.3fmm', $this->packageImageDimensions($image)['width_mm']);
            $textWidth = 'calc(100% - '.$logoWidth.')';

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
                    .'<colgroup><col style="width:'.$logoWidth.'" /><col style="width:'.$textWidth.'" /></colgroup>'
                    .'<tbody><tr>'
                    .'<td style="width:'.$logoWidth.';border:0;padding:0 6pt 4pt 0;vertical-align:top">'.$image.'</td>'
                    .'<td style="width:'.$textWidth.';border:0;padding:0 0 0 8px;vertical-align:middle;text-align:center">'
                    .$paragraphs
                    .'</td></tr><tr><td colspan="2" style="height:3px;border-top:1px solid #000;'
                    .'border-bottom:2px solid #000;padding:0;line-height:0"></td></tr></tbody></table>',
                'text' => $sourceText,
                'logo_width_mm' => (float) str_replace('mm', '', $logoWidth),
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

    public function isMasterDocument(
        ?string $key,
        ?string $templatePath = null,
        array $variantPaths = [],
        ?string $variant = null
    ): bool {
        return $this->pathForTemplate($key, $templatePath, $variantPaths, $variant) !== null;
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
