@component('mail::message')
@if(!empty($testMode))
*Mode Testing Aktif: Email ini seharusnya ditujukan ke **{{ $recipientName }}** dan dialihkan otomatis ke alamat testing.*

@endif
Halo **{{ $recipientName }}**,

@if ($type === \App\Mail\KalibrasiNotification::TYPE_SIGN_REQUEST)
Anda diminta untuk membubuhkan tanda tangan pada **Tahap {{ $step }}/3 ({{ $slotLabel }})** dokumen kalibrasi alat ukur berikut:
@elseif ($type === \App\Mail\KalibrasiNotification::TYPE_COMPLETED)
Seluruh proses tanda tangan kalibrasi (3/3) telah **selesai dan sah (COMPLETED)**. Alat ukur kembali aktif dan sertifikat final siap diunduh.
@elseif ($type === \App\Mail\KalibrasiNotification::TYPE_REJECTED)
Pengajuan kalibrasi berikut **DITOLAK** oleh **{{ $actorName }}**.
@endif

@component('mail::table')
| | |
|:--|:--|
| No. Sertifikat | {{ $kalibrasi->certificate_number }} |
| Jenis Kalibrasi | {{ $kalibrasi->calibration_type === 'EKSTERNAL' ? 'Eksternal (KE)' : 'Internal (KI)' }} |
| No. Alat Ukur | {{ $kalibrasi->alatUkur?->asset_code ?? '-' }} |
| Nama Alat Ukur | {{ $kalibrasi->alatUkur?->name ?? '-' }} |
@if($kalibrasi->calibration_type === 'EKSTERNAL' && $kalibrasi->vendor_name)
| Vendor | {{ $kalibrasi->vendor_name }} |
@endif
| Tanggal Kalibrasi | {{ $kalibrasi->calibration_date?->format('d/m/Y') ?? '-' }} |
| Kalibrasi Ulang (Due) | {{ $kalibrasi->next_due_date?->format('d/m/Y') ?? '-' }} ({{ $kalibrasi->alatUkur?->interval_label ?: '1 Tahun (12 Bulan)' }}) |
@endcomponent

@if ($type === \App\Mail\KalibrasiNotification::TYPE_REJECTED && $reason)
**Alasan Penolakan:** {{ $reason }}
@endif

@component('mail::button', ['url' => $documentLink])
{{ $type === \App\Mail\KalibrasiNotification::TYPE_SIGN_REQUEST ? 'Buka & Tanda Tangan Sekarang' : 'Lihat Dokumen Kalibrasi' }}
@endcomponent

Tautan di atas akan membuka pratinjau dokumen kalibrasi (login terlebih dahulu bila sesi belum aktif).

Terima kasih,<br>
{{ config('app.name') }}
@endcomponent
