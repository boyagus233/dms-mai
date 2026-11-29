@extends('layouts/contentNavbarLayout')

@section('title', 'Review & Tanda Tangan Dokumen Kalibrasi')

@section('styles')
<style>
  .kal-timeline { list-style: none; padding: 0; margin: 0; }
  .kal-timeline li { display: flex; gap: .75rem; padding: .65rem 0; border-bottom: 1px solid #eef0f2; }
  .kal-timeline li:last-child { border-bottom: 0; }
  .kal-timeline .dot { width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: .8rem; }
  .sig-pad-wrap { position: relative; }
  #sig-pad { display: block; width: 100%; height: 190px; border: 2px dashed #b4b8bd; border-radius: .5rem; background: #fff; touch-action: none; cursor: crosshair; }
  .sig-pad-hint { position: absolute; left: 0; right: 0; bottom: 14px; text-align: center; font-size: .8rem; color: #a1a4a8; pointer-events: none; }
  .sig-pad-wrap.has-ink .sig-pad-hint { display: none; }
  .my-stamp { max-height: 90px; max-width: 100%; object-fit: contain; background: #fff; border: 1px solid #eef0f2; border-radius: .375rem; padding: .25rem; }
</style>
@endsection

@section('content')
@php
  $statusBadge = $kalibrasi->status_badge;
  $pdfVersion = $kalibrasi->updated_at?->timestamp ?? time();
  $pdfUrl = route('kalibrasi.download-pdf', ['kalibrasi' => $kalibrasi->id, 'v' => $pdfVersion]);
  $dotClass = [
    'SIGNED'   => 'bg-success text-white',
    'PENDING'  => 'bg-warning text-dark',
    'REJECTED' => 'bg-danger text-white',
    'WAITING'  => 'bg-label-secondary',
  ];
@endphp

<div class="row">
  <div class="col-12">
    @if ($errors->any())
      <div class="alert alert-danger mb-3">
        @foreach (collect($errors->all())->unique() as $err)
          <div>{{ $err }}</div>
        @endforeach
      </div>
    @endif

    {{-- Header Action Bar --}}
    <div class="card shadow-sm border-0 mb-4">
      <div class="card-body py-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
          <a href="{{ route('kalibrasi.approval-queue') }}" class="btn btn-outline-secondary btn-sm">
            <i class="ri-arrow-left-line me-1"></i> Kembali
          </a>
          <div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <h5 class="mb-0 fw-bold font-monospace text-primary">{{ $kalibrasi->certificate_number }}</h5>
              <span class="badge {{ $kalibrasi->calibration_type === 'INTERNAL' ? 'bg-label-primary' : 'bg-label-warning' }}">
                {{ $kalibrasi->calibration_type }}
              </span>
              <span class="badge {{ $statusBadge['cls'] }}">{{ $statusBadge['label'] }}</span>
            </div>
            <small class="text-muted">
              {{ $kalibrasi->alatUkur->asset_code }} &mdash; {{ $kalibrasi->alatUkur->name }} | Tgl Kalibrasi: {{ $kalibrasi->calibration_date->format('d/m/Y') }}
            </small>
          </div>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
          <a href="{{ $pdfUrl }}" target="_blank" class="btn btn-outline-primary btn-sm">
            <i class="ri-download-2-line me-1"></i> Buka / Download PDF
          </a>

          @if($canReject)
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalReject">
              <i class="ri-close-line me-1"></i> Tolak (Reject)
            </button>
          @endif

          @if($canSign)
            <button type="button" class="btn btn-success btn-sm fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#signModal">
              <i class="ri-quill-pen-line me-1"></i> Tanda Tangan Sekarang (Tahap {{ $currentSigner->step }}/3)
            </button>
          @endif
        </div>
      </div>
    </div>

    {{-- Workflow Turn Status Banner --}}
    @if($kalibrasi->status === 'REJECTED')
      <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
        <i class="ri-close-circle-line fs-4"></i>
        <div>
          <div class="fw-bold">Pengajuan Ditolak</div>
          <div>Alasan: {{ $kalibrasi->rejection_note }}</div>
        </div>
      </div>
    @elseif($canSign && $currentSigner)
      <div class="alert alert-primary d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
          <i class="ri-quill-pen-line me-1"></i>
          Giliran Anda menandatangani <b>Tahap {{ $currentSigner->step }}/3 ({{ $currentSigner->slot_label }})</b>. Silakan periksa pratinjau PDF di kanan lalu klik <b>Tanda Tangan Sekarang</b>.
        </div>
        <button type="button" class="btn btn-sm btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#signModal">
          Tanda Tangan Sekarang
        </button>
      </div>
    @elseif($kalibrasi->status === 'PENDING_APPROVAL' && $currentSigner)
      <div class="alert alert-warning d-flex align-items-center gap-2 mb-4">
        <i class="ri-time-line fs-5"></i>
        <div>
          Menunggu tanda tangan <b>{{ $currentSigner->signer_name }}</b> pada <b>Tahap {{ $currentSigner->step }}/3 ({{ $currentSigner->slot_label }})</b>.
        </div>
      </div>
    @elseif($kalibrasi->status === 'COMPLETED')
      <div class="alert alert-success d-flex align-items-center gap-2 mb-4">
        <i class="ri-checkbox-circle-line fs-5"></i>
        <div>
          Seluruh tanda tangan (3/3) telah lengkap dan dokumen berstatus <b>Sah (COMPLETED)</b>.
        </div>
      </div>
    @endif

    {{-- Details & PDF Viewer Row --}}
    <div class="row g-4">
      <div class="col-12 col-lg-4">
        {{-- Timeline 3 Signer --}}
        <div class="card shadow-sm border-0 mb-4">
          <div class="card-header border-bottom py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="ri-quill-pen-line text-primary me-1"></i> Alur Tanda Tangan (3 Tahap)</h6>
          </div>
          <div class="card-body pt-2">
            <ul class="kal-timeline">
              @forelse($kalibrasi->signers as $s)
                @php $sb = $s->statusBadge(); @endphp
                <li>
                  <span class="dot {{ $dotClass[$s->status] ?? 'bg-label-secondary' }}">
                    @if($s->isSigned())<i class="ri-check-line"></i>@elseif($s->isRejected())<i class="ri-close-line"></i>@else{{ $s->step }}@endif
                  </span>
                  <div class="min-w-0 flex-grow-1">
                    <div class="d-flex align-items-center justify-content-between gap-1 flex-wrap">
                      <span class="fw-bold small text-dark">{{ $s->slot_label }}</span>
                      <span class="badge {{ $sb['cls'] }}" style="font-size: .68rem;">{{ $sb['label'] }}</span>
                    </div>
                    <div class="fw-semibold text-primary">{{ $s->signer_name }}</div>
                    <small class="text-muted d-block">{{ $s->signer_position ?: ($s->signer_nik ? 'NIK: ' . $s->signer_nik : '-') }}</small>
                    @if($s->signed_at)
                      <small class="text-muted d-block">{{ $s->signed_at->format('d/m/Y H:i:s') }}{{ $s->stamp_type ? ' · Mode: ' . $s->stamp_type : '' }}</small>
                    @endif
                    @if($s->note)
                      <small class="text-danger d-block">"{{ $s->note }}"</small>
                    @endif
                  </div>
                </li>
              @empty
                <li class="text-muted small">Data alur tanda tangan belum tersedia.</li>
              @endforelse
            </ul>
          </div>
        </div>

        {{-- Info Kalibrasi --}}
        <div class="card shadow-sm border-0 mb-4">
          <div class="card-header border-bottom py-3">
            <h6 class="mb-0 fw-bold text-dark"><i class="ri-information-line text-primary me-1"></i> Informasi Kalibrasi</h6>
          </div>
          <div class="card-body pt-3">
            <div class="mb-2">
              <label class="form-label text-muted small mb-0">Nama Alat Ukur</label>
              <div class="fw-bold text-dark">{{ $kalibrasi->alatUkur->name }}</div>
            </div>
            <div class="mb-2">
              <label class="form-label text-muted small mb-0">No. Alat Ukur</label>
              <div class="font-monospace fw-bold text-primary">{{ $kalibrasi->alatUkur->asset_code }}</div>
            </div>
            <div class="mb-2">
              <label class="form-label text-muted small mb-0">Merk / Model / SN</label>
              <div class="text-dark">{{ $kalibrasi->alatUkur->brand_model ?: '-' }} (SN: {{ $kalibrasi->alatUkur->serial_number ?: '-' }})</div>
            </div>
            @if($kalibrasi->calibration_type === 'EKSTERNAL')
              <div class="mb-2">
                <label class="form-label text-muted small mb-0">Vendor Kalibrasi</label>
                <div class="fw-semibold text-dark">{{ $kalibrasi->vendor_name ?: ($kalibrasi->vendor?->name ?: '-') }}</div>
              </div>
            @else
              <div class="mb-2">
                <label class="form-label text-muted small mb-0">Kalibrator Acuan</label>
                <div class="text-dark">{{ $kalibrasi->calibrator_used ?: ($kalibrasi->alatUkur->calibrator_ref ?: '-') }}</div>
              </div>
            @endif
            <div class="mb-3">
              <label class="form-label text-muted small mb-0">Kesimpulan Hasil</label>
              @php $conc = $kalibrasi->conclusion_badge; @endphp
              <div><span class="badge {{ $conc['cls'] }} px-2 py-1">{{ $conc['label'] }}</span></div>
            </div>
            <div class="border-top pt-3 small text-muted">
              <div class="d-flex justify-content-between mb-1">
                <span>Interval Alat:</span>
                <b>{{ $kalibrasi->alatUkur?->interval_label ?: '1 Tahun (12 Bulan)' }}</b>
              </div>
              <div class="d-flex justify-content-between mb-1">
                <span>Tanggal Kalibrasi:</span>
                <b>{{ $kalibrasi->calibration_date->format('d/m/Y') }}</b>
              </div>
              <div class="d-flex justify-content-between">
                <span>Jatuh Tempo Ulang:</span>
                <b class="text-primary">{{ $kalibrasi->next_due_date->format('d/m/Y') }}</b>
              </div>
            </div>
          </div>
        </div>
      </div>

      {{-- PDF Viewer Area --}}
      <div class="col-12 col-lg-8">
        <div class="card shadow-sm border-0 h-100">
          <div class="card-header border-bottom py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-dark"><i class="ri-file-pdf-2-line text-danger me-1"></i> Pratinjau Dokumen Gabungan (Live PDF Preview)</h6>
            <a href="{{ $pdfUrl }}" target="_blank" class="btn btn-xs btn-outline-secondary">
              <i class="ri-external-link-line me-1"></i> Buka Penuh
            </a>
          </div>
          <div class="card-body p-0" style="min-height: 750px;">
            <iframe src="{{ $pdfUrl }}#toolbar=1" width="100%" height="750px" style="border: none; border-radius: 0 0 8px 8px;"></iframe>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

{{-- Sign Modal --}}
@if($canSign && $currentSigner)
@php
  $signErrorKeys = ['sign_mode', 'signature_pad', 'save_to_profile', 'confirm'];
@endphp
<div class="modal fade" id="signModal" tabindex="-1" aria-labelledby="signModalTitle" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header border-bottom">
        <div>
          <h5 class="modal-title fw-bold" id="signModalTitle">Tanda Tangan &mdash; Tahap {{ $currentSigner->step }}/3</h5>
          <small class="text-muted">{{ $currentSigner->slot_label }} · {{ $myProfile['name'] }}</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>

      <form method="POST" id="sign-form" action="{{ route('kalibrasi.approve', $kalibrasi->id) }}">
        @csrf
        <input type="hidden" name="signature_pad" id="signature_pad_input">
        <input type="hidden" name="sign_mode" id="sign_mode_input" value="{{ $myStampUrl ? 'profile' : 'pad' }}">

        <div class="modal-body pt-3">
          @if ($errors->hasAny($signErrorKeys))
            <div class="alert alert-danger py-2 small mb-3">
              @foreach ($signErrorKeys as $k)
                @foreach ($errors->get($k) as $msg)<div>{{ $msg }}</div>@endforeach
              @endforeach
            </div>
          @endif

          <ul class="nav nav-tabs nav-fill mb-3" role="tablist">
            <li class="nav-item" role="presentation">
              <button type="button" class="nav-link {{ $myStampUrl ? '' : 'active' }}" data-bs-toggle="tab" data-bs-target="#sign-tab-pad" data-mode="pad" role="tab">
                <i class="ri-pencil-line me-1"></i> Gambar di Layar
              </button>
            </li>
            <li class="nav-item" role="presentation">
              <button type="button" class="nav-link {{ $myStampUrl ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#sign-tab-profile" data-mode="profile" role="tab">
                <i class="ri-user-line me-1"></i> Stamp Profil / QR
              </button>
            </li>
          </ul>

          <div class="tab-content p-0">
            <div class="tab-pane fade {{ $myStampUrl ? '' : 'show active' }}" id="sign-tab-pad" role="tabpanel">
              <div class="sig-pad-wrap">
                <canvas id="sig-pad" aria-label="Area tanda tangan"></canvas>
                <span class="sig-pad-hint">Gores tanda tangan Anda di sini</span>
              </div>
              <div class="d-flex justify-content-between align-items-center mt-2">
                <div class="form-check mb-0">
                  <input class="form-check-input" type="checkbox" name="save_to_profile" value="1" id="save_to_profile">
                  <label class="form-check-label small" for="save_to_profile">Simpan sebagai tanda tangan profil saya</label>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="pad-clear">
                  <i class="ri-eraser-line me-1"></i> Ulangi
                </button>
              </div>
            </div>

            <div class="tab-pane fade {{ $myStampUrl ? 'show active' : '' }}" id="sign-tab-profile" role="tabpanel">
              <div class="text-center border rounded p-3">
                @if($myStampUrl)
                  <img src="{{ $myStampUrl }}" class="my-stamp" alt="TTD Profil {{ $myProfile['name'] }}">
                  <div class="small text-success mt-2">
                    <i class="ri-checkbox-circle-line me-1"></i> Gambar tanda tangan profil Anda akan dipasang pada kotak {{ $currentSigner->slot_label }}.
                  </div>
                @else
                  <i class="ri-qr-code-line fs-1 text-primary"></i>
                  <div class="small text-muted mt-1">
                    Profil Anda belum memiliki gambar tanda tangan tersimpan. Sistem akan memasang <b>QR Stamp Digital</b> (Nama, Jabatan &amp; Waktu Sign).
                  </div>
                @endif
              </div>
            </div>
          </div>

          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="confirm" value="1" id="sign-confirm" required>
            <label class="form-check-label small" for="sign-confirm">
              Saya telah memeriksa dokumen kalibrasi ini dan menyetujuinya sebagai <b>{{ $currentSigner->slot_label }}</b>.
            </label>
          </div>
        </div>

        <div class="modal-footer border-top">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-success fw-bold" id="sign-submit">
            <i class="ri-quill-pen-line me-1"></i> Tanda Tangani &amp; Lanjutkan
          </button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif

{{-- Reject Modal --}}
@if($canReject)
<div class="modal fade" id="modalReject" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form action="{{ route('kalibrasi.reject', $kalibrasi->id) }}" method="POST">
        @csrf
        <div class="modal-header border-bottom py-3">
          <h5 class="modal-title fw-bold text-danger"><i class="ri-close-circle-line me-1"></i> Tolak Pengajuan Kalibrasi</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body py-4">
          <p class="mb-2">Silakan tuliskan alasan penolakan dokumen kalibrasi ini:</p>
          <textarea name="rejection_note" class="form-control" rows="4" placeholder="Contoh: Hasil ukur melewati batas toleransi / lampiran PDF kurang jelas..." required></textarea>
        </div>
        <div class="modal-footer border-top py-2">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger btn-sm fw-bold">Konfirmasi Penolakan</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif
@endsection

@section('page-script')
@if($canSign && $currentSigner)
<script>
  (function () {
    const modalEl = document.getElementById('signModal');
    const form = document.getElementById('sign-form');
    const canvas = document.getElementById('sig-pad');
    if (!modalEl || !form || !canvas) return;

    const wrap = canvas.closest('.sig-pad-wrap');
    const padInput = document.getElementById('signature_pad_input');
    const modeInput = document.getElementById('sign_mode_input');
    const ctx = canvas.getContext('2d');
    let drawn = false, drawing = false, last = null;

    function resetPad() {
      const ratio = Math.max(window.devicePixelRatio || 1, 1);
      const w = canvas.offsetWidth, h = canvas.offsetHeight;
      if (w < 10 || h < 10) return;
      canvas.width = w * ratio;
      canvas.height = h * ratio;
      ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      ctx.lineWidth = 2.4;
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.strokeStyle = '#0b2a6f';
      ctx.fillStyle = '#0b2a6f';
      drawn = false;
      wrap.classList.remove('has-ink');
    }

    const pos = (e) => {
      const r = canvas.getBoundingClientRect();
      return { x: e.clientX - r.left, y: e.clientY - r.top };
    };

    canvas.addEventListener('pointerdown', (e) => {
      e.preventDefault();
      drawing = true;
      last = pos(e);
      canvas.setPointerCapture(e.pointerId);
      ctx.beginPath();
      ctx.arc(last.x, last.y, 1.2, 0, Math.PI * 2);
      ctx.fill();
      drawn = true;
      wrap.classList.add('has-ink');
    });

    canvas.addEventListener('pointermove', (e) => {
      if (!drawing) return;
      const p = pos(e);
      ctx.beginPath();
      ctx.moveTo(last.x, last.y);
      ctx.lineTo(p.x, p.y);
      ctx.stroke();
      last = p;
    });

    ['pointerup', 'pointercancel'].forEach(ev => canvas.addEventListener(ev, () => { drawing = false; }));
    document.getElementById('pad-clear')?.addEventListener('click', resetPad);

    function trimmedDataUrl() {
      const { width, height } = canvas;
      const data = ctx.getImageData(0, 0, width, height).data;
      let minX = width, minY = height, maxX = -1, maxY = -1;
      for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
          if (data[(y * width + x) * 4 + 3] > 0) {
            if (x < minX) minX = x;
            if (x > maxX) maxX = x;
            if (y < minY) minY = y;
            if (y > maxY) maxY = y;
          }
        }
      }
      if (maxX < 0) return null;
      const pad = 12;
      minX = Math.max(0, minX - pad);
      minY = Math.max(0, minY - pad);
      maxX = Math.min(width - 1, maxX + pad);
      maxY = Math.min(height - 1, maxY + pad);
      const out = document.createElement('canvas');
      out.width = maxX - minX + 1;
      out.height = maxY - minY + 1;
      out.getContext('2d').drawImage(canvas, minX, minY, out.width, out.height, 0, 0, out.width, out.height);
      return out.toDataURL('image/png');
    }

    modalEl.querySelectorAll('[data-mode]').forEach(tab => {
      tab.addEventListener('shown.bs.tab', () => {
        modeInput.value = tab.dataset.mode;
        if (tab.dataset.mode === 'pad' && !drawn) resetPad();
      });
    });

    modalEl.addEventListener('shown.bs.modal', () => {
      if (modeInput.value === 'pad' && !drawn) resetPad();
    });

    form.addEventListener('submit', (e) => {
      if (modeInput.value === 'pad') {
        const url = drawn ? trimmedDataUrl() : null;
        if (!url) {
          e.preventDefault();
          alert('Silakan gambar tanda tangan Anda di area yang tersedia.');
          return;
        }
        padInput.value = url;
      } else {
        padInput.value = '';
      }
      if (!document.getElementById('sign-confirm').checked) {
        e.preventDefault();
        alert('Centang pernyataan konfirmasi terlebih dahulu.');
        return;
      }
      document.getElementById('sign-submit').disabled = true;
    });

    @if($autoOpenSign || $errors->hasAny(['sign_mode', 'signature_pad', 'save_to_profile', 'confirm']))
      window.addEventListener('load', () => {
        if (window.bootstrap) {
          bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
      });
    @endif
  })();
</script>
@endif
@endsection
