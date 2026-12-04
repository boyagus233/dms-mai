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

class SuratJalanItemsSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    use SanitizesSpreadsheetCells;

    public function __construct(private array $payload)
    {
    }

    public function title(): string
    {
        return 'Rincian Barang';
    }

    public function headings(): array
    {
        return [
            'No',
            'No. Surat Jalan',
            'Tanggal',
            'Departemen',
            'Pemohon',
            'Kepada',
            'Kategori',
            'Status SJ',
            'Baris Item',
            'Jenis Barang',
            'Qty',
            'Satuan',
            'Keterangan Item',
        ];
    }

    public function array(): array
    {
        $items = $this->payload['item_rows'] ?? [];
        if (empty($items)) {
            return [[
                '-',
                'Tidak ada rincian barang pada filter/rentang tanggal ini.',
                '', '', '', '', '', '', '', '', '', '', '',
            ]];
        }

        return array_map(fn (array $it) => [
            $it['no'],
            $this->safeCell($it['sj_no']),
            $this->safeCell($it['date']),
            $this->safeCell($it['departement']),
            $this->safeCell($it['pemohon']),
            $this->safeCell($it['kepada']),
            $this->safeCell($it['kategori']),
            $this->safeCell($it['status_label']),
            $it['line_no'],
            $this->safeCell($it['jenis_barang']),
            $it['qty'],
            $this->safeCell($it['satuan']),
            $this->safeCell($it['keterangan']),
        ], $items);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '059669']],
            ],
        ];
    }
}
