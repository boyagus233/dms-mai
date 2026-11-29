@php
  $activeTab = $activeTab ?? 'index';
  $needFetch = !isset($dueActionableCount) || !isset($pendingReturnCount) || !isset($pendingApprovalCount);
  $navCounts = $needFetch ? \App\Models\Kalibrasi::navigationTabCounts() : [];
  $dueActionableCount = $dueActionableCount ?? ($navCounts['actionable_due'] ?? 0);
  $pendingReturnCount = $pendingReturnCount ?? ($navCounts['pending_return'] ?? 0);
  $pendingApprovalCount = $pendingApprovalCount ?? ($navCounts['pending_approval'] ?? 0);
  $isAdmin = auth()->user()?->hasRole('ADM');
@endphp

<div class="card mb-4 border-0 shadow-sm">
  <div class="card-body p-2 d-flex flex-wrap gap-2 align-items-center justify-content-between">
    <ul class="nav nav-pills flex-wrap gap-1">
      <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'alat-ukur' ? 'active fw-bold' : 'fw-semibold' }}" href="{{ route('alat-ukur.index') }}">
          <i class="ri-compass-3-line me-1"></i> Daftar Alat Ukur
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'index' ? 'active fw-bold' : 'fw-semibold' }}" href="{{ route('kalibrasi.index') }}">
          <i class="ri-alarm-warning-line me-1"></i> Perlu Kalibrasi
          @if($dueActionableCount > 0)
            <span class="badge rounded-pill {{ $activeTab === 'index' ? 'bg-white text-primary' : 'bg-danger' }} ms-1">{{ $dueActionableCount }}</span>
          @endif
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'pending-return' ? 'active fw-bold' : 'fw-semibold' }}" href="{{ route('kalibrasi.pending-return') }}">
          <i class="ri-truck-line me-1"></i> Pending Return (Di Vendor)
          @if($pendingReturnCount > 0)
            <span class="badge rounded-pill {{ $activeTab === 'pending-return' ? 'bg-white text-primary' : 'bg-info text-white' }} ms-1">{{ $pendingReturnCount }}</span>
          @endif
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'approval-queue' ? 'active fw-bold' : 'fw-semibold' }}" href="{{ route('kalibrasi.approval-queue') }}">
          <i class="ri-shield-check-line me-1"></i> Antrean Approval
          @if($pendingApprovalCount > 0)
            <span class="badge rounded-pill {{ $activeTab === 'approval-queue' ? 'bg-white text-primary' : 'bg-warning text-dark' }} ms-1">{{ $pendingApprovalCount }}</span>
          @endif
        </a>
      </li>
      <li class="nav-item">
        <a class="nav-link {{ $activeTab === 'archive' ? 'active fw-bold' : 'fw-semibold' }}" href="{{ route('kalibrasi.archive') }}">
          <i class="ri-archive-line me-1"></i> Arsip Sah &amp; Riwayat
        </a>
      </li>
    </ul>

    @if($isAdmin)
      <a href="{{ route('kalibrasi.reviewers') }}"
         class="btn btn-sm {{ $activeTab === 'reviewers' ? 'btn-primary fw-bold' : 'btn-outline-primary' }}">
        <i class="ri-user-settings-line me-1"></i> Pengaturan Reviewer
      </a>
    @endif
  </div>
</div>
