<?php

namespace App\Services;

class OutgoingLetterTextFormatter
{
    public static function format(?string $text): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim((string) $text));

        return preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;
    }

    /**
     * @return list<string>
     */
    public static function lines(?string $text): array
    {
        $normalized = self::format($text);

        return $normalized === '' ? [] : explode("\n", $normalized);
    }
}
