<?php

namespace App\Services;

use App\Models\Departement;
use App\Models\SuratJalan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SuratJalanDashboardService
{
    public function __construct(private SuratJalanService $sjService)
    {
    }

    /**
     * Build list of selectable periods (Semua Periode + months present / recent 12 months).
     */
    public function periodOptions(): array
    {
        $months = collect();
        $now = Carbon::now()->startOfMonth();

        for ($i = 0; $i < 12; $i++) {
            $months->push($now->copy()->subMonths($i)->format('Y-m'));
        }

        $dbDates = SuratJalan::query()
            ->where('status', '<>', SuratJalan::STATUS_DRAFT)
            ->get(['sj_date', 'created_at']);

        foreach ($dbDates as $row) {
            $dt = $this->effectiveDate($row);
            $months->push($dt->format('Y-m'));
        }

        $options = $months->unique()->sortDesc()->values()->map(fn (string $ym) => [
            'value' => $ym,
            'label' => $this->formatMonthIndo(Carbon::createFromFormat('!Y-m-d', $ym . '-01')),
        ])->all();

        array_unshift($options, [
            'value' => 'ALL',
            'label' => 'Semua Periode',
        ]);

        return $options;
    }

    /**
     * Pick initial period: current month if it has non-draft data, otherwise ALL when earlier data exists, or current month.
     */
    public function resolveDefaultPeriod(): string
    {
        $nowYm = Carbon::now()->format('Y-m');
        $nonDraft = SuratJalan::query()
            ->where('status', '<>', SuratJalan::STATUS_DRAFT)
            ->get(['sj_date', 'created_at']);

        if ($nonDraft->isEmpty()) {
            return $nowYm;
        }

        $hasCurrent = $nonDraft->contains(fn ($r) => $this->effectiveDate($r)->format('Y-m') === $nowYm);
        return $hasCurrent ? $nowYm : 'ALL';
    }

    /**
     * Build full dashboard payload (KPIs, 12-month trend, category donut, dept bar, latest 5 history rows).
     */
    public function getDashboardData(string $period, User $user): array
    {
        $isAll = strtoupper($period) === 'ALL' || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period);
        $anchorMonth = $isAll
            ? Carbon::now()->startOfMonth()
            : Carbon::createFromFormat('!Y-m-d', $period . '-01')->startOfMonth();

        $allRecords = SuratJalan::query()
            ->where('status', '<>', SuratJalan::STATUS_DRAFT)
            ->with([
                'departement:id,code,name',
                'signers:id,surat_jalan_id,step,user_id,group_departement_id,status',
                'items:id,surat_jalan_id,line_no,jenis_barang,qty,satuan',
            ])
            ->orderByDesc('created_at')
            ->get();

        if ($isAll) {
            $periodRecords = $allRecords;
            $prevRecords = collect();
            $periodLabel = 'Semua Periode';
        } else {
            $prevYm = $anchorMonth->copy()->subMonth()->format('Y-m');
            $periodRecords = $allRecords->filter(fn (SuratJalan $sj) => $this->effectiveDate($sj)->format('Y-m') === $period)->values();
            $prevRecords = $allRecords->filter(fn (SuratJalan $sj) => $this->effectiveDate($sj)->format('Y-m') === $prevYm)->values();
            $periodLabel = $this->formatMonthIndo($anchorMonth);
        }

        return [
            'period'          => $isAll ? 'ALL' : $period,
            'period_label'    => $periodLabel,
            'is_all'          => $isAll,
            'kpis'            => $this->buildKpis($periodRecords, $prevRecords, $isAll),
            'trend'           => $this->buildMonthlyTrend($allRecords, $anchorMonth),
            'categories'      => $this->buildCategoryBreakdown($periodRecords),
            'departments'     => $this->buildDepartmentBreakdown($periodRecords),
            'recent_history'  => $this->buildRecentHistory($periodRecords, $user),
        ];
    }

    private function effectiveDate(SuratJalan $sj): Carbon
    {
        return $sj->sj_date?->copy() ?? $sj->created_at->copy();
    }

    private function buildKpis(Collection $curr, Collection $prev, bool $isAll): array
    {
        $currTotal = $curr->count();
        $currCompleted = $curr->where('status', SuratJalan::STATUS_COMPLETED)->count();
        $currInProgress = $curr->where('status', SuratJalan::STATUS_IN_PROGRESS)->count();
        $currRejected = $curr->where('status', SuratJalan::STATUS_REJECTED)->count();
        $currRate = $currTotal > 0 ? round(($currCompleted / $currTotal) * 100, 1) : 0.0;
        $currLeadHours = $this->avgLeadHours($curr);

        $prevTotal = $prev->count();
        $prevCompleted = $prev->where('status', SuratJalan::STATUS_COMPLETED)->count();
        $prevRate = $prevTotal > 0 ? round(($prevCompleted / $prevTotal) * 100, 1) : 0.0;
        $prevLeadHours = $this->avgLeadHours($prev);

        return [
            'total_requests' => [
                'value'      => $currTotal,
                'delta_text' => $isAll
                    ? "{$currInProgress} dalam proses · {$currRejected} ditolak"
                    : $this->percentDeltaText($currTotal, $prevTotal),
                'delta_up'   => $currTotal >= $prevTotal,
                'sub_extra'  => "{$currInProgress} In Progress",
            ],
            'goods_out' => [
                'value'      => $currCompleted,
                'delta_text' => $isAll
                    ? ($currTotal > 0 ? "Disetujui & siap keluar" : "Belum ada data selesai")
                    : $this->percentDeltaText($currCompleted, $prevCompleted),
                'delta_up'   => $currCompleted >= $prevCompleted,
            ],
            'fulfillment_rate' => [
                'value'      => $currRate,
                'formatted'  => number_format($currRate, 1, ',', '.') . '%',
                'delta_text' => $isAll
                    ? "{$currCompleted} dari {$currTotal} pengajuan"
                    : $this->pointDeltaText($currRate, $prevRate),
                'delta_up'   => $currRate >= $prevRate,
            ],
            'lead_time' => [
                'hours'      => $currLeadHours,
                'formatted'  => $this->formatLeadDuration($currLeadHours),
                'delta_text' => $isAll
                    ? ($currLeadHours === null ? 'Menunggu transaksi selesai' : 'Rata-rata submit s/d HR-GA')
                    : $this->leadDeltaText($currLeadHours, $prevLeadHours),
                'delta_good' => $currLeadHours === null || $prevLeadHours === null || $currLeadHours <= $prevLeadHours,
            ],
        ];
    }

    private function avgLeadHours(Collection $records): ?float
    {
        $durations = $records
            ->filter(fn (SuratJalan $sj) => $sj->status === SuratJalan::STATUS_COMPLETED && $sj->submitted_at && $sj->completed_at)
            ->map(fn (SuratJalan $sj) => max(0.0, $sj->submitted_at->diffInMinutes($sj->completed_at) / 60.0));

        if ($durations->isEmpty()) {
            return null;
        }

        return round((float) $durations->avg(), 2);
    }

    private function formatLeadDuration(?float $hours): string
    {
        if ($hours === null) {
            return '-';
        }
        if ($hours < 24) {
            return number_format($hours, 1, ',', '.') . ' Jam';
        }
        return number_format($hours / 24, 1, ',', '.') . ' Hari';
    }

    private function percentDeltaText(int $curr, int $prev): string
    {
        if ($prev === 0) {
            return $curr > 0 ? "+{$curr} baru bulan ini" : 'Sama dengan bulan lalu';
        }
        $pct = round((($curr - $prev) / $prev) * 100, 1);
        $arrow = $pct >= 0 ? '↑' : '↓';
        $sign = $pct > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($pct, 1, ',', '.') . '% dari bulan lalu';
    }

    private function pointDeltaText(float $curr, float $prev): string
    {
        $diff = round($curr - $prev, 1);
        $arrow = $diff >= 0 ? '↑' : '↓';
        $sign = $diff > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($diff, 1, ',', '.') . '% dari bulan lalu';
    }

    private function leadDeltaText(?float $curr, ?float $prev): string
    {
        if ($curr === null) {
            return 'Belum ada dokumen selesai';
        }
        if ($prev === null) {
            return 'Rata-rata submit s/d selesai';
        }
        $diffDays = ($curr - $prev) / 24.0;
        $arrow = $diffDays <= 0 ? '↓' : '↑';
        if (abs($diffDays) < 1) {
            $diffHours = round($curr - $prev, 1);
            $sign = $diffHours > 0 ? '+' : '';
            return "{$arrow} {$sign}" . number_format($diffHours, 1, ',', '.') . ' jam dari bulan lalu';
        }
        $diffDays = round($diffDays, 1);
        $sign = $diffDays > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($diffDays, 1, ',', '.') . ' hari dari bulan lalu';
    }

    private function buildMonthlyTrend(Collection $allRecords, Carbon $anchorMonth): array
    {
        $labels = [];
        $requests = [];
        $completed = [];

        $grouped = $allRecords->groupBy(fn (SuratJalan $sj) => $this->effectiveDate($sj)->format('Y-m'));

        for ($i = 11; $i >= 0; $i--) {
            $m = $anchorMonth->copy()->subMonths($i);
            $ym = $m->format('Y-m');
            $bucket = $grouped->get($ym, collect());

            $labels[] = $this->shortMonthIndo($m);
            $requests[] = $bucket->count();
            $completed[] = $bucket->where('status', SuratJalan::STATUS_COMPLETED)->count();
        }

        return [
            'labels'    => $labels,
            'requests'  => $requests,
            'completed' => $completed,
        ];
    }

    private function buildCategoryBreakdown(Collection $records): array
    {
        $cfg = config('surat_jalan.kategori', []);
        $shortLabels = [
            'DIBUANG'         => 'Dibuang / Scrap',
            'TUKAR_GULING'    => 'Tukar Guling',
            'DIPERBAIKI'      => 'Diperbaiki / Repair',
            'SAMPLE_SUPPLIER' => 'Sample Supplier',
            'SAMPLE_CUSTOMER' => 'Sample Customer',
            'LAIN_LAIN'       => 'Lain-lain',
        ];
        $palette = [
            'DIBUANG'         => '#ef4444',
            'TUKAR_GULING'    => '#8b5cf6',
            'DIPERBAIKI'      => '#f59e0b',
            'SAMPLE_SUPPLIER' => '#3b82f6',
            'SAMPLE_CUSTOMER' => '#10b981',
            'LAIN_LAIN'       => '#64748b',
        ];

        $counts = [];
        foreach (array_keys($cfg) as $code) {
            $counts[$code] = 0;
        }

        foreach ($records as $sj) {
            $cats = (array) $sj->kategori;
            if (empty($cats)) {
                $counts['LAIN_LAIN'] = ($counts['LAIN_LAIN'] ?? 0) + 1;
                continue;
            }
            foreach ($cats as $code) {
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }

        $totalHits = array_sum($counts);
        $items = [];
        foreach ($counts as $code => $cnt) {
            if ($cnt === 0) {
                continue;
            }
            $items[] = [
                'code'    => $code,
                'label'   => $shortLabels[$code] ?? ($cfg[$code] ?? $code),
                'count'   => $cnt,
                'percent' => $totalHits > 0 ? round(($cnt / $totalHits) * 100) : 0,
                'color'   => $palette[$code] ?? '#6366f1',
            ];
        }

        usort($items, fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'total_requests' => $records->count(),
            'total_hits'     => $totalHits,
            'items'          => $items,
        ];
    }

    private function buildDepartmentBreakdown(Collection $records): array
    {
        $counts = [];
        foreach ($records as $sj) {
            $label = $sj->departement?->code ?: ($sj->departement?->name ?: 'Lainnya');
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        arsort($counts);

        $labels = [];
        $values = [];
        $others = 0;
        $i = 0;
        foreach ($counts as $dept => $cnt) {
            if ($i < 5) {
                $labels[] = $dept;
                $values[] = $cnt;
            } else {
                $others += $cnt;
            }
            $i++;
        }

        if ($others > 0) {
            $labels[] = 'Lainnya';
            $values[] = $others;
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    private function buildRecentHistory(Collection $records, User $user): array
    {
        return $records->take(6)->values()->map(function (SuratJalan $sj, int $idx) use ($user) {
            $firstItem = $sj->items->first();
            $extraCount = max(0, $sj->items->count() - 1);
            $itemSummary = $firstItem
                ? $firstItem->jenis_barang . ($extraCount > 0 ? " (+{$extraCount} item)" : '')
                : $sj->kepada;

            $canView = $this->sjService->canView($sj, $user);

            return [
                'no'           => $idx + 1,
                'date'         => $this->effectiveDate($sj)->format('d/m/Y'),
                'sj_no'        => $sj->sj_no ?: '(Draft)',
                'departement'  => $sj->departement?->code ?: ($sj->departement?->name ?: '-'),
                'kepada'       => $sj->kepada,
                'item_summary' => $itemSummary,
                'status'       => $sj->status,
                'status_label' => $this->shortStatusLabel($sj->status),
                'status_class' => $sj->statusBadgeClass(),
                'can_view'     => $canView,
                'url'          => $canView ? route('surat-jalan.show', $sj->uuid) : null,
            ];
        })->all();
    }

    private function shortStatusLabel(string $status): string
    {
        return match ($status) {
            SuratJalan::STATUS_COMPLETED   => 'Selesai / Keluar',
            SuratJalan::STATUS_IN_PROGRESS => 'Dalam Proses',
            SuratJalan::STATUS_REJECTED    => 'Ditolak',
            default                        => 'Draft',
        };
    }

    private function formatMonthIndo(Carbon $dt): string
    {
        $names = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return ($names[$dt->month] ?? $dt->format('M')) . ' ' . $dt->year;
    }

    private function shortMonthIndo(Carbon $dt): string
    {
        $names = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return ($names[$dt->month] ?? $dt->format('M')) . "'" . $dt->format('y');
    }
}
