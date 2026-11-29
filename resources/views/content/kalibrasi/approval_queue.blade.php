@extends('layouts/contentNavbarLayout')

@section('title', 'Kalibrasi Alat Ukur - Antrean Approval & Tanda Tangan')

@section('content')
<div class="row">
  <div class="col-12">

    @include('content.kalibrasi._tabs', [
      'activeTab'            => 'approval-queue',
      'pendingApprovalCount' => $items->total(),
    ])

    <div class="card shadow-sm border-0">
      <div class="card-header border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <h5 class="mb-0 fw-bold text-dark"><i class="ri-shield-check-line text-warning me-1"></i> Antrean Tanda Tangan &amp; Approval Kalibrasi</h5>
          <small class="text-muted">Alur tanda tangan 3 tahap: Pembuat Kalibrasi &rarr; Checker &rarr; Approver Akhir (berlaku untuk Internal &amp; Eksternal)</small>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover table-striped align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>No. Sertifikat</th>
              <th class="text-center">Tipe</th>
              <th>Alat Ukur</th>
              <th>Pembuat</th>
              <th>Progres TTD (3 Tahap)</th>
              <th>Tgl Kalibrasi</th>
              <th class="text-center">Hasil</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            @forelse($items as $item)
              @php
                $conc = $item->conclusion_badge;
                $current = $item->currentSigner();
                $isMyTurn = $current && (int) $current->user_id === (int) auth()->id();
              @endphp
              <tr>
                <td>
                  <span class="fw-bold font-monospace text-primary">{{ $item->certificate_number }}</span>
                  <br><small class="text-muted">Diajukan: {{ $item->created_at->diffForHumans() }}</small>
                </td>
                <td class="text-center">
                  @if($item->calibration_type === 'INTERNAL')
                    <span class="badge bg-label-primary">KI</span>
                  @else
                    <span class="badge bg-label-warning">KE</span>
                  @endif
                </td>
                <td>
                  <div class="fw-bold text-dark">{{ $item->alatUkur->name }}</div>
                  <small class="text-muted font-monospace">{{ $item->alatUkur->asset_code }}</small>
                </td>
                <td>
                  <div class="fw-semibold text-dark">{{ $item->technician?->name ?: 'User' }}</div>
                </td>
                <td>
                  @if($current)
                    <span class="badge {{ $isMyTurn ? 'bg-primary' : 'bg-warning text-dark' }} mb-1">
                      Tahap {{ $current->step }}/3 &bull; {{ $isMyTurn ? 'Giliran Anda' : $current->slot_label }}
                    </span>
                    <div class="small text-muted">{{ $current->signer_name }}</div>
                  @else
                    <span class="badge bg-label-secondary">{{ $item->status_badge['label'] }}</span>
                  @endif
                </td>
                <td>
                  <span class="fw-semibold">{{ $item->calibration_date->format('d/m/Y') }}</span>
                  <br><small class="text-muted">Next: {{ $item->next_due_date->format('d/m/Y') }}</small>
                </td>
                <td class="text-center">
                  <span class="badge {{ $conc['cls'] }} px-2 py-1">{{ $conc['label'] }}</span>
                </td>
                <td class="text-center">
                  @if($isMyTurn)
                    <a href="{{ route('kalibrasi.preview', ['kalibrasi' => $item->id, 'sign' => 1]) }}" class="btn btn-sm btn-success fw-bold shadow-sm">
                      <i class="ri-quill-pen-line me-1"></i> Tanda Tangani
                    </a>
                  @else
                    <a href="{{ route('kalibrasi.preview', $item->id) }}" class="btn btn-sm btn-outline-primary">
                      <i class="ri-eye-line me-1"></i> Lihat Progres
                    </a>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="8" class="text-center py-5 text-muted">
                  <i class="ri-shield-check-line fs-2 text-success d-block mb-2"></i>
                  Tidak ada antrean tanda tangan / approval pending saat ini.
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>

      @if($items->hasPages())
        <div class="card-footer border-top py-2">
          {{ $items->links() }}
        </div>
      @endif
    </div>
  </div>
</div>
@endsection
