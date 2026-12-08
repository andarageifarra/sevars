<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;

class OutgoingLetterHtmlSanitizer
{
    /**
     * @var list<string>
     */
    private const ALLOWED_ELEMENTS = [
        'a', 'b', 'blockquote', 'br', 'col', 'colgroup', 'div', 'em', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'hr', 'i', 'img', 'li', 'mark', 'ol', 'p', 's', 'span', 'strong', 'sub', 'sup',
        'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_CLASSES = [
        'master-letterhead',
        'sppd-letterhead',
        'outgoing-letter-fields',
        'sppd-metadata-grid',
        'sppd-primary-grid',
        'sppd-signature-block',
        'sppd-continuation-grid',
        'sppd-travel-page',
    ];

    /**
     * @var list<string>
     */
    private const ALLOWED_STYLES = [
        'background-color',
        'border',
        'border-bottom',
        'border-color',
        'border-left',
        'border-right',
        'border-style',
        'border-top',
        'border-width',
        'border-collapse',
        'box-sizing',
        'break-after',
        'break-before',
        'color',
        'display',
        'flex',
        'font-family',
        'font-size',
        'font-style',
        'font-weight',
        'height',
        'left',
        'letter-spacing',
        'line-height',
        'list-style-type',
        'margin',
        'margin-bottom',
        'margin-left',
        'margin-right',
        'margin-top',
        'max-width',
        'min-width',
        'overflow',
        'overflow-wrap',
        'padding',
        'padding-bottom',
        'padding-left',
        'padding-right',
        'padding-top',
        'page-break-after',
        'page-break-before',
        'position',
        'table-layout',
        'text-align',
        'text-decoration',
        'text-indent',
        'top',
        'vertical-align',
        'white-space',
        'width',
        'word-break',
    ];

    public function sanitize(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
                LIBXML_NONET
            );
            if (! $loaded) {
                throw new RuntimeException('Isi HTML surat tidak valid.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $body = $document->getElementsByTagName('body')->item(0);
        if ($body === null) {
            throw new RuntimeException('Isi HTML surat tidak dapat dibaca.');
        }

        $this->sanitizeChildren($body);
        $sanitized = '';
        foreach ($body->childNodes as $child) {
            $serialized = $document->saveHTML($child);
            if ($serialized !== false) {
                $sanitized .= $serialized;
            }
        }

        return $sanitized;
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (! in_array($tag, self::ALLOWED_ELEMENTS, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math'], true)) {
                    $parent->removeChild($child);

                    continue;
                }

                $this->unwrap($child);

                continue;
            }

            $this->sanitizeAttributes($child);
            $this->sanitizeChildren($child);
        }
    }

    private function sanitizeAttributes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if ($name === 'style') {
                $style = $this->sanitizeStyle($attribute->value);
                if ($style === '') {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute('style', $style);
                }

                continue;
            }

            if (in_array($name, ['colspan', 'rowspan', 'scope', 'start', 'width', 'height'], true)) {
                if (preg_match('/^\d{1,4}(?:%|px|mm|cm)?$/', $attribute->value) !== 1) {
                    $element->removeAttributeNode($attribute);
                }

                continue;
            }

            if ($name === 'href' && $element->tagName === 'a') {
                if (preg_match('/^(?:https?:\/\/|mailto:|#)/i', $attribute->value) !== 1) {
                    $element->removeAttributeNode($attribute);
                }

                continue;
            }

            if ($name === 'src' && $element->tagName === 'img') {
                if (preg_match('#^data:image/(?:png|jpeg|gif|webp);base64,[A-Za-z0-9+/]+={0,2}$#i', $attribute->value) !== 1) {
                    $element->removeAttributeNode($attribute);
                }

                continue;
            }

            if (in_array($name, ['alt', 'title'], true) && $element->tagName === 'img') {
                continue;
            }

            if ($name === 'class') {
                $allowedClasses = array_values(array_filter(
                    preg_split('/\s+/', trim($attribute->value)) ?: [],
                    static fn (string $className): bool => in_array($className, self::ALLOWED_CLASSES, true)
                ));
                if ($allowedClasses !== []) {
                    $element->setAttribute('class', implode(' ', $allowedClasses));
                } else {
                    $element->removeAttributeNode($attribute);
                }

                continue;
            }

            if ($name === 'data-page-break' && in_array($element->tagName, ['div', 'p'], true) && $attribute->value === 'true') {
                continue;
            }

            if ($name === 'data-page-break-after' && in_array($element->tagName, ['div', 'p'], true) && $attribute->value === 'true') {
                continue;
            }

            $element->removeAttributeNode($attribute);
        }
    }

    private function sanitizeStyle(string $style): string
    {
        $safeStyles = [];
        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);
            if (! in_array($property, self::ALLOWED_STYLES, true)
                || $value === ''
                || preg_match('/(?:url|expression|javascript|behavior|@import)/i', $value) === 1
                || preg_match('/^[\w\s.,#%()\'"\/+\-]+$/', $value) !== 1) {
                continue;
            }
            if ($property === 'position' && ! in_array(strtolower($value), ['relative', 'absolute', 'static'], true)) {
                continue;
            }
            $safeStyles[] = $property.': '.$value;
        }

        return implode('; ', $safeStyles);
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }
}
