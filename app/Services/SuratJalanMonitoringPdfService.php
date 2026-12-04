<?php

namespace App\Services;

use TCPDF;

/**
 * Generator Laporan PDF Monitoring Surat Jalan (A4 Landscape).
 */
class SuratJalanMonitoringPdfService
{
    public function render(array $payload): string
    {
        $f = $payload['filter'] ?? [];
        $k = $payload['kpis'] ?? [];
        $cats = $payload['categories']['items'] ?? [];
        $depts = $payload['departments'] ?? ['labels' => [], 'values' => []];
        $docs = $payload['documents'] ?? [];

        $e = static fn (mixed $v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

        $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('SYS-DOCS');
        $pdf->SetAuthor($f['exported_by'] ?? 'SYS-DOCS');
        $pdf->SetTitle('Laporan Monitoring Surat Jalan - ' . ($f['period_label'] ?? 'Semua Periode'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->setFooterFont(['helvetica', '', 8]);
        $pdf->SetFooterMargin(8);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->SetFont('helvetica', '', 8.5);
        $pdf->AddPage();

        $companyName = config('surat_jalan.company.name', 'PT. METALART ASTRA INDONESIA');
        $logoRel = (string) config('surat_jalan.company.logo', '');
        $logoPath = $logoRel !== '' ? public_path($logoRel) : '';
        $logoTag = ($logoPath !== '' && is_file($logoPath))
            ? '<img src="' . $e($logoPath) . '" height="26" />'
            : '';

        $rangeText = $f['period_label'] ?? 'Semua Periode';
        if (!empty($f['date_from']) || !empty($f['date_to'])) {
            $rangeText .= ' (' . ($f['date_from'] ?: '...') . ' s/d ' . ($f['date_to'] ?: '...') . ')';
        }

        // Category rows HTML
        $catRowsHtml = '';
        if (empty($cats)) {
            $catRowsHtml = '<tr><td colspan="3" align="center" style="color:#6b7280;">Tidak ada data</td></tr>';
        } else {
            foreach ($cats as $c) {
                $catRowsHtml .= '<tr>'
                    . '<td>' . $e($c['label']) . '</td>'
                    . '<td align="right"><b>' . (int) $c['count'] . '</b></td>'
                    . '<td align="right">' . (int) $c['percent'] . '%</td>'
                    . '</tr>';
            }
        }

        // Department rows HTML
        $deptRowsHtml = '';
        $deptLabels = $depts['labels'] ?? [];
        $deptValues = $depts['values'] ?? [];
        if (empty($deptLabels)) {
            $deptRowsHtml = '<tr><td colspan="2" align="center" style="color:#6b7280;">Tidak ada data</td></tr>';
        } else {
            foreach ($deptLabels as $i => $lbl) {
                $deptRowsHtml .= '<tr>'
                    . '<td>' . $e($lbl) . '</td>'
                    . '<td align="right"><b>' . (int) ($deptValues[$i] ?? 0) . '</b></td>'
                    . '</tr>';
            }
        }

        // Main detail rows HTML
        $docRowsHtml = '';
        if (empty($docs)) {
            $docRowsHtml = '<tr><td colspan="9" align="center" cellpadding="8" style="color:#6b7280;">'
                . 'Tidak ada transaksi Surat Jalan yang dapat diakses pada filter/rentang tanggal ini.'
                . '</td></tr>';
        } else {
            foreach ($docs as $i => $d) {
                $bg = ($i % 2 === 1) ? ' style="background-color:#f8fafc;"' : '';
                $statusColor = match ($d['status'] ?? '') {
                    'COMPLETED'   => '#059669',
                    'IN_PROGRESS' => '#d97706',
                    'REJECTED'    => '#dc2626',
                    default       => '#4b5563',
                };
                $docRowsHtml .= '<tr nobr="true"' . $bg . '>'
                    . '<td align="center" width="4%">' . (int) $d['no'] . '</td>'
                    . '<td width="8%">' . $e($d['date']) . '</td>'
                    . '<td width="14%"><b>' . $e($d['sj_no']) . '</b></td>'
                    . '<td align="center" width="7%">' . $e($d['departement']) . '</td>'
                    . '<td width="12%">' . $e($d['pemohon']) . '</td>'
                    . '<td width="14%">' . $e($d['kepada']) . '</td>'
                    . '<td width="13%">' . $e($d['kategori']) . '</td>'
                    . '<td width="17%">' . $e($d['items_summary']) . '</td>'
                    . '<td width="11%" align="center" style="color:' . $statusColor . ';"><b>'
                    . $e($d['status_label']) . '</b><br/><span style="font-size:7pt;color:#6b7280;">'
                    . $e($d['lead_time_label'] !== '-' ? 'LT: ' . $d['lead_time_label'] : '')
                    . '</span></td>'
                    . '</tr>';
            }
        }

        $restrictNotice = '';
        if (($f['restricted_count'] ?? 0) > 0) {
            $restrictNotice = '<div style="margin-top:4px;font-size:7.5pt;color:#92400e;">'
                . 'Catatan Akses: ' . (int) $f['restricted_count'] . ' dokumen departemen lain tidak ditampilkan di rincian tabel sesuai kebijakan hak akses.'
                . '</div>';
        }

        $html = <<<HTML
<table width="100%" cellpadding="4" cellspacing="0" border="0" style="border-bottom: 1.5px solid #1d4ed8;">
  <tr>
    <td width="10%" valign="middle">{$logoTag}</td>
    <td width="62%" valign="middle">
      <div style="font-size:12pt;font-weight:bold;color:#1e293b;">LAPORAN MONITORING SURAT JALAN (BARANG KELUAR NON-PRODUCT)</div>
      <div style="font-size:8.5pt;color:#475569;">{$e($companyName)} &bull; SYS-DOCS</div>
    </td>
    <td width="28%" align="right" valign="middle" style="font-size:8pt;color:#475569;">
      Dicetak: <b>{$e($f['exported_at'] ?? '-')}</b><br/>
      Oleh: <b>{$e($f['exported_by'] ?? '-')}</b>
    </td>
  </tr>
</table>

<table width="100%" cellpadding="4" cellspacing="0" border="0" style="margin-top:6px;background-color:#f1f5f9;font-size:8pt;">
  <tr>
    <td width="38%"><b>Periode / Tanggal:</b> {$e($rangeText)}</td>
    <td width="24%"><b>Status:</b> {$e($f['status_label'] ?? 'Semua Status')}</td>
    <td width="24%"><b>Departemen:</b> {$e($f['departement_label'] ?? 'Semua Departemen')}</td>
    <td width="14%" align="right"><b>Detail:</b> {$e(($f['accessible_count'] ?? 0) . '/' . ($f['total_matched'] ?? 0))} dok</td>
  </tr>
</table>

<table width="100%" cellpadding="6" cellspacing="4" border="0" style="margin-top:6px;">
  <tr>
    <td width="25%" style="background-color:#2563eb;color:#ffffff;">
      <div style="font-size:14pt;font-weight:bold;">{$e($k['total_requests']['value'] ?? 0)}</div>
      <div style="font-size:8.5pt;font-weight:bold;">Total Permintaan</div>
      <div style="font-size:7.5pt;">{$e($k['total_requests']['delta_text'] ?? '-')}</div>
    </td>
    <td width="25%" style="background-color:#7c3aed;color:#ffffff;">
      <div style="font-size:14pt;font-weight:bold;">{$e($k['goods_out']['value'] ?? 0)}</div>
      <div style="font-size:8.5pt;font-weight:bold;">Barang Keluar (Selesai)</div>
      <div style="font-size:7.5pt;">{$e($k['goods_out']['delta_text'] ?? '-')}</div>
    </td>
    <td width="25%" style="background-color:#059669;color:#ffffff;">
      <div style="font-size:14pt;font-weight:bold;">{$e($k['fulfillment_rate']['formatted'] ?? '0,0%')}</div>
      <div style="font-size:8.5pt;font-weight:bold;">Tingkat Pemenuhan</div>
      <div style="font-size:7.5pt;">{$e($k['fulfillment_rate']['delta_text'] ?? '-')}</div>
    </td>
    <td width="25%" style="background-color:#d97706;color:#ffffff;">
      <div style="font-size:14pt;font-weight:bold;">{$e($k['lead_time']['formatted'] ?? '-')}</div>
      <div style="font-size:8.5pt;font-weight:bold;">Rata-rata Lead Time</div>
      <div style="font-size:7.5pt;">{$e($k['lead_time']['delta_text'] ?? '-')}</div>
    </td>
  </tr>
</table>

<table width="100%" cellpadding="0" cellspacing="4" border="0" style="margin-top:6px;">
  <tr>
    <td width="55%" valign="top">
      <table width="100%" cellpadding="3" cellspacing="0" border="1" bordercolor="#cbd5e1" style="font-size:8pt;">
        <thead>
          <tr style="background-color:#1e293b;color:#ffffff;font-weight:bold;">
            <th width="60%">Kategori Barang Keluar</th>
            <th width="20%" align="right">Jumlah</th>
            <th width="20%" align="right">Porsi</th>
          </tr>
        </thead>
        <tbody>{$catRowsHtml}</tbody>
      </table>
    </td>
    <td width="45%" valign="top">
      <table width="100%" cellpadding="3" cellspacing="0" border="1" bordercolor="#cbd5e1" style="font-size:8pt;">
        <thead>
          <tr style="background-color:#1e293b;color:#ffffff;font-weight:bold;">
            <th width="70%">Rekap per Departemen</th>
            <th width="30%" align="right">Jumlah SJ</th>
          </tr>
        </thead>
        <tbody>{$deptRowsHtml}</tbody>
      </table>
    </td>
  </tr>
</table>

<div style="margin-top:8px;margin-bottom:3px;font-size:9.5pt;font-weight:bold;color:#1e293b;">
  Daftar Transaksi Surat Jalan
</div>
<table width="100%" cellpadding="3.5" cellspacing="0" border="1" bordercolor="#cbd5e1" style="font-size:7.8pt;">
  <thead>
    <tr style="background-color:#2563eb;color:#ffffff;font-weight:bold;">
      <th width="4%" align="center">No</th>
      <th width="8%">Tanggal</th>
      <th width="14%">No. Surat Jalan</th>
      <th width="7%" align="center">Dept</th>
      <th width="12%">Pemohon</th>
      <th width="14%">Kepada</th>
      <th width="13%">Kategori</th>
      <th width="17%">Barang Keluar</th>
      <th width="11%" align="center">Status / LT</th>
    </tr>
  </thead>
  <tbody>{$docRowsHtml}</tbody>
</table>
{$restrictNotice}
HTML;

        $pdf->writeHTML($html, true, false, true, false, '');

        return $pdf->Output('', 'S');
    }
}
