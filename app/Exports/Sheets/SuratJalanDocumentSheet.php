<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\SanitizesSpreadsheetCells;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SuratJalanDocumentSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    use SanitizesSpreadsheetCells;

    public function __construct(private array $payload)
    {
    }

    public function title(): string
    {
        return 'Per Dokumen';
    }

    public function headings(): array
    {
        return [
            'No',
            'No. Surat Jalan',
            'Tanggal',
            'Departemen',
            'Pemohon',
            'Tipe Tujuan',
            'Kepada',
            'No. Kendaraan',
            'Kategori',
            'Ringkasan Barang Keluar',
            'Jml Item',
            'Status',
            'Menunggu Approval',
            'Waktu Submit',
            'Waktu Selesai',
            'Lead Time (Jam)',
        ];
    }

    public function array(): array
    {
        $docs = $this->payload['documents'] ?? [];
        if (empty($docs)) {
            return [[
                '-',
                'Tidak ada data Surat Jalan yang dapat diakses pada filter/rentang tanggal ini.',
                '', '', '', '', '', '', '', '', '', '', '', '', '', '',
            ]];
        }

        return array_map(fn (array $d) => [
            $d['no'],
            $this->safeCell($d['sj_no']),
            $this->safeCell($d['date']),
            $this->safeCell($d['departement']),
            $this->safeCell($d['pemohon']),
            $this->safeCell($d['kepada_tipe']),
            $this->safeCell($d['kepada']),
            $this->safeCell($d['no_kendaraan']),
            $this->safeCell($d['kategori']),
            $this->safeCell($d['items_summary']),
            $d['item_count'],
            $this->safeCell($d['status_label']),
            $this->safeCell($d['pending_signer']),
            $this->safeCell($d['submitted_at']),
            $this->safeCell($d['completed_at']),
            $d['lead_time_hours'] !== null ? $d['lead_time_hours'] : '-',
        ], $docs);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
            ],
        ];
    }
}
