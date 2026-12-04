@extends('layouts/contentNavbarLayout')

@section('title', 'Dashboard Monitoring Surat Jalan')

@section('styles')
<style>
  .sj-dash-header {
    background: #fff;
    border-radius: 0.75rem;
    padding: 1rem 1.25rem;
    box-shadow: 0 2px 10px rgba(46, 38, 61, 0.06);
    border: 1px solid rgba(46, 38, 61, 0.06);
  }
  .sj-kpi-card {
    position: relative;
    overflow: hidden;
    border: none;
    border-radius: 0.75rem;
    color: #fff;
    box-shadow: 0 6px 18px rgba(46, 38, 61, 0.12);
    transition: transform 0.18s ease, box-shadow 0.18s ease;
    min-height: 118px;
  }
  .sj-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 24px rgba(46, 38, 61, 0.16);
  }
  .sj-kpi-blue   { background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%); }
  .sj-kpi-purple { background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%); }
  .sj-kpi-green  { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
  .sj-kpi-amber  { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
  .sj-kpi-icon-box {
    width: 46px;
    height: 46px;
    border-radius: 0.65rem;
    background: rgba(255, 255, 255, 0.18);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    flex-shrink: 0;
  }
  .sj-kpi-watermark {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 4rem;
    opacity: 0.14;
    pointer-events: none;
    line-height: 1;
  }
  .sj-kpi-value {
    font-size: 1.75rem;
    font-weight: 700;
    line-height: 1.15;
    letter-spacing: -0.02em;
  }
  .sj-kpi-label {
    font-size: 0.85rem;
    font-weight: 500;
    opacity: 0.94;
  }
  .sj-kpi-delta {
    font-size: 0.76rem;
    opacity: 0.9;
    margin-top: 0.35rem;
  }
  .sj-panel-card {
    border: 1px solid rgba(46, 38, 61, 0.06);
    border-radius: 0.75rem;
    box-shadow: 0 2px 10px rgba(46, 38, 61, 0.06);
  }
  .sj-donut-wrap {
    position: relative;
    width: 158px;
    height: 158px;
    flex-shrink: 0;
  }
  .sj-donut-center {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
    text-align: center;
  }
  .sj-donut-total {
    font-size: 1.5rem;
    font-weight: 700;
    color: #2e263d;
    line-height: 1.1;
  }
  .sj-donut-sub {
    font-size: 0.75rem;
    color: #7c758d;
  }
  .sj-cat-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.32rem 0;
    font-size: 0.82rem;
  }
  .sj-cat-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    flex-shrink: 0;
  }
  .sj-history-table th {
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #6d677b;
    background-color: #f8f7fa;
    white-space: nowrap;
  }
  .sj-history-table td {
    font-size: 0.83rem;
    vertical-align: middle;
  }
  .sj-spin {
    animation: sjSpin 0.8s linear infinite;
  }
  @keyframes sjSpin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
  }
</style>
@endsection

@section('content')
<div class="d-flex flex-column gap-4">

  {{-- Top Monitoring Header & Filter Bar --}}
  <div class="sj-dash-header">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
      <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
          <span class="badge bg-label-primary rounded-2 p-2">
            <i class="ri-bar-chart-box-line fs-5"></i>
          </span>
          <h4 class="mb-0 fw-bold">Dashboard Surat Jalan</h4>
          <span class="text-muted d-none d-sm-inline">|</span>
          <span class="text-muted fs-6">Monitoring Pengelolaan Barang Keluar (Non Product)</span>
        </div>
        <div class="mt-2 d-flex align-items-center gap-2 flex-wrap" id="sjPendingBannerWrap">
          @if ($pendingCount > 0)
            <a href="{{ route('surat-jalan.index', ['scope' => 'need_sign']) }}"
               class="badge bg-label-warning text-decoration-none px-3 py-2 d-inline-flex align-items-center gap-1">
              <i class="ri-quill-pen-line"></i>
              <span>Ada <strong>{{ $pendingCount }}</strong> Surat Jalan menunggu tanda tangan Anda</span>
              <i class="ri-arrow-right-s-line"></i>
            </a>
          @endif
          <span class="badge bg-label-secondary px-2 py-1" id="sjActivePeriodBadge">
            Periode: {{ $initialData['period_label'] ?? 'Semua Periode' }}
          </span>
          <span class="badge bg-label-info px-2 py-1 d-none" id="sjActiveScopeBadge"></span>
        </div>
      </div>

      <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="btn-group">
          <button type="button" class="btn btn-sm btn-success dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="ri-download-2-line me-1"></i>Export Data
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm">
            <li>
              <a class="dropdown-item sj-export-link" href="#" data-format="xlsx">
                <i class="ri-file-excel-2-line text-success me-2"></i>
                <span>Excel (.xlsx) — Multi-Sheet Lengkap</span>
              </a>
            </li>
            <li>
              <a class="dropdown-item sj-export-link" href="#" data-format="pdf">
                <i class="ri-file-pdf-2-line text-danger me-2"></i>
                <span>PDF (.pdf) — Laporan Siap Cetak</span>
              </a>
            </li>
            <li>
              <a class="dropdown-item sj-export-link" href="#" data-format="csv">
                <i class="ri-file-text-line text-secondary me-2"></i>
                <span>CSV (.csv) — Data Tabel Dokumen</span>
              </a>
            </li>
          </ul>
        </div>
        <a href="{{ route('surat-jalan.index') }}" class="btn btn-sm btn-outline-primary">
          <i class="ri-file-list-line me-1"></i>Data Surat Jalan
        </a>
        <a href="{{ route('surat-jalan.create') }}" class="btn btn-sm btn-primary">
          <i class="ri-add-line me-1"></i>Buat Surat Jalan
        </a>
      </div>
    </div>

    {{-- Interactive Range & Filter Strip --}}
    <div class="border-top pt-3 mt-3 d-flex flex-wrap align-items-end gap-2">
      <div>
        <label for="sjPeriodSelect" class="form-label small text-muted mb-1">Preset Periode</label>
        <select id="sjPeriodSelect" class="form-select form-select-sm" style="min-width: 170px;">
          @foreach ($periods as $opt)
            <option value="{{ $opt['value'] }}" @selected($opt['value'] === $period)>{{ $opt['label'] }}</option>
          @endforeach
          <option value="CUSTOM" @selected($period === 'CUSTOM')>Custom Range</option>
        </select>
      </div>

      <div>
        <label for="sjDateFrom" class="form-label small text-muted mb-1">Dari Tanggal</label>
        <input type="date" id="sjDateFrom" class="form-control form-control-sm"
               value="{{ $initialData['date_from'] ?? '' }}">
      </div>

      <div>
        <label for="sjDateTo" class="form-label small text-muted mb-1">Sampai Tanggal</label>
        <input type="date" id="sjDateTo" class="form-control form-control-sm"
               value="{{ $initialData['date_to'] ?? '' }}">
      </div>

      <div>
        <label for="sjStatusSelect" class="form-label small text-muted mb-1">Status</label>
        <select id="sjStatusSelect" class="form-select form-select-sm" style="min-width: 150px;">
          <option value="ALL" @selected(($initialData['status'] ?? 'ALL') === 'ALL')>Semua Status</option>
          <option value="COMPLETED" @selected(($initialData['status'] ?? '') === 'COMPLETED')>Selesai / Keluar</option>
          <option value="IN_PROGRESS" @selected(($initialData['status'] ?? '') === 'IN_PROGRESS')>Dalam Proses</option>
          <option value="REJECTED" @selected(($initialData['status'] ?? '') === 'REJECTED')>Ditolak</option>
        </select>
      </div>

      <div>
        <label for="sjDeptSelect" class="form-label small text-muted mb-1">Departemen</label>
        <select id="sjDeptSelect" class="form-select form-select-sm" style="min-width: 175px;">
          <option value="ALL">Semua Departemen</option>
          @foreach ($departments as $d)
            <option value="{{ $d['id'] }}" @selected((int) ($initialData['departement_id'] ?? 0) === (int) $d['id'])>{{ $d['label'] }}</option>
          @endforeach
        </select>
      </div>

      <div class="d-flex align-items-center gap-1 ms-auto">
        <button type="button" id="btnResetFilter" class="btn btn-sm btn-outline-secondary" title="Reset ke Semua Periode">
          <i class="ri-filter-off-line me-1"></i>Reset
        </button>
        <button type="button" id="btnRefreshDashboard" class="btn btn-sm btn-outline-secondary" title="Muat ulang data">
          <i class="ri-refresh-line" id="sjRefreshIcon"></i>
        </button>
      </div>
    </div>
  </div>

  {{-- Row 1: 4 Gradient KPI Cards --}}
  <div class="row g-3">
    <div class="col-sm-6 col-xl-3">
      <div class="card sj-kpi-card sj-kpi-blue h-100">
        <div class="card-body d-flex align-items-center gap-3 position-relative z-1">
          <div class="sj-kpi-icon-box">
            <i class="ri-file-list-3-line"></i>
          </div>
          <div>
            <div class="sj-kpi-value" id="kpiTotalRequests">{{ $initialData['kpis']['total_requests']['value'] ?? 0 }}</div>
            <div class="sj-kpi-label">Total Permintaan</div>
            <div class="sj-kpi-delta" id="kpiTotalRequestsDelta">{{ $initialData['kpis']['total_requests']['delta_text'] ?? '-' }}</div>
          </div>
        </div>
        <i class="ri-survey-line sj-kpi-watermark"></i>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card sj-kpi-card sj-kpi-purple h-100">
        <div class="card-body d-flex align-items-center gap-3 position-relative z-1">
          <div class="sj-kpi-icon-box">
            <i class="ri-truck-line"></i>
          </div>
          <div>
            <div class="sj-kpi-value" id="kpiGoodsOut">{{ $initialData['kpis']['goods_out']['value'] ?? 0 }}</div>
            <div class="sj-kpi-label">Barang Keluar</div>
            <div class="sj-kpi-delta" id="kpiGoodsOutDelta">{{ $initialData['kpis']['goods_out']['delta_text'] ?? '-' }}</div>
          </div>
        </div>
        <i class="ri-truck-fill sj-kpi-watermark"></i>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card sj-kpi-card sj-kpi-green h-100">
        <div class="card-body d-flex align-items-center gap-3 position-relative z-1">
          <div class="sj-kpi-icon-box">
            <i class="ri-checkbox-circle-line"></i>
          </div>
          <div>
            <div class="sj-kpi-value" id="kpiFulfillment">{{ $initialData['kpis']['fulfillment_rate']['formatted'] ?? '0,0%' }}</div>
            <div class="sj-kpi-label">Tingkat Pemenuhan</div>
            <div class="sj-kpi-delta" id="kpiFulfillmentDelta">{{ $initialData['kpis']['fulfillment_rate']['delta_text'] ?? '-' }}</div>
          </div>
        </div>
        <i class="ri-focus-3-line sj-kpi-watermark"></i>
      </div>
    </div>

    <div class="col-sm-6 col-xl-3">
      <div class="card sj-kpi-card sj-kpi-amber h-100">
        <div class="card-body d-flex align-items-center gap-3 position-relative z-1">
          <div class="sj-kpi-icon-box">
            <i class="ri-time-line"></i>
          </div>
          <div>
            <div class="sj-kpi-value" id="kpiLeadTime">{{ $initialData['kpis']['lead_time']['formatted'] ?? '-' }}</div>
            <div class="sj-kpi-label">Rata-rata Lead Time</div>
            <div class="sj-kpi-delta" id="kpiLeadTimeDelta">{{ $initialData['kpis']['lead_time']['delta_text'] ?? '-' }}</div>
          </div>
        </div>
        <i class="ri-calendar-schedule-line sj-kpi-watermark"></i>
      </div>
    </div>
  </div>

  {{-- Row 2: 12-Month Trend & Category Breakdown --}}
  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card sj-panel-card h-100">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2">
          <div class="d-flex align-items-center gap-2">
            <i class="ri-line-chart-line text-primary fs-5"></i>
            <h5 class="mb-0 fw-semibold">Tren Permintaan &amp; Pengeluaran Barang</h5>
          </div>
          <span class="badge bg-label-primary">12 Bulan Terakhir</span>
        </div>
        <div class="card-body pt-1">
          <div style="position: relative; height: 260px;">
            <canvas id="sjTrendChart"></canvas>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card sj-panel-card h-100">
        <div class="card-header d-flex align-items-center justify-content-between pb-2">
          <div class="d-flex align-items-center gap-2">
            <i class="ri-pie-chart-2-line text-primary fs-5"></i>
            <h5 class="mb-0 fw-semibold">Kategori Barang Keluar</h5>
          </div>
        </div>
        <div class="card-body d-flex flex-column justify-content-center">
          <div class="d-flex flex-column flex-sm-row flex-lg-column flex-xl-row align-items-center gap-3">
            <div class="sj-donut-wrap">
              <canvas id="sjCategoryChart"></canvas>
              <div class="sj-donut-center">
                <span class="sj-donut-total" id="donutTotalValue">{{ $initialData['categories']['total_requests'] ?? 0 }}</span>
                <span class="sj-donut-sub">Permintaan</span>
              </div>
            </div>
            <div class="flex-grow-1 w-100" id="sjCategoryLegend"></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  {{-- Row 3: Recent History & Department Summary --}}
  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card sj-panel-card h-100">
        <div class="card-header d-flex align-items-center justify-content-between pb-2">
          <div class="d-flex align-items-center gap-2">
            <i class="ri-list-check-2 text-primary fs-5"></i>
            <h5 class="mb-0 fw-semibold">Histori Terbaru</h5>
          </div>
          <a href="{{ route('surat-jalan.index') }}" class="text-primary fw-medium text-decoration-none small">
            Lihat Semua <i class="ri-arrow-right-line"></i>
          </a>
        </div>
        <div class="card-body pt-1">
          <div class="table-responsive">
            <table class="table table-sm table-hover sj-history-table mb-0">
              <thead>
                <tr>
                  <th style="width: 36px;">No</th>
                  <th>Tanggal</th>
                  <th>No. SJ</th>
                  <th>Dept</th>
                  <th>Nama Barang</th>
                  <th>Status</th>
                  <th class="text-center" style="width: 60px;">Aksi</th>
                </tr>
              </thead>
              <tbody id="sjHistoryBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card sj-panel-card h-100">
        <div class="card-header d-flex align-items-center justify-content-between pb-2">
          <div class="d-flex align-items-center gap-2">
            <i class="ri-building-2-line text-primary fs-5"></i>
            <h5 class="mb-0 fw-semibold">Rekap per Departemen</h5>
          </div>
        </div>
        <div class="card-body pt-1 d-flex flex-column justify-content-center">
          <div style="position: relative; height: 245px;" id="sjDeptChartWrap">
            <canvas id="sjDeptChart"></canvas>
          </div>
          <div id="sjDeptEmpty" class="text-center text-muted py-5 d-none">
            <i class="ri-inbox-line fs-2 d-block mb-1"></i>
            Belum ada pengajuan pada periode ini.
          </div>
        </div>
      </div>
    </div>
  </div>

</div>
@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const INITIAL_DATA = @json($initialData);
  const DATA_URL = @json(route('surat-jalan.dashboard.data'));
  const EXPORT_URL = @json(route('surat-jalan.dashboard.export'));
  const NEED_SIGN_URL = @json(route('surat-jalan.index', ['scope' => 'need_sign']));

  const periodSelect = document.getElementById('sjPeriodSelect');
  const dateFromInput = document.getElementById('sjDateFrom');
  const dateToInput = document.getElementById('sjDateTo');
  const statusSelect = document.getElementById('sjStatusSelect');
  const deptSelect = document.getElementById('sjDeptSelect');
  const resetBtn = document.getElementById('btnResetFilter');
  const refreshBtn = document.getElementById('btnRefreshDashboard');
  const refreshIcon = document.getElementById('sjRefreshIcon');

  let useCustomDates = Boolean(INITIAL_DATA.is_custom);
  let trendChart = null;
  let categoryChart = null;
  let deptChart = null;

  function monthBounds(ym) {
    const m = /^(\d{4})-(\d{2})$/.exec(ym || '');
    if (!m) return { from: '', to: '' };
    const year = parseInt(m[1], 10);
    const month = parseInt(m[2], 10);
    const lastDay = new Date(year, month, 0).getDate();
    return {
      from: `${m[1]}-${m[2]}-01`,
      to: `${m[1]}-${m[2]}-${String(lastDay).padStart(2, '0')}`
    };
  }

  function buildFilterParams() {
    const params = new URLSearchParams();
    if (useCustomDates) {
      params.set('period', 'CUSTOM');
      if (dateFromInput.value) params.set('date_from', dateFromInput.value);
      if (dateToInput.value) params.set('date_to', dateToInput.value);
    } else {
      params.set('period', periodSelect.value || 'ALL');
    }
    if (statusSelect.value && statusSelect.value !== 'ALL') {
      params.set('status', statusSelect.value);
    }
    if (deptSelect.value && deptSelect.value !== 'ALL') {
      params.set('departement_id', deptSelect.value);
    }
    return params;
  }

  function syncExportLinks() {
    const baseParams = buildFilterParams();
    document.querySelectorAll('.sj-export-link').forEach(link => {
      const fmt = link.dataset.format || 'xlsx';
      const p = new URLSearchParams(baseParams.toString());
      p.set('format', fmt);
      link.href = EXPORT_URL + '?' + p.toString();
    });
  }

  function escapeHtml(val) {
    return String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function renderKpis(data) {
    const k = data.kpis || {};
    document.getElementById('sjActivePeriodBadge').textContent = 'Periode: ' + (data.period_label || 'Semua Periode');

    const scopeBadge = document.getElementById('sjActiveScopeBadge');
    const extras = [];
    if (data.status && data.status !== 'ALL' && data.status_label) extras.push('Status: ' + data.status_label);
    if (data.departement_id && data.departement_label) extras.push('Dept: ' + data.departement_label);
    if (extras.length > 0) {
      scopeBadge.textContent = extras.join(' · ');
      scopeBadge.classList.remove('d-none');
    } else {
      scopeBadge.classList.add('d-none');
    }

    document.getElementById('kpiTotalRequests').textContent = k.total_requests?.value ?? 0;
    document.getElementById('kpiTotalRequestsDelta').textContent = k.total_requests?.delta_text ?? '-';

    document.getElementById('kpiGoodsOut').textContent = k.goods_out?.value ?? 0;
    document.getElementById('kpiGoodsOutDelta').textContent = k.goods_out?.delta_text ?? '-';

    document.getElementById('kpiFulfillment').textContent = k.fulfillment_rate?.formatted ?? '0,0%';
    document.getElementById('kpiFulfillmentDelta').textContent = k.fulfillment_rate?.delta_text ?? '-';

    document.getElementById('kpiLeadTime').textContent = k.lead_time?.formatted ?? '-';
    document.getElementById('kpiLeadTimeDelta').textContent = k.lead_time?.delta_text ?? '-';

    if (typeof data.pending_count === 'number') {
      const wrap = document.getElementById('sjPendingBannerWrap');
      const existing = wrap.querySelector('a');
      if (existing) existing.remove();
      if (data.pending_count > 0) {
        const badge = document.createElement('a');
        badge.href = NEED_SIGN_URL;
        badge.className = 'badge bg-label-warning text-decoration-none px-3 py-2 d-inline-flex align-items-center gap-1';
        badge.innerHTML = `<i class="ri-quill-pen-line"></i><span>Ada <strong>${data.pending_count}</strong> Surat Jalan menunggu tanda tangan Anda</span><i class="ri-arrow-right-s-line"></i>`;
        wrap.prepend(badge);
      }
    }
  }

  function renderTrendChart(trend) {
    if (typeof Chart === 'undefined') return;
    const ctx = document.getElementById('sjTrendChart').getContext('2d');
    const labels = trend?.labels || [];
    const reqData = trend?.requests || [];
    const outData = trend?.completed || [];
    const maxVal = Math.max(4, ...reqData, ...outData);

    const blueGrad = ctx.createLinearGradient(0, 0, 0, 240);
    blueGrad.addColorStop(0, 'rgba(37, 99, 235, 0.22)');
    blueGrad.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

    const purpleGrad = ctx.createLinearGradient(0, 0, 0, 240);
    purpleGrad.addColorStop(0, 'rgba(139, 92, 246, 0.20)');
    purpleGrad.addColorStop(1, 'rgba(139, 92, 246, 0.0)');

    if (trendChart) trendChart.destroy();
    trendChart = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [
          {
            label: 'Permintaan',
            data: reqData,
            borderColor: '#2563eb',
            backgroundColor: blueGrad,
            fill: true,
            tension: 0.32,
            borderWidth: 2.5,
            pointRadius: 3.5,
            pointHoverRadius: 6,
            pointBackgroundColor: '#2563eb',
            pointBorderColor: '#fff',
            pointBorderWidth: 1.5
          },
          {
            label: 'Barang Keluar',
            data: outData,
            borderColor: '#8b5cf6',
            backgroundColor: purpleGrad,
            fill: true,
            tension: 0.32,
            borderWidth: 2.5,
            pointRadius: 3.5,
            pointHoverRadius: 6,
            pointBackgroundColor: '#8b5cf6',
            pointBorderColor: '#fff',
            pointBorderWidth: 1.5
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: {
            position: 'top',
            labels: { usePointStyle: true, boxWidth: 8, font: { size: 12 } }
          },
          tooltip: { padding: 10, cornerRadius: 8 }
        },
        scales: {
          y: {
            beginAtZero: true,
            suggestedMax: maxVal <= 5 ? 5 : undefined,
            ticks: { precision: 0, color: '#7c758d' },
            grid: { color: 'rgba(46, 38, 61, 0.06)' }
          },
          x: {
            ticks: { color: '#7c758d', maxRotation: 0 },
            grid: { display: false }
          }
        }
      }
    });
  }

  function renderCategoryBreakdown(categories) {
    const items = categories?.items || [];
    document.getElementById('donutTotalValue').textContent = categories?.total_requests ?? 0;

    const legendEl = document.getElementById('sjCategoryLegend');
    if (items.length === 0) {
      legendEl.innerHTML = '<div class="text-muted small text-center py-2">Belum ada kategori tercatat pada periode ini.</div>';
    } else {
      legendEl.innerHTML = items.map(item => `
        <div class="sj-cat-row">
          <div class="d-flex align-items-center gap-2 text-truncate">
            <span class="sj-cat-dot" style="background:${escapeHtml(item.color)};"></span>
            <span class="text-truncate" title="${escapeHtml(item.label)}">${escapeHtml(item.label)}</span>
          </div>
          <div class="d-flex align-items-center gap-2 flex-shrink-0">
            <span class="fw-semibold">${item.percent}%</span>
            <span class="text-muted">(${item.count})</span>
          </div>
        </div>
      `).join('');
    }

    if (typeof Chart === 'undefined') return;
    const ctx = document.getElementById('sjCategoryChart').getContext('2d');
    if (categoryChart) categoryChart.destroy();

    const hasData = items.length > 0;
    categoryChart = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: hasData ? items.map(i => i.label) : ['Belum ada data'],
        datasets: [{
          data: hasData ? items.map(i => i.count) : [1],
          backgroundColor: hasData ? items.map(i => i.color) : ['#e5e7eb'],
          borderWidth: 2,
          borderColor: '#ffffff'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '66%',
        plugins: {
          legend: { display: false },
          tooltip: {
            enabled: hasData,
            callbacks: {
              label: function (context) {
                const it = items[context.dataIndex];
                return it ? ` ${it.label}: ${it.count} (${it.percent}%)` : '';
              }
            }
          }
        }
      }
    });
  }

  function renderHistory(rows) {
    const tbody = document.getElementById('sjHistoryBody');
    if (!rows || rows.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="7" class="text-center text-muted py-4">
            Belum ada histori Surat Jalan pada periode ini.
          </td>
        </tr>`;
      return;
    }

    tbody.innerHTML = rows.map(r => {
      const sjCell = r.can_view && r.url
        ? `<a href="${escapeHtml(r.url)}" class="fw-semibold text-primary text-decoration-none">${escapeHtml(r.sj_no)}</a>`
        : `<span class="fw-semibold text-dark">${escapeHtml(r.sj_no)}</span>`;

      const actionCell = r.can_view && r.url
        ? `<a href="${escapeHtml(r.url)}" class="btn btn-sm btn-icon btn-label-primary" title="Lihat Detail">
             <i class="ri-eye-line"></i>
           </a>`
        : `<span class="btn btn-sm btn-icon btn-label-secondary disabled" title="Akses terbatas (pemohon / signer / HR-GA)">
             <i class="ri-lock-line"></i>
           </span>`;

      return `
        <tr>
          <td class="text-muted">${r.no}</td>
          <td class="text-nowrap">${escapeHtml(r.date)}</td>
          <td class="text-nowrap">${sjCell}</td>
          <td><span class="badge bg-label-secondary">${escapeHtml(r.departement)}</span></td>
          <td class="text-truncate" style="max-width: 170px;" title="${escapeHtml(r.item_summary)}">${escapeHtml(r.item_summary)}</td>
          <td class="text-nowrap"><span class="badge ${escapeHtml(r.status_class)}">${escapeHtml(r.status_label)}</span></td>
          <td class="text-center">${actionCell}</td>
        </tr>`;
    }).join('');
  }

  const barValueLabelsPlugin = {
    id: 'sjBarValueLabels',
    afterDatasetsDraw(chart) {
      const { ctx } = chart;
      const meta = chart.getDatasetMeta(0);
      if (!meta || meta.hidden) return;
      ctx.save();
      ctx.font = '600 12px sans-serif';
      ctx.fillStyle = '#2e263d';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'bottom';
      meta.data.forEach((bar, index) => {
        const val = chart.data.datasets[0].data[index];
        if (val !== null && val !== undefined) {
          ctx.fillText(String(val), bar.x, bar.y - 4);
        }
      });
      ctx.restore();
    }
  };

  function renderDepartments(depts) {
    const labels = depts?.labels || [];
    const values = depts?.values || [];
    const wrap = document.getElementById('sjDeptChartWrap');
    const emptyEl = document.getElementById('sjDeptEmpty');

    if (labels.length === 0) {
      wrap.classList.add('d-none');
      emptyEl.classList.remove('d-none');
      if (deptChart) {
        deptChart.destroy();
        deptChart = null;
      }
      return;
    }

    wrap.classList.remove('d-none');
    emptyEl.classList.add('d-none');

    if (typeof Chart === 'undefined') return;
    const ctx = document.getElementById('sjDeptChart').getContext('2d');
    const maxVal = Math.max(4, ...values);

    if (deptChart) deptChart.destroy();
    deptChart = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Permintaan',
          data: values,
          backgroundColor: '#2563eb',
          borderRadius: 6,
          barPercentage: 0.56,
          categoryPercentage: 0.72
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { top: 22 } },
        plugins: {
          legend: { display: false },
          tooltip: {
            callbacks: {
              label: (ctxItem) => ` ${ctxItem.parsed.y} Surat Jalan`
            }
          }
        },
        scales: {
          y: {
            beginAtZero: true,
            suggestedMax: maxVal <= 4 ? 5 : maxVal + 1,
            ticks: { precision: 0, color: '#7c758d' },
            grid: { color: 'rgba(46, 38, 61, 0.06)' }
          },
          x: {
            ticks: { color: '#4b455c', font: { weight: '500' } },
            grid: { display: false }
          }
        }
      },
      plugins: [barValueLabelsPlugin]
    });
  }

  function renderAll(data) {
    useCustomDates = Boolean(data.is_custom);
    if (data.period) periodSelect.value = data.period;
    dateFromInput.value = data.date_from || '';
    dateToInput.value = data.date_to || '';
    renderKpis(data);
    renderTrendChart(data.trend);
    renderCategoryBreakdown(data.categories);
    renderHistory(data.recent_history);
    renderDepartments(data.departments);
    syncExportLinks();
  }

  async function reloadDashboard() {
    refreshBtn.disabled = true;
    refreshIcon.classList.add('sj-spin');
    syncExportLinks();
    try {
      const url = DATA_URL + '?' + buildFilterParams().toString();
      const res = await fetch(url, {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      });
      if (!res.ok) throw new Error('HTTP ' + res.status);
      const payload = await res.json();
      renderAll(payload);
    } catch (err) {
      console.error('Gagal memuat dashboard Surat Jalan:', err);
      if (window.Swal) {
        Swal.fire({ icon: 'error', title: 'Gagal memuat data', text: 'Silakan coba muat ulang halaman.' });
      }
    } finally {
      refreshBtn.disabled = false;
      refreshIcon.classList.remove('sj-spin');
    }
  }

  periodSelect.addEventListener('change', () => {
    const val = periodSelect.value;
    if (val === 'CUSTOM') {
      useCustomDates = true;
      if (!dateFromInput.value && !dateToInput.value) {
        dateFromInput.focus();
        syncExportLinks();
        return;
      }
    } else if (val === 'ALL') {
      useCustomDates = false;
      dateFromInput.value = '';
      dateToInput.value = '';
    } else {
      useCustomDates = false;
      const b = monthBounds(val);
      dateFromInput.value = b.from;
      dateToInput.value = b.to;
    }
    reloadDashboard();
  });

  function onDateInputChanged() {
    useCustomDates = Boolean(dateFromInput.value || dateToInput.value);
    periodSelect.value = useCustomDates ? 'CUSTOM' : 'ALL';
    reloadDashboard();
  }

  dateFromInput.addEventListener('change', onDateInputChanged);
  dateToInput.addEventListener('change', onDateInputChanged);
  statusSelect.addEventListener('change', reloadDashboard);
  deptSelect.addEventListener('change', reloadDashboard);
  refreshBtn.addEventListener('click', reloadDashboard);
  resetBtn.addEventListener('click', () => {
    useCustomDates = false;
    periodSelect.value = 'ALL';
    dateFromInput.value = '';
    dateToInput.value = '';
    statusSelect.value = 'ALL';
    deptSelect.value = 'ALL';
    reloadDashboard();
  });

  renderAll(INITIAL_DATA);
});
</script>
@endsection
