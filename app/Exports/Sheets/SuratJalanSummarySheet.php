<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\SanitizesSpreadsheetCells;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SuratJalanSummarySheet implements FromArray, WithTitle, ShouldAutoSize, WithStyles
{
    use SanitizesSpreadsheetCells;

    private array $sectionRows = [];

    public function __construct(private array $payload)
    {
    }

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function array(): array
    {
        $f = $this->payload['filter'] ?? [];
        $k = $this->payload['kpis'] ?? [];
        $cats = $this->payload['categories']['items'] ?? [];
        $depts = $this->payload['departments'] ?? ['labels' => [], 'values' => []];

        $rows = [];
        $rows[] = ['LAPORAN MONITORING SURAT JALAN (BARANG KELUAR NON-PRODUCT)', '', '', ''];
        $rows[] = ['Perusahaan', $this->safeCell(config('surat_jalan.company.name', 'PT. METALART ASTRA INDONESIA')), '', ''];
        $rows[] = ['Periode / Range', $this->safeCell($f['period_label'] ?? 'Semua Periode'), 'Tanggal Dari', $f['date_from'] ?: '-'];
        $rows[] = ['Filter Status', $this->safeCell($f['status_label'] ?? 'Semua Status'), 'Tanggal Sampai', $f['date_to'] ?: '-'];
        $rows[] = ['Filter Departemen', $this->safeCell($f['departement_label'] ?? 'Semua Departemen'), 'Waktu Export', $f['exported_at'] ?? '-'];
        $rows[] = ['Diekspor Oleh', $this->safeCell($f['exported_by'] ?? '-'), 'Cakupan Data Detail', ($f['accessible_count'] ?? 0) . ' dari ' . ($f['total_matched'] ?? 0) . ' dokumen'];

        if (($f['restricted_count'] ?? 0) > 0) {
            $rows[] = ['Catatan Hak Akses', $f['restricted_count'] . ' dokumen departemen lain tidak disertakan di sheet detail sesuai kebijakan akses.', '', ''];
        }

        $rows[] = ['', '', '', ''];
        $this->sectionRows[] = count($rows) + 1;
        $rows[] = ['RINGKASAN KPI MONITORING', 'Nilai', 'Keterangan / Perbandingan', ''];
        $rows[] = ['Total Permintaan', $k['total_requests']['value'] ?? 0, $this->safeCell($k['total_requests']['delta_text'] ?? '-'), ''];
        $rows[] = ['Barang Keluar (Selesai)', $k['goods_out']['value'] ?? 0, $this->safeCell($k['goods_out']['delta_text'] ?? '-'), ''];
        $rows[] = ['Tingkat Pemenuhan', $this->safeCell($k['fulfillment_rate']['formatted'] ?? '0,0%'), $this->safeCell($k['fulfillment_rate']['delta_text'] ?? '-'), ''];
        $rows[] = ['Rata-rata Lead Time', $this->safeCell($k['lead_time']['formatted'] ?? '-'), $this->safeCell($k['lead_time']['delta_text'] ?? '-'), ''];

        $rows[] = ['', '', '', ''];
        $this->sectionRows[] = count($rows) + 1;
        $rows[] = ['REKAP PER KATEGORI BARANG KELUAR', 'Jumlah', 'Persentase', ''];
        if (empty($cats)) {
            $rows[] = ['Belum ada data pada periode ini', 0, '0%', ''];
        } else {
            foreach ($cats as $c) {
                $rows[] = [$this->safeCell($c['label']), (int) $c['count'], ((int) $c['percent']) . '%', ''];
            }
        }

        $rows[] = ['', '', '', ''];
        $this->sectionRows[] = count($rows) + 1;
        $rows[] = ['REKAP PER DEPARTEMEN', 'Jumlah Surat Jalan', '', ''];
        $deptLabels = $depts['labels'] ?? [];
        $deptValues = $depts['values'] ?? [];
        if (empty($deptLabels)) {
            $rows[] = ['Belum ada data pada periode ini', 0, '', ''];
        } else {
            foreach ($deptLabels as $i => $lbl) {
                $rows[] = [$this->safeCell($lbl), (int) ($deptValues[$i] ?? 0), '', ''];
            }
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => [
                'font' => ['bold' => true, 'size' => 13, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
            ],
        ];

        foreach ($this->sectionRows as $r) {
            $styles[$r] = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
            ];
        }

        return $styles;
    }
}
