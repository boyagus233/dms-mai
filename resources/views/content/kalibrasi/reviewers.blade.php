@extends('layouts/contentNavbarLayout')

@section('title', 'Pengaturan Reviewer Kalibrasi (Admin)')

@section('content')
<div class="row">
  <div class="col-12">
    @include('content.kalibrasi._tabs', ['activeTab' => 'reviewers'])

    <div class="row g-4">
      <div class="col-12 col-lg-8">
        <div class="card shadow-sm border-0">
          <div class="card-header border-bottom py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
              <h5 class="mb-0 fw-bold text-dark">
                <i class="ri-user-settings-line text-primary me-1"></i> Pengaturan Reviewer Kalibrasi (Khusus Admin)
              </h5>
              <small class="text-muted">Atur PIC pemeriksa (Checker) dan penyetuju akhir (Approver) jika ada perubahan struktur atau karyawan resign.</small>
            </div>
            <span class="badge bg-label-danger"><i class="ri-shield-keyhole-line me-1"></i> Admin Only</span>
          </div>

          <div class="card-body pt-4">
            @if($errors->any())
              <div class="alert alert-danger mb-4">
                <ul class="mb-0 ps-3">
                  @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                  @endforeach
                </ul>
              </div>
            @endif

            <form action="{{ route('kalibrasi.reviewers.update') }}" method="POST">
              @csrf
              @method('PUT')

              <div class="mb-4">
                <label class="form-label fw-bold" for="checker_user_id">
                  Tahap 2 &mdash; Diperiksa Oleh (Checker) <span class="text-danger">*</span>
                </label>
                <select name="checker_user_id" id="checker_user_id"
                        class="form-select searchable-select @error('checker_user_id') is-invalid @enderror"
                        data-placeholder="-- Pilih User Checker --" required>
                  <option value="">-- Pilih User Checker --</option>
                  @foreach($users as $u)
                    @php
                      $displayName = $u->employee?->name ?: $u->name;
                      $nik = $u->user_name ? " ({$u->user_name})" : '';
                      $pos = $u->employee?->positions?->name ? " - {$u->employee->positions->name}" : '';
                      $sig = ($u->signature || $u->employee?->signature) ? '' : ' [QR Stamp]';
                    @endphp
                    <option value="{{ $u->id }}" @selected((int) old('checker_user_id', $checkerRow?->user_id) === (int) $u->id)>
                      {{ $displayName }}{{ $nik }}{{ $pos }}{{ $sig }}
                    </option>
                  @endforeach
                </select>
                <small class="text-muted d-block mt-1">
                  Bertanggung jawab memeriksa hasil kalibrasi &amp; lampiran sebelum diteruskan ke Approver (default: Pak Didik S.).
                </small>
              </div>

              <div class="mb-4">
                <label class="form-label fw-bold" for="approver_user_id">
                  Tahap 3 &mdash; Disetujui Oleh (Approver Akhir) <span class="text-danger">*</span>
                </label>
                <select name="approver_user_id" id="approver_user_id"
                        class="form-select searchable-select @error('approver_user_id') is-invalid @enderror"
                        data-placeholder="-- Pilih User Approver --" required>
                  <option value="">-- Pilih User Approver --</option>
                  @foreach($users as $u)
                    @php
                      $displayName = $u->employee?->name ?: $u->name;
                      $nik = $u->user_name ? " ({$u->user_name})" : '';
                      $pos = $u->employee?->positions?->name ? " - {$u->employee->positions->name}" : '';
                      $sig = ($u->signature || $u->employee?->signature) ? '' : ' [QR Stamp]';
                    @endphp
                    <option value="{{ $u->id }}" @selected((int) old('approver_user_id', $approverRow?->user_id) === (int) $u->id)>
                      {{ $displayName }}{{ $nik }}{{ $pos }}{{ $sig }}
                    </option>
                  @endforeach
                </select>
                <small class="text-muted d-block mt-1">
                  Bertanggung jawab memberikan persetujuan akhir hingga sertifikat sah &amp; alat aktif kembali (default: Bu Rona Sari Rokhman).
                </small>
              </div>

              <div class="p-3 bg-lighter rounded border mb-4">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" id="apply_to_open_docs" name="apply_to_open_docs" value="1" checked>
                  <label class="form-check-label fw-semibold text-dark" for="apply_to_open_docs">
                    Terapkan perubahan ke dokumen kalibrasi yang masih menunggu TTD (PENDING / WAITING)
                  </label>
                </div>
                <small class="text-muted d-block mt-1 ps-4">
                  Saat ini terdapat <b>{{ number_format($openPendingCount) }}</b> pengajuan kalibrasi yang sedang berjalan. Tahap yang sudah ditandatangani (<code>SIGNED</code>) tidak akan berubah.
                </small>
              </div>

              <div class="d-flex justify-content-end gap-2">
                <a href="{{ route('kalibrasi.index') }}" class="btn btn-outline-secondary">Kembali</a>
                <button type="submit" class="btn btn-primary fw-bold shadow-sm">
                  <i class="ri-save-3-line me-1"></i> Simpan Konfigurasi Reviewer
                </button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-4">
        <div class="card shadow-sm border-0">
          <div class="card-header border-bottom py-3">
            <h6 class="mb-0 fw-bold"><i class="ri-git-commit-line text-primary me-1"></i> Alur Pengesahan 3 Tahap</h6>
          </div>
          <div class="card-body pt-3">
            <div class="d-flex align-items-start gap-2 mb-3 pb-3 border-bottom">
              <span class="badge bg-primary rounded-pill">1</span>
              <div>
                <div class="fw-bold text-dark">User Pembuat Kalibrasi</div>
                <small class="text-muted">Otomatis sesuai akun yang menginput kalibrasi internal atau eksternal. Wajib tanda tangan manual terlebih dahulu setelah submit (tanpa auto-sign).</small>
              </div>
            </div>
            <div class="d-flex align-items-start gap-2 mb-3 pb-3 border-bottom">
              <span class="badge bg-info rounded-pill">2</span>
              <div>
                <div class="fw-bold text-dark">Diperiksa Oleh (Checker)</div>
                <small class="text-muted">Saat ini: <b>{{ $checkerRow?->user?->employee?->name ?: ($checkerRow?->user?->name ?: 'Belum dipilih') }}</b></small>
              </div>
            </div>
            <div class="d-flex align-items-start gap-2">
              <span class="badge bg-success rounded-pill">3</span>
              <div>
                <div class="fw-bold text-dark">Disetujui Oleh (Approver)</div>
                <small class="text-muted">Saat ini: <b>{{ $approverRow?->user?->employee?->name ?: ($approverRow?->user?->name ?: 'Belum dipilih') }}</b></small>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
