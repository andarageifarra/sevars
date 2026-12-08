<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    private const PRIORITY_LABELS = [
        'normal' => 'Biasa',
        'important' => 'Penting',
        'urgent' => 'Segera',
    ];

    private const LETTER_NATURE_CODES = [
        'normal' => 'B',
        'very_urgent' => 'SS',
        'urgent' => 'S',
        'confidential' => 'R',
    ];

    private const INCOMING_STATUS_LABELS = [
        'registered' => 'Tercatat',
        'verified' => 'Terverifikasi Kepala TU',
        'disposed' => 'Didisposisi',
        'in_progress' => 'Diproses',
        'completed' => 'Selesai',
        'archived' => 'Diarsipkan',
    ];

    private const OUTGOING_STATUS_LABELS = [
        'draft' => 'Draf',
        'in_review' => 'Review',
        'reviewed' => 'Siap Persetujuan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'issued' => 'Terbit',
        'signed' => 'Ditandatangani',
        'archived' => 'Diarsipkan',
    ];

    private const PHASE_LABELS = [
        'active' => 'Aktif',
        'inactive' => 'Inaktif',
        'expired' => 'Kedaluwarsa',
    ];

    /**
     * Export incoming letters with the same visibility and filters
     * as the registry listing.
     */
    public function incomingLetters(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', IncomingLetter::class);

        $query = IncomingLetter::with(['creator', 'archive.category', 'archive.classificationCode'])
            ->visibleTo($request->user());

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('registration_number', 'like', $search)
                ->orWhere('letter_number', 'like', $search)
                ->orWhere('sender', 'like', $search)
                ->orWhere('subject', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('letter_nature')) {
            $request->validate([
                'letter_nature' => ['required', Rule::in(IncomingLetter::allowedLetterNatures())],
            ]);
            $query->where('letter_nature', $request->string('letter_nature')->toString());
        }

        $query->orderBy('received_date', 'desc');

        $headers = ['No', 'Pengirim', 'No_surat_pengirim', 'tgl_surat_pengirim', 'tgl_diterima', 'no_agenda', 'ket (SS/S/R/DLL)', 'perihal', 'Status', 'Pencatat', 'Kategori', 'Klasifikasi', 'Fase Arsip'];

        $spreadsheet = $this->baseSheet('Surat Masuk', $headers);
        $sheet = $spreadsheet->getActiveSheet();
        $row = 2;

        $query->chunk(500, function ($letters) use ($sheet, &$row) {
            foreach ($letters as $letter) {
                $sheet->fromArray($this->safeSpreadsheetValues([
                    $row - 1,
                    $letter->sender,
                    $letter->letter_number,
                    $letter->letter_date?->format('d-m-Y'),
                    $letter->received_date?->format('d-m-Y'),
                    $letter->registration_number,
                    self::LETTER_NATURE_CODES[$letter->letter_nature] ?? '-',
                    $letter->subject,
                    self::INCOMING_STATUS_LABELS[$letter->status] ?? $letter->status,
                    $letter->creator?->name,
                    $letter->archive?->category?->name,
                    $letter->archive?->classificationCode?->code,
                    $letter->archive ? (self::PHASE_LABELS[$letter->archive->phase()] ?? '-') : '-',
                ]), null, "A{$row}");
                $row++;
            }
        });

        return $this->download($spreadsheet, 'laporan-surat-masuk');
    }

    /**
     * Export outgoing letters with the same visibility and filters
     * as the registry listing.
     */
    public function outgoingLetters(Request $request): StreamedResponse
    {
        Gate::authorize('viewAny', OutgoingLetter::class);

        $query = OutgoingLetter::with(['creator', 'template', 'archive.category'])
            ->visibleTo($request->user());

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('registration_number', 'like', $search)
                ->orWhere('letter_number', 'like', $search)
                ->orWhere('subject', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $query->orderByDesc('created_at');

        $headers = ['No', 'No. Registrasi', 'No. Surat', 'Perihal', 'Template', 'Prioritas', 'Status', 'Pembuat', 'Tgl. Dibuat', 'Disetujui Pada', 'Fase Arsip'];

        $spreadsheet = $this->baseSheet('Surat Keluar', $headers);
        $sheet = $spreadsheet->getActiveSheet();
        $row = 2;

        $query->chunk(500, function ($letters) use ($sheet, &$row) {
            foreach ($letters as $letter) {
                $sheet->fromArray($this->safeSpreadsheetValues([
                    $row - 1,
                    $letter->registration_number,
                    $letter->letter_number,
                    $letter->subject,
                    $letter->template_name ?? $letter->template?->name,
                    self::PRIORITY_LABELS[$letter->priority] ?? $letter->priority,
                    self::OUTGOING_STATUS_LABELS[$letter->status] ?? $letter->status,
                    $letter->creator?->name,
                    $letter->created_at?->format('d-m-Y'),
                    $letter->approved_at?->format('d-m-Y'),
                    $letter->archive ? (self::PHASE_LABELS[$letter->archive->phase()] ?? '-') : '-',
                ]), null, "A{$row}");
                $row++;
            }
        });

        return $this->download($spreadsheet, 'laporan-surat-keluar');
    }

    /**
     * @param  string[]  $headers
     */
    private function baseSheet(string $title, array $headers): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($headers, null, 'A1');

        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('DBEAFE');
        $sheet->freezePane('A2');

        foreach (range('A', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    private function download(Spreadsheet $spreadsheet, string $basename): StreamedResponse
    {
        $filename = $basename.'-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(
            function () use ($spreadsheet) {
                (new Xlsx($spreadsheet))->save('php://output');
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /**
     * Prefix formula-like strings so spreadsheet applications treat them as text.
     *
     * @param  list<mixed>  $values
     * @return list<mixed>
     */
    private function safeSpreadsheetValues(array $values): array
    {
        foreach ($values as $index => $value) {
            if (is_string($value)
                && preg_match('/^[\s\p{Z}\x{FEFF}]*[=+\-@]/u', $value) === 1) {
                $values[$index] = "'".$value;
            }
        }

        return $values;
    }
}
