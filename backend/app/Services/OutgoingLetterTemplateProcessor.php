<?php

namespace App\Services;

use App\Models\OutgoingLetter;
use Illuminate\Support\Carbon;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class OutgoingLetterTemplateProcessor
{
    /**
     * @return list<string>
     */
    public function placeholders(string $path): array
    {
        return $this->template($path)->getVariables();
    }

    public function render(string $path, OutgoingLetter $letter): string
    {
        $processor = $this->template($path);
        $variables = $processor->getVariables();
        if ($variables === []) {
            $content = file_get_contents($path);
            if (! is_string($content)) {
                throw new RuntimeException('File template Word asli tidak dapat dibaca.');
            }

            return $content;
        }

        $values = array_merge(
            is_array($letter->placeholder_values) ? $letter->placeholder_values : [],
            $this->letterValues($letter)
        );

        foreach ($variables as $variable) {
            $value = $values[$variable] ?? '';
            $processor->setValue($variable, $this->plainText((string) $value));
        }

        $outputPath = tempnam(sys_get_temp_dir(), 'outgoing-letter-');
        if (! is_string($outputPath)) {
            throw new RuntimeException('File pratinjau Word tidak dapat dibuat.');
        }

        try {
            $processor->saveAs($outputPath);
            $content = file_get_contents($outputPath);
            if (! is_string($content)) {
                throw new RuntimeException('Dokumen Word hasil pemrosesan tidak dapat dibaca.');
            }

            return $content;
        } finally {
            if (is_file($outputPath)) {
                unlink($outputPath);
            }
        }
    }

    private function template(string $path): TemplateProcessor
    {
        if (! is_file($path)) {
            throw new RuntimeException('File template Word asli tidak ditemukan.');
        }

        return new TemplateProcessor($path);
    }

    /**
     * @return array<string, string>
     */
    private function letterValues(OutgoingLetter $letter): array
    {
        $dateValue = $letter->placeholder_values['letter_date'] ?? $letter->issued_at;
        $date = $dateValue
            ? Carbon::parse($dateValue)->translatedFormat('d F Y')
            : now()->translatedFormat('d F Y');
        $letterNumber = (string) ($letter->letter_number ?? $letter->registration_number ?? '');

        return [
            'letter_number' => $letterNumber,
            'nomor_surat' => $letterNumber,
            'nomor' => $letterNumber,
            'registration_number' => (string) ($letter->registration_number ?? ''),
            'agenda_number' => (string) ($letter->registration_number ?? ''),
            'subject' => (string) ($letter->subject ?? ''),
            'perihal' => (string) ($letter->subject ?? ''),
            'recipient' => (string) ($letter->recipient_name ?? ''),
            'recipient_name' => (string) ($letter->recipient_name ?? ''),
            'penerima' => (string) ($letter->recipient_name ?? ''),
            'recipient_position' => (string) ($letter->recipient_position ?? ''),
            'recipient_institution' => (string) ($letter->recipient_institution ?? ''),
            'recipient_address' => (string) ($letter->recipient_address ?? ''),
            'date' => $date,
            'letter_date' => $date,
            'issued_date' => $date,
            'tanggal' => $date,
            'tanggal_surat' => $date,
            'content' => (string) ($letter->content ?? ''),
            'body' => (string) ($letter->content ?? ''),
            'isi' => (string) ($letter->content ?? ''),
        ];
    }

    private function plainText(string $value): string
    {
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
