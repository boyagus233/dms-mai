{{-- Preview HTML lembar Surat Jalan — mengikuti "Template surat jalan rev" (P-S06-31/F1).
     Di layar ditampilkan 1 salinan; saat cetak (PDF) 1 kertas berisi 2 salinan identik. --}}
@php
  $company = config('surat_jalan.company');
  $kop = $company['kop_image'] ?? null;
  $minRows = 8;
  $slots = config('surat_jalan.slots');
  // Kotak digital sesuai template + step lama (mis. "Diterima") bila Surat Jalan lama masih memilikinya.
  $digitalSteps = $sj->printSteps();
  $boxCount = count($digitalSteps) + count(config('surat_jalan.manual_boxes', []));
@endphp
<style>
  .sj-sheet { background:#fff; color:#141414; border:2px solid #222; box-shadow:0 2px 10px rgba(0,0,0,.06); padding:18px 22px; font-family:"Times New Roman", Times, serif; position:relative; overflow:hidden; }
  .sj-sheet .sj-watermark { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; pointer-events:none; font-size:72px; font-weight:800; transform:rotate(-25deg); opacity:.07; letter-spacing:4px; white-space:nowrap; font-family:Helvetica, Arial, sans-serif; }
  .sj-kop { text-align:center; }
  .sj-kop img { max-width:min(100%, 620px); height:auto; }
  .sj-title { text-align:center; font-weight:700; font-size:16px; margin:10px 0 12px; }
  .sj-meta { display:grid; grid-template-columns:1fr 1fr; gap:4px 24px; font-size:13.5px; font-weight:700; }
  .sj-meta .r { display:flex; flex-direction:column; gap:3px; }
  .sj-meta .manual { display:inline-block; min-width:140px; border-bottom:1px dotted #555; }
  .sj-meta .muted { font-weight:400; color:#555; }
  .sj-table { width:100%; border-collapse:collapse; margin-top:14px; font-size:13.5px; }
  .sj-table th { border:1px solid #222; padding:3px 6px; font-weight:700; text-align:center; }
  .sj-table th:first-child { text-align:left; }
  .sj-table td { border:1px solid #222; padding:3px 6px; height:26px; vertical-align:middle; }
  .sj-date { text-align:right; font-size:12px; font-weight:700; margin-top:14px; }
  .sj-sign { display:grid; grid-template-columns:repeat(5, 1fr); margin-top:4px; margin-left:auto; width:min(100%, 82%); border:1px solid #222; }
  .sj-sign .slot { border-right:1px solid #222; display:flex; flex-direction:column; min-width:0; }
  .sj-sign .slot:last-child { border-right:0; }
  .sj-sign .slot .ttl { border-bottom:1px solid #222; text-align:center; font-weight:700; font-size:11.5px; padding:3px; }
  .sj-sign .slot .stamp { height:92px; display:flex; align-items:center; justify-content:center; padding:5px; border-bottom:1px solid #222; }
  .sj-sign .slot .stamp img { max-width:100%; max-height:100%; object-fit:contain; }
  .sj-sign .slot .stamp .qr { display:flex; align-items:center; gap:5px; }
  .sj-sign .slot .stamp .qr svg { width:68px; height:68px; }
  .sj-sign .slot .stamp .qr .txt { font-size:8.5px; color:#166534; font-weight:700; line-height:1.25; font-family:Helvetica, Arial, sans-serif; }
  .sj-sign .slot .stamp .wait { font-size:11px; font-style:italic; color:#999; text-align:center; }
  .sj-sign .slot .stamp .pending { color:#b45309; font-style:normal; font-weight:600; }
  .sj-sign .slot .stamp .rej { color:#dc2626; font-weight:800; font-size:14px; }
  .sj-sign .slot .stamp .manual { font-size:10.5px; color:#888; font-style:italic; text-align:center; }
  .sj-sign .slot .nm { text-align:center; font-weight:700; font-size:11px; padding:3px 4px; min-height:22px; overflow-wrap:anywhere; }
  .sj-sign .slot.is-signable { background:#f5f5ff; }
  .sj-sign-btn { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; width:100%; height:100%;
    border:2px dashed #696cff; border-radius:6px; background:#fff; color:#696cff; font-weight:600; font-size:11.5px; cursor:pointer;
    font-family:Helvetica, Arial, sans-serif; transition:background .15s, color .15s; animation:sj-pulse 1.8s ease-in-out infinite; }
  .sj-sign-btn i { font-size:22px; line-height:1; }
  .sj-sign-btn:hover, .sj-sign-btn:focus-visible { background:#696cff; color:#fff; outline:none; animation:none; }
  @keyframes sj-pulse { 0%,100% { box-shadow:0 0 0 0 rgba(105,108,255,.35); } 50% { box-shadow:0 0 0 5px rgba(105,108,255,0); } }
  @media (prefers-reduced-motion: reduce) { .sj-sign-btn { animation:none; } }
  .sj-foot { font-size:10px; color:#777; margin-top:8px; font-family:Helvetica, Arial, sans-serif; }
  @media (max-width: 767.98px) {
    .sj-sheet { padding:12px; }
    .sj-meta { grid-template-columns:1fr; }
    .sj-sign { width:100%; grid-template-columns:repeat(3, 1fr); }
    .sj-sign .slot:nth-child(3) { border-right:0; }
    .sj-sign .slot:nth-child(-n+3) { border-bottom:1px solid #222; }
  }
</style>

<div class="sj-sheet">
  @if ($sj->status !== \App\Models\SuratJalan::STATUS_COMPLETED)
    <div class="sj-watermark" style="color: {{ $sj->status === 'REJECTED' ? '#dc2626' : '#555' }}">
      {{ $sj->status === 'IN_PROGRESS' ? 'IN PROGRESS' : $sj->status }}
    </div>
  @endif

  <div class="sj-kop">
    @if ($kop && is_file(public_path($kop)))
      <img src="{{ asset($kop) }}" alt="Kop {{ $company['name'] }}">
    @else
      <strong>{{ $company['name'] }}</strong>
    @endif
  </div>

  <div class="sj-title">{{ config('surat_jalan.title') }} ({{ config('surat_jalan.form_code') }})</div>

  <div class="sj-meta">
    <div>Att. : {{ $sj->kepada }}</div>
    <div class="r">
      <div>Nomor surat jalan : {{ $sj->sj_no ?? '( terbit saat submit )' }}</div>
      <div>Nomor Polis Kendaraan : <span class="manual">&nbsp;</span> <span class="muted">(ditulis manual)</span></div>
      <div>Status Barang : {{ $sj->statusBarangLabel() }}</div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="sj-table">
      <thead>
        <tr><th style="width:6%">No</th><th style="width:52%">Jenis Barang</th><th style="width:16%">Jumlah</th><th>Keterangan</th></tr>
      </thead>
      <tbody>
        @foreach ($sj->items as $item)
          <tr>
            <td class="text-center">{{ $item->line_no }}</td>
            <td>{{ $item->jenis_barang }}</td>
            <td class="text-center">{{ $item->qtyFormatted() }}</td>
            <td>{{ $item->keterangan }}</td>
          </tr>
        @endforeach
        @for ($i = $sj->items->count(); $i < $minRows; $i++)
          <tr><td></td><td></td><td></td><td></td></tr>
        @endfor
      </tbody>
    </table>
  </div>

  <div class="sj-date">{{ $sj->location }}, {{ ($sj->sj_date ?? now())->format('d-m-Y') }}</div>

  <div class="sj-sign" style="grid-template-columns:repeat({{ $boxCount }}, 1fr)">
    {{-- Kotak digital: User, Atasan User, HR GA --}}
    @foreach ($digitalSteps as $step)
      @php $slot = $slots[$step]; $signer = $sj->signerForStep($step); @endphp
      <div class="slot {{ ($signableStep ?? null) === $step ? 'is-signable' : '' }}" id="slot-{{ $step }}">
        <div class="ttl">{{ $slot['label'] }}</div>
        <div class="stamp">
          @if ($signer && $signer->isSigned())
            @if ($signer->stamp_path)
              <img src="{{ route('surat-jalan.stamp', [$sj->uuid, $step]) }}" alt="Tanda tangan {{ $slot['label'] }}">
            @elseif (isset($qrSvgs[$step]))
              <div class="qr">{!! $qrSvgs[$step] !!}<div class="txt">DIGITALLY<br>SIGNED<br><span style="color:#555;font-weight:400">{{ $signer->signed_at->format('d-m-Y') }}<br>{{ $signer->signed_at->format('H:i:s') }}</span></div></div>
            @endif
          @elseif ($signer && $signer->status === 'REJECTED')
            <span class="rej">REJECTED</span>
          @elseif (($signableStep ?? null) === $step)
            {{-- Giliran user yang login: tombol membuka pop-up tanda tangan --}}
            <button type="button" class="sj-sign-btn" data-bs-toggle="modal" data-bs-target="#signModal">
              <i class="ri-quill-pen-line"></i>
              <span>Tanda tangan di sini</span>
            </button>
          @elseif ($signer && $signer->status === 'PENDING')
            <span class="wait pending">Menunggu tanda tangan</span>
          @else
            <span class="wait">&nbsp;</span>
          @endif
        </div>
        <div class="nm">{{ $signer ? $signer->signer_name : '' }}</div>
      </div>
    @endforeach

    {{-- 2 kotak manual: Vendor & Security (tanda tangan basah di kertas) --}}
    @foreach (config('surat_jalan.manual_boxes', []) as $label)
      <div class="slot">
        <div class="ttl">{{ $label }}</div>
        <div class="stamp"><span class="manual">tanda tangan<br>di kertas</span></div>
        <div class="nm"></div>
      </div>
    @endforeach
  </div>

  <div class="sj-foot">Dicetak 1 kertas berisi 2 salinan identik: 1 untuk vendor, 1 disimpan security. Doc ID: {{ $sj->uuid }}</div>
</div>
