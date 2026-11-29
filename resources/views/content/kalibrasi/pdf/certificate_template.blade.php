@php
    $isExternal = $kalibrasi->calibration_type === 'EKSTERNAL';
@endphp
<style>
    body {
        font-family: helvetica, sans-serif;
        font-size: 8.5pt;
        color: #1e293b;
        line-height: 1.35;
    }
    .header-table {
        width: 100%;
        border-bottom: 2px solid #0f172a;
        padding-bottom: 6px;
        margin-bottom: 10px;
    }
    .company-title {
        font-size: 13pt;
        font-weight: bold;
        color: #0f172a;
        letter-spacing: 0.4px;
    }
    .company-sub {
        font-size: 7.8pt;
        color: #64748b;
    }
    .cert-title {
        font-size: 12pt;
        font-weight: bold;
        color: #1e3a8a;
        text-align: center;
        margin-top: 4px;
        margin-bottom: 1px;
        letter-spacing: 0.8px;
    }
    .cert-subtitle {
        font-size: 8pt;
        font-style: italic;
        color: #475569;
        text-align: center;
        margin-bottom: 10px;
    }
    .cert-meta {
        width: 100%;
        margin-bottom: 10px;
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        padding: 5px 8px;
    }
    .section-title {
        font-size: 9pt;
        font-weight: bold;
        color: #1e40af;
        border-bottom: 1px solid #94a3b8;
        padding-bottom: 2px;
        margin-top: 8px;
        margin-bottom: 5px;
        text-transform: uppercase;
    }
    .data-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 6px;
    }
    .data-table td {
        padding: 3px 5px;
        vertical-align: top;
        font-size: 8.3pt;
    }
    .data-table .label {
        width: 33%;
        font-weight: bold;
        color: #334155;
    }
    .data-table .sep {
        width: 3%;
        text-align: center;
    }
    .data-table .val {
        width: 64%;
        color: #0f172a;
    }
    .conclusion-box {
        border: 1.5px solid #10b981;
        background-color: #ecfdf5;
        padding: 6px 10px;
        margin-top: 4px;
        margin-bottom: 8px;
        text-align: center;
    }
    .conclusion-fail {
        border-color: #ef4444;
        background-color: #fef2f2;
    }
    .conclusion-note {
        border-color: #f59e0b;
        background-color: #fffbeb;
    }
    .conclusion-text {
        font-size: 10.5pt;
        font-weight: bold;
    }
</style>

{{-- Header Instansi --}}
<table class="header-table">
    <tr>
        <td width="70%">
            <div class="company-title">PT. METALART ASTRA INDONESIA</div>
            <div class="company-sub">Quality Assurance &amp; Metrology Department | QMS Laboratory</div>
            <div class="company-sub">Kawasan Industri KIIC, Karawang Barat, Jawa Barat - Indonesia</div>
        </td>
        <td width="30%" align="right" style="vertical-align: middle;">
            <table style="border: 1px solid #0f172a; padding: 3px 6px; font-size: 7.3pt; text-align: left;">
                <tr><td><b>No. Dokumen</b></td><td>: {{ $isExternal ? 'FRM-QA-CAL-02' : 'FRM-QA-CAL-01' }}</td></tr>
                <tr><td><b>Revisi</b></td><td>: 03</td></tr>
                <tr><td><b>Halaman</b></td><td>: 1 dari Lampiran</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- Judul Sertifikat --}}
<div class="cert-title">{{ $isExternal ? 'LEMBAR VERIFIKASI KALIBRASI EKSTERNAL' : 'SERTIFIKAT KALIBRASI INTERNAL' }}</div>
<div class="cert-subtitle">{{ $isExternal ? '(EXTERNAL CALIBRATION VERIFICATION SHEET)' : '(INTERNAL CALIBRATION CERTIFICATE)' }}</div>

{{-- Metadata Sertifikat --}}
<table class="cert-meta">
    <tr>
        <td width="58%">
            <b>{{ $isExternal ? 'No. Sertifikat Vendor' : 'Nomor Sertifikat' }}:</b>
            <span style="font-family: courier, monospace; font-size: 9.5pt; color: #1e40af;"><b>{{ $kalibrasi->certificate_number }}</b></span>
        </td>
        <td width="42%" align="right">
            <b>Tanggal Terbit:</b> {{ $kalibrasi->created_at ? $kalibrasi->created_at->format('d/m/Y') : date('d/m/Y') }}
        </td>
    </tr>
</table>

{{-- Bagian 1: Identitas Alat Ukur --}}
<div class="section-title">1. IDENTITAS ALAT UKUR (INSTRUMENT IDENTIFICATION)</div>
<table class="data-table">
    <tr>
        <td class="label">Nama Alat Ukur</td>
        <td class="sep">:</td>
        <td class="val"><b>{{ $kalibrasi->alatUkur->name }}</b></td>
    </tr>
    <tr>
        <td class="label">No. Inventaris / Kode Aset</td>
        <td class="sep">:</td>
        <td class="val"><span style="font-family: courier, monospace;"><b>{{ $kalibrasi->alatUkur->asset_code }}</b></span> ({{ $kalibrasi->alatUkur->category_type }})</td>
    </tr>
    <tr>
        <td class="label">Merk / Tipe / Model</td>
        <td class="sep">:</td>
        <td class="val">{{ $kalibrasi->alatUkur->brand_model ?: '-' }}</td>
    </tr>
    <tr>
        <td class="label">Nomor Seri (Serial No.)</td>
        <td class="sep">:</td>
        <td class="val">{{ $kalibrasi->alatUkur->serial_number ?: '-' }}</td>
    </tr>
    <tr>
        <td class="label">Kapasitas / Rentang Ukur</td>
        <td class="sep">:</td>
        <td class="val">{{ $kalibrasi->alatUkur->standard_spec ?: '-' }}</td>
    </tr>
    <tr>
        <td class="label">Lokasi / Area Pengguna</td>
        <td class="sep">:</td>
        <td class="val">{{ $kalibrasi->alatUkur->location ?: 'QA' }}</td>
    </tr>
</table>

{{-- Bagian 2: Data Pelaksanaan Kalibrasi --}}
<div class="section-title">2. PELAKSANAAN KALIBRASI (CALIBRATION EXECUTION)</div>
<table class="data-table">
    <tr>
        <td class="label">Tanggal Pelaksanaan</td>
        <td class="sep">:</td>
        <td class="val"><b>{{ $kalibrasi->calibration_date->format('d F Y') }}</b></td>
    </tr>
    <tr>
        <td class="label">Tanggal Kalibrasi Ulang (Due)</td>
        <td class="sep">:</td>
        <td class="val"><b style="color: #1e40af;">{{ $kalibrasi->next_due_date->format('d F Y') }}</b> (Interval: {{ $kalibrasi->alatUkur?->interval_label ?: '1 Tahun (12 Bulan)' }})</td>
    </tr>
    @if($isExternal)
        <tr>
            <td class="label">Laboratorium / Vendor Kalibrasi</td>
            <td class="sep">:</td>
            <td class="val"><b>{{ $kalibrasi->vendor_name ?: ($kalibrasi->vendor?->name ?: '-') }}</b></td>
        </tr>
    @else
        <tr>
            <td class="label">Standar / Acuan Kalibrator</td>
            <td class="sep">:</td>
            <td class="val">{{ $kalibrasi->calibrator_used ?: ($kalibrasi->alatUkur->calibrator_ref ?: 'Caliper Checker / Ceramic Gauge Block') }}</td>
        </tr>
        <tr>
            <td class="label">Kondisi Lingkungan Lab</td>
            <td class="sep">:</td>
            <td class="val">Suhu: <b>{{ $kalibrasi->temperature ?: '20.0' }} &plusmn; 2 &deg;C</b> | Kelembaban: <b>{{ $kalibrasi->humidity ?: '55.0' }} &plusmn; 5 % RH</b></td>
        </tr>
    @endif
</table>

{{-- Bagian 3: Kesimpulan Hasil --}}
<div class="section-title">3. KESIMPULAN HASIL (CALIBRATION CONCLUSION)</div>
@php
    $concClass = '';
    $concColor = '#065f46';
    if ($kalibrasi->conclusion === 'FAIL') {
        $concClass = 'conclusion-fail';
        $concColor = '#991b1b';
    } elseif ($kalibrasi->conclusion === 'PASS_WITH_NOTE') {
        $concClass = 'conclusion-note';
        $concColor = '#92400e';
    }
@endphp
<div class="conclusion-box {{ $concClass }}">
    <span style="font-size: 7.8pt; color: #475569; display: block; margin-bottom: 1px;">STATUS HASIL KALIBRASI:</span>
    <span class="conclusion-text" style="color: {{ $concColor }};">
        {{ $kalibrasi->conclusion_badge['label'] }}
    </span>
</div>

{{-- Bagian 4 Header (3 kotak TTD + footer digambar presisi oleh TCPDF langsung di bawah judul ini) --}}
<div class="section-title">4. PENGESAHAN DOKUMEN &mdash; 3 TAHAP (AUTHORIZATION)</div>
