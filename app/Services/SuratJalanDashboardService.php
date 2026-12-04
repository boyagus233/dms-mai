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
     * Build list of active departments for filtering.
     */
    public function departmentOptions(): array
    {
        return Departement::active()
            ->orderBy('code')
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(fn (Departement $d) => [
                'id'    => $d->id,
                'code'  => $d->code,
                'name'  => $d->name,
                'label' => $d->code ? "{$d->code} — {$d->name}" : $d->name,
            ])
            ->all();
    }

    /**
     * Normalize & validate incoming period / date range / status / departement filters.
     */
    public function resolveFilter(array $input): array
    {
        $rawPeriod = trim((string) ($input['period'] ?? ''));
        $rawFrom = $this->parseDateString($input['date_from'] ?? null);
        $rawTo = $this->parseDateString($input['date_to'] ?? null);

        $rawStatus = strtoupper(trim((string) ($input['status'] ?? 'ALL')));
        $allowedStatuses = [
            SuratJalan::STATUS_COMPLETED,
            SuratJalan::STATUS_IN_PROGRESS,
            SuratJalan::STATUS_REJECTED,
        ];
        $status = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : 'ALL';

        $deptRaw = $input['departement_id'] ?? null;
        $departementId = (is_numeric($deptRaw) && (int) $deptRaw > 0) ? (int) $deptRaw : null;
        $deptModel = $departementId ? Departement::find($departementId, ['id', 'code', 'name']) : null;
        if (!$deptModel) {
            $departementId = null;
        }

        $period = 'ALL';
        $isAll = true;
        $isCustom = false;
        $from = null;
        $to = null;
        $prevFrom = null;
        $prevTo = null;
        $deltaSuffix = 'dari bulan lalu';
        $periodLabel = 'Semua Periode';
        $anchorMonth = Carbon::now()->startOfMonth();

        if ($rawFrom !== null || $rawTo !== null) {
            $isAll = false;
            $isCustom = true;
            $period = 'CUSTOM';
            $from = $rawFrom ? Carbon::createFromFormat('!Y-m-d', $rawFrom) : null;
            $to = $rawTo ? Carbon::createFromFormat('!Y-m-d', $rawTo) : null;

            if ($from && $to && $from->gt($to)) {
                [$from, $to] = [$to, $from];
            }

            if ($from && $to) {
                $periodLabel = $this->formatShortDateIndo($from) . ' – ' . $this->formatShortDateIndo($to);
                $days = $from->diffInDays($to) + 1;
                $prevTo = $from->copy()->subDay();
                $prevFrom = $prevTo->copy()->subDays($days - 1);
                $deltaSuffix = 'dari periode sblmnya';
            } elseif ($from) {
                $periodLabel = 'Mulai ' . $this->formatShortDateIndo($from);
            } elseif ($to) {
                $periodLabel = 'S/d ' . $this->formatShortDateIndo($to);
            }

            $anchorMonth = ($to ?? $from ?? Carbon::now())->copy()->startOfMonth();
        } elseif (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $rawPeriod)) {
            $isAll = false;
            $period = $rawPeriod;
            $month = Carbon::createFromFormat('!Y-m-d', $period . '-01')->startOfMonth();
            $from = $month->copy();
            $to = $month->copy()->endOfMonth();

            $prevMonth = $month->copy()->subMonth();
            $prevFrom = $prevMonth->copy();
            $prevTo = $prevMonth->copy()->endOfMonth();

            $periodLabel = $this->formatMonthIndo($month);
            $anchorMonth = $month;
        }

        $statusLabels = [
            'ALL'                          => 'Semua Status',
            SuratJalan::STATUS_COMPLETED   => 'Selesai / Keluar',
            SuratJalan::STATUS_IN_PROGRESS => 'Dalam Proses',
            SuratJalan::STATUS_REJECTED    => 'Ditolak',
        ];

        return [
            'period'            => $period,
            'period_label'      => $periodLabel,
            'is_all'            => $isAll,
            'is_custom'         => $isCustom,
            'date_from'         => $from?->format('Y-m-d'),
            'date_to'           => $to?->format('Y-m-d'),
            'prev_from'         => $prevFrom?->format('Y-m-d'),
            'prev_to'           => $prevTo?->format('Y-m-d'),
            'delta_suffix'      => $deltaSuffix,
            'anchor_month'      => $anchorMonth,
            'status'            => $status,
            'status_label'      => $statusLabels[$status] ?? 'Semua Status',
            'departement_id'    => $departementId,
            'departement_label' => $deptModel
                ? ($deptModel->code ? "{$deptModel->code} — {$deptModel->name}" : $deptModel->name)
                : 'Semua Departemen',
        ];
    }

    /**
     * Build full dashboard payload (KPIs, 12-month trend, category donut, dept bar, latest 6 history rows).
     */
    public function getDashboardData(string|array $periodOrFilters, User $user): array
    {
        $input = is_array($periodOrFilters) ? $periodOrFilters : ['period' => $periodOrFilters];
        $filter = $this->resolveFilter($input);

        $allRecords = $this->queryNonDraftRecords($filter);
        $periodRecords = $this->filterByDateBounds($allRecords, $filter['date_from'], $filter['date_to']);
        $prevRecords = ($filter['prev_from'] && $filter['prev_to'])
            ? $this->filterByDateBounds($allRecords, $filter['prev_from'], $filter['prev_to'])
            : collect();

        return [
            'period'            => $filter['period'],
            'period_label'      => $filter['period_label'],
            'is_all'            => $filter['is_all'],
            'is_custom'         => $filter['is_custom'],
            'date_from'         => $filter['date_from'],
            'date_to'           => $filter['date_to'],
            'status'            => $filter['status'],
            'status_label'      => $filter['status_label'],
            'departement_id'    => $filter['departement_id'],
            'departement_label' => $filter['departement_label'],
            'kpis'              => $this->buildKpis($periodRecords, $prevRecords, $filter),
            'trend'             => $this->buildMonthlyTrend($allRecords, $filter['anchor_month']),
            'categories'        => $this->buildCategoryBreakdown($periodRecords),
            'departments'       => $this->buildDepartmentBreakdown($periodRecords),
            'recent_history'    => $this->buildRecentHistory($periodRecords, $user),
        ];
    }

    /**
     * Build full export dataset (summary KPIs + RBAC-filtered documents & flattened item rows).
     */
    public function getExportPayload(array $input, User $user): array
    {
        $filter = $this->resolveFilter($input);

        $allRecords = $this->queryNonDraftRecords($filter, true);
        $periodRecords = $this->filterByDateBounds($allRecords, $filter['date_from'], $filter['date_to']);
        $prevRecords = ($filter['prev_from'] && $filter['prev_to'])
            ? $this->filterByDateBounds($allRecords, $filter['prev_from'], $filter['prev_to'])
            : collect();

        $accessible = $periodRecords
            ->filter(fn (SuratJalan $sj) => $this->sjService->canView($sj, $user))
            ->values();

        $totalMatched = $periodRecords->count();
        $restrictedCount = max(0, $totalMatched - $accessible->count());

        $kategoriLabels = config('surat_jalan.kategori', []);
        $kepadaTipeLabels = config('surat_jalan.kepada_tipe', []);

        $documents = [];
        $itemRows = [];
        $itemSeq = 1;

        foreach ($accessible as $idx => $sj) {
            $cats = collect((array) $sj->kategori)
                ->map(fn ($code) => $code === 'LAIN_LAIN' && $sj->kategori_lain
                    ? 'Lain-lain: ' . $sj->kategori_lain
                    : ($kategoriLabels[$code] ?? $code))
                ->implode(', ');

            $itemsSummary = $sj->items->map(fn ($it) => $it->jenis_barang . ' (' . $it->qtyFormatted() . ')')->implode('; ');
            $totalQty = $sj->items->sum(fn ($it) => (float) $it->qty);

            $pendingSigner = $sj->currentSigner();
            $pendingLabel = $pendingSigner
                ? ($pendingSigner->signer_name ?: ($pendingSigner->groupDepartement?->name ?? 'HR-GA')) . ' (' . $pendingSigner->slotLabel() . ')'
                : '-';

            $leadHours = ($sj->status === SuratJalan::STATUS_COMPLETED && $sj->submitted_at && $sj->completed_at)
                ? round(max(0.0, $sj->submitted_at->diffInMinutes($sj->completed_at) / 60.0), 2)
                : null;

            $docRow = [
                'no'               => $idx + 1,
                'sj_no'            => $sj->sj_no ?: '(Draft)',
                'date'             => $this->effectiveDate($sj)->format('d/m/Y'),
                'departement'      => $sj->departement?->code ?: ($sj->departement?->name ?: '-'),
                'departement_full' => $sj->departement?->name ?: '-',
                'pemohon'          => $sj->creator?->name ?: '-',
                'kepada_tipe'      => $kepadaTipeLabels[$sj->kepada_tipe] ?? ($sj->kepada_tipe ?: '-'),
                'kepada'           => $sj->kepada,
                'no_kendaraan'     => $sj->no_kendaraan ?: '-',
                'kategori'         => $cats ?: '-',
                'items_summary'    => $itemsSummary ?: '-',
                'item_count'       => $sj->items->count(),
                'total_qty'        => $totalQty,
                'status'           => $sj->status,
                'status_label'     => $this->shortStatusLabel($sj->status),
                'pending_signer'   => $pendingLabel,
                'submitted_at'     => $sj->submitted_at?->format('d/m/Y H:i') ?: '-',
                'completed_at'     => $sj->completed_at?->format('d/m/Y H:i') ?: '-',
                'lead_time_hours'  => $leadHours,
                'lead_time_label'  => $this->formatLeadDuration($leadHours),
            ];
            $documents[] = $docRow;

            foreach ($sj->items as $item) {
                $itemRows[] = [
                    'no'           => $itemSeq++,
                    'sj_no'        => $docRow['sj_no'],
                    'date'         => $docRow['date'],
                    'departement'  => $docRow['departement'],
                    'pemohon'      => $docRow['pemohon'],
                    'kepada'       => $docRow['kepada'],
                    'kategori'     => $docRow['kategori'],
                    'status_label' => $docRow['status_label'],
                    'line_no'      => $item->line_no,
                    'jenis_barang' => $item->jenis_barang,
                    'qty'          => (float) $item->qty,
                    'satuan'       => $item->satuan ?: '-',
                    'keterangan'   => $item->keterangan ?: '-',
                ];
            }
        }

        return [
            'filter' => array_merge($filter, [
                'exported_at'     => Carbon::now()->format('d/m/Y H:i') . ' WIB',
                'exported_by'     => $user->name ?? 'User',
                'is_viewer_all'   => $user->hasAnyRole(config('surat_jalan.viewer_roles', [])),
                'total_matched'   => $totalMatched,
                'accessible_count'=> $accessible->count(),
                'restricted_count'=> $restrictedCount,
            ]),
            'kpis'        => $this->buildKpis($periodRecords, $prevRecords, $filter),
            'categories'  => $this->buildCategoryBreakdown($periodRecords),
            'departments' => $this->buildDepartmentBreakdown($periodRecords),
            'documents'   => $documents,
            'item_rows'   => $itemRows,
        ];
    }

    private function queryNonDraftRecords(array $filter, bool $forExport = false): Collection
    {
        $relations = [
            'departement:id,code,name',
            'signers:id,surat_jalan_id,step,slot,user_id,group_departement_id,signer_name,status',
            'items:id,surat_jalan_id,line_no,jenis_barang,qty,satuan,keterangan',
        ];
        if ($forExport) {
            $relations[] = 'creator:id,name';
            $relations[] = 'signers.groupDepartement:id,code,name';
        }

        $query = SuratJalan::query()
            ->where('status', '<>', SuratJalan::STATUS_DRAFT)
            ->with($relations)
            ->orderByDesc('sj_date')
            ->orderByDesc('created_at');

        if (($filter['status'] ?? 'ALL') !== 'ALL') {
            $query->where('status', $filter['status']);
        }
        if (!empty($filter['departement_id'])) {
            $query->where('departement_id', $filter['departement_id']);
        }

        return $query->get();
    }

    private function filterByDateBounds(Collection $records, ?string $from, ?string $to): Collection
    {
        if ($from === null && $to === null) {
            return $records;
        }

        return $records->filter(function (SuratJalan $sj) use ($from, $to) {
            $d = $this->effectiveDate($sj)->format('Y-m-d');
            if ($from !== null && $d < $from) {
                return false;
            }
            if ($to !== null && $d > $to) {
                return false;
            }
            return true;
        })->values();
    }

    private function parseDateString(mixed $val): ?string
    {
        $s = trim((string) ($val ?? ''));
        if ($s === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            return null;
        }
        $dt = Carbon::createFromFormat('!Y-m-d', $s);
        return ($dt && $dt->format('Y-m-d') === $s) ? $s : null;
    }

    private function formatShortDateIndo(Carbon $dt): string
    {
        $names = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return $dt->format('d') . ' ' . ($names[$dt->month] ?? $dt->format('M')) . ' ' . $dt->year;
    }

    private function effectiveDate(SuratJalan $sj): Carbon
    {
        return $sj->sj_date?->copy() ?? $sj->created_at->copy();
    }

    private function buildKpis(Collection $curr, Collection $prev, array $filter): array
    {
        $hasComparison = !($filter['is_all'] ?? true) && !empty($filter['prev_from']) && !empty($filter['prev_to']);
        $suffix = $filter['delta_suffix'] ?? 'dari bulan lalu';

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
                'delta_text' => !$hasComparison
                    ? "{$currInProgress} dalam proses · {$currRejected} ditolak"
                    : $this->percentDeltaText($currTotal, $prevTotal, $suffix),
                'delta_up'   => $currTotal >= $prevTotal,
                'sub_extra'  => "{$currInProgress} In Progress",
            ],
            'goods_out' => [
                'value'      => $currCompleted,
                'delta_text' => !$hasComparison
                    ? ($currTotal > 0 ? "Disetujui & siap keluar" : "Belum ada data selesai")
                    : $this->percentDeltaText($currCompleted, $prevCompleted, $suffix),
                'delta_up'   => $currCompleted >= $prevCompleted,
            ],
            'fulfillment_rate' => [
                'value'      => $currRate,
                'formatted'  => number_format($currRate, 1, ',', '.') . '%',
                'delta_text' => !$hasComparison
                    ? "{$currCompleted} dari {$currTotal} pengajuan"
                    : $this->pointDeltaText($currRate, $prevRate, $suffix),
                'delta_up'   => $currRate >= $prevRate,
            ],
            'lead_time' => [
                'hours'      => $currLeadHours,
                'formatted'  => $this->formatLeadDuration($currLeadHours),
                'delta_text' => !$hasComparison
                    ? ($currLeadHours === null ? 'Menunggu transaksi selesai' : 'Rata-rata submit s/d HR-GA')
                    : $this->leadDeltaText($currLeadHours, $prevLeadHours, $suffix),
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

    private function percentDeltaText(int $curr, int $prev, string $suffix = 'dari bulan lalu'): string
    {
        if ($prev === 0) {
            return $curr > 0 ? "+{$curr} baru pada periode ini" : "Sama {$suffix}";
        }
        $pct = round((($curr - $prev) / $prev) * 100, 1);
        $arrow = $pct >= 0 ? '↑' : '↓';
        $sign = $pct > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($pct, 1, ',', '.') . "% {$suffix}";
    }

    private function pointDeltaText(float $curr, float $prev, string $suffix = 'dari bulan lalu'): string
    {
        $diff = round($curr - $prev, 1);
        $arrow = $diff >= 0 ? '↑' : '↓';
        $sign = $diff > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($diff, 1, ',', '.') . "% {$suffix}";
    }

    private function leadDeltaText(?float $curr, ?float $prev, string $suffix = 'dari bulan lalu'): string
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
            return "{$arrow} {$sign}" . number_format($diffHours, 1, ',', '.') . " jam {$suffix}";
        }
        $diffDays = round($diffDays, 1);
        $sign = $diffDays > 0 ? '+' : '';
        return "{$arrow} {$sign}" . number_format($diffDays, 1, ',', '.') . " hari {$suffix}";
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
