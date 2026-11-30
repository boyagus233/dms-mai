<?php

namespace App\Services;

use App\Models\SuratJalan;
use App\Models\SuratJalanSigner;
use TCPDF;

/**
 * Generator PDF:
 *  1. Surat Jalan resmi sesuai "Template surat jalan rev" (P-S06-31/F1): 1 kertas A4 berisi
 *     2 salinan identik (1 untuk vendor, 1 disimpan security). Kotak User / Atasan User / HR GA
 *     berisi tanda tangan digital; Vendor & Security ditandatangani manual di kertas.
 *  2. Audit History (on-demand, dari tabel document_audit_logs)
 */
class SuratJalanPdfService
{
    // Geometri A4 (mm)
    private const PAGE_W = 210;
    private const PAGE_H = 297;
    private const M_LEFT = 12;
    private const M_RIGHT = 12;
    private const CONTENT_W = 186;           // 210 - 12 - 12
    private const FOOTER_H = 14;             // area footer (catatan + nomor halaman)

    // --- Surat Jalan: template "Template surat jalan rev" (P-S06-31/F1) ---
    // 1 kertas A4 berisi 2 salinan identik (atas & bawah) dipisah garis "Potong disini":
    // 1 salinan untuk vendor, 1 disimpan security. Ukuran diturunkan dari lebar kolom Excel template.
    private const HALF_H = 148.5;            // setengah A4 = posisi garis potong
    private const FRAME_X = 10;              // bingkai kolom A..I
    private const FRAME_W = 190;
    private const FRAME_TOP = 4;             // jarak bingkai dari batas atas setengah halaman
    private const FRAME_H = 140.5;
    private const TABLE_X = 16.74;           // tabel mulai kolom B
    private const COLS = [8.78, 85.61, 29.63, 59.24];   // No | Jenis Barang (C..F) | Jumlah (G) | Keterangan (H..I)
    private const SIGN_X = 50.86;            // kotak tanda tangan mulai kolom D
    private const TABLE_HEAD_H = 5.5;
    private const ROW_MIN_H = 5.3;
    private const ROWS_AREA_H = 8 * 5.3;     // 8 baris barang seperti template

    public function __construct(private SuratJalanService $service)
    {
    }

    /* =====================================================================
     |  1. PDF SURAT JALAN — 1 kertas, 2 salinan identik (vendor & security)
     * =================================================================== */

    public function suratJalan(SuratJalan $sj): string
    {
        $sj->loadMissing(['items', 'signers', 'departement', 'creator']);

        $pdf = $this->newPdf(config('surat_jalan.title') . ' ' . ($sj->sj_no ?? 'DRAFT'), '');
        $pdf->setPrintFooter(false);          // template tidak memiliki footer
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();

        $chunks = $this->chunkItems($pdf, $sj);
        foreach ($chunks as $i => $items) {
            if ($i > 0) {
                $pdf->AddPage();
            }
            $page = [$i + 1, count($chunks)];
            $this->drawCopy($pdf, $sj, $items, 0, $page);              // salinan atas
            $this->drawCutLine($pdf, self::HALF_H);                    // garis potong
            $this->drawCopy($pdf, $sj, $items, self::HALF_H, $page);   // salinan bawah (identik)
        }

        if ($sj->status !== SuratJalan::STATUS_COMPLETED) {
            $this->watermark($pdf, $sj->status === SuratJalan::STATUS_IN_PROGRESS ? 'IN PROGRESS' : $sj->status,
                $sj->status === SuratJalan::STATUS_REJECTED ? [220, 38, 38] : [120, 120, 120]);
        }

        return $pdf->Output('', 'S');
    }

    /**
     * Satu salinan Surat Jalan di setengah halaman mulai $y0.
     *
     * @param array{0:int,1:int} $page [halaman ke, total halaman]
     */
    private function drawCopy(TCPDF $pdf, SuratJalan $sj, array $items, float $y0, array $page): void
    {
        $fy = $y0 + self::FRAME_TOP;
        $frameBottom = $fy + self::FRAME_H;
        $right = self::FRAME_X + self::FRAME_W;
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetDrawColor(0, 0, 0);

        // Bingkai
        $pdf->SetLineWidth(0.5);
        $pdf->Rect(self::FRAME_X, $fy, self::FRAME_W, self::FRAME_H);
        $pdf->SetLineWidth(0.2);

        // Kop (gambar utuh dari template)
        $kop = public_path(config('surat_jalan.company.kop_image', ''));
        if (is_file($kop)) {
            $pdf->Image($kop, 29, $fy + 3, 130, 0, '', '', '', true, 300);
        } else {
            $pdf->SetFont('times', 'B', 14);
            $pdf->SetXY(self::FRAME_X, $fy + 10);
            $pdf->Cell(self::FRAME_W, 8, config('surat_jalan.company.name'), 0, 0, 'C');
        }

        // Judul: Surat Jalan Keluar (P-S06-31/F1)
        $pdf->SetFont('times', 'B', 11);
        $pdf->SetXY(self::TABLE_X, $fy + 34);
        $pdf->Cell($right - self::TABLE_X, 6, config('surat_jalan.title') . ' (' . config('surat_jalan.form_code') . ')', 0, 0, 'C');

        // Kiri: Att. (nama vendor dari sistem)
        $pdf->SetFont('times', 'B', 9.5);
        $pdf->MultiCell(self::SIGN_X + 15.3 - self::TABLE_X, 4.3, 'Att. : ' . $sj->kepada, 0, 'L', false, 1, self::TABLE_X, $fy + 43);

        // Kanan (kolom G..I): Nomor, No. Polisi (manual), Status Barang (otomatis)
        $rx = 111.14;
        $rw = $right - $rx - 1;
        $no = $sj->sj_no ?? '( DRAFT )';
        if ($page[1] > 1) {
            $no .= "  (Hal. {$page[0]}/{$page[1]})";
        }
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetXY($rx, $fy + 42.5);
        $pdf->Cell($rw, 4.3, 'Nomor surat jalan : ' . $no, 0, 0, 'L');

        $pdf->SetFont('times', 'B', 9);
        $pdf->SetXY($rx, $fy + 47);
        $label = 'Nomor Polis Kendaraan : ';
        $pdf->Cell($pdf->GetStringWidth($label) + 0.5, 4.3, $label, 0, 0, 'L');
        $lineX = $pdf->GetX();
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => '0.6,0.8', 'color' => [0, 0, 0]]);
        $pdf->Line($lineX, $fy + 50.6, $right - 4, $fy + 50.6);      // diisi tangan
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);

        $pdf->SetXY($rx, $fy + 51.5);
        $pdf->Cell($rw, 4.3, 'Status Barang : ' . $sj->statusBarangLabel(), 0, 0, 'L');

        // Tabel barang
        $ty = $fy + 58;
        $this->drawItemsTable($pdf, $items, $ty, $ty + self::TABLE_HEAD_H + self::ROWS_AREA_H);

        // Tanggal & kotak tanda tangan (rapat ke bawah bingkai seperti template)
        $nameH = 4.5;
        $headH = 4.5;
        $stampH = 17;
        $by = $frameBottom - ($headH + $stampH + $nameH);

        $pdf->SetFont('times', 'B', 7.5);
        $pdf->SetXY(self::SIGN_X, $by - 4.2);
        $pdf->Cell($right - self::SIGN_X - 0.5, 3.6, $sj->location . ', ' . ($sj->sj_date ?? now())->format('d-m-Y'), 0, 0, 'R');

        $this->drawSignBoxes($pdf, $sj, $by, $headH, $stampH, $nameH);
    }

    /** Tabel No | Jenis Barang | Jumlah | Keterangan + baris kosong sampai $bottom. */
    private function drawItemsTable(TCPDF $pdf, array $items, float $y, float $bottom): void
    {
        $pdf->SetFont('times', 'B', 10);
        $x = self::TABLE_X;
        foreach (['No', 'Jenis Barang', 'Jumlah', 'Keterangan'] as $i => $label) {
            $pdf->MultiCell(self::COLS[$i], self::TABLE_HEAD_H, $label, 1, $i === 0 ? 'L' : 'C', false, 0, $x, $y, true, 0, false, true, self::TABLE_HEAD_H, 'M');
            $x += self::COLS[$i];
        }
        $y += self::TABLE_HEAD_H;

        $pdf->SetFont('times', '', 9);
        foreach ($items as $item) {
            $h = $this->rowHeight($pdf, $item);
            $x = self::TABLE_X;
            foreach ($this->rowCells($item) as $i => $text) {
                $align = $i === 0 || $i === 2 ? 'C' : 'L';
                $pdf->MultiCell(self::COLS[$i], $h, $text, 1, $align, false, 0, $x, $y, true, 0, false, true, $h, 'M');
                $x += self::COLS[$i];
            }
            $y += $h;
        }

        while ($y + self::ROW_MIN_H <= $bottom + 0.01) {
            $x = self::TABLE_X;
            foreach (self::COLS as $w) {
                $pdf->Rect($x, $y, $w, self::ROW_MIN_H);
                $x += $w;
            }
            $y += self::ROW_MIN_H;
        }
    }

    /** Kotak tanda tangan: digital (User, Atasan User, HR GA [+ step lama]) lalu manual (Vendor, Security). */
    private function drawSignBoxes(TCPDF $pdf, SuratJalan $sj, float $y, float $headH, float $stampH, float $nameH): void
    {
        $slots = config('surat_jalan.slots');
        $boxes = [];
        foreach ($sj->printSteps() as $step) {
            $boxes[] = ['label' => $slots[$step]['label'] ?? (string) $step, 'signer' => $sj->signerForStep($step)];
        }
        foreach (config('surat_jalan.manual_boxes', []) as $label) {
            $boxes[] = ['label' => $label, 'signer' => null];
        }

        $w = (self::FRAME_X + self::FRAME_W - self::SIGN_X) / count($boxes);
        foreach ($boxes as $i => $box) {
            $x = self::SIGN_X + $i * $w;
            $pdf->SetFont('times', 'B', 7.5);
            $pdf->MultiCell($w, $headH, $box['label'], 1, 'C', false, 0, $x, $y, true, 0, false, true, $headH, 'M', true);

            $pdf->Rect($x, $y + $headH, $w, $stampH);
            if ($box['signer']) {
                $this->drawStamp($pdf, $sj, $box['signer'], $x, $y + $headH, $w, $stampH);
            }

            $pdf->SetFont('times', 'B', 7);
            $name = $box['signer'] ? $box['signer']->signer_name : '';
            $pdf->MultiCell($w, $nameH, $name, 1, 'C', false, 0, $x, $y + $headH + $stampH, true, 0, false, true, $nameH, 'M', true);
        }
        $pdf->SetTextColor(0, 0, 0);
    }

    /** Bagi item ke beberapa kertas sesuai area 8 baris per salinan. */
    private function chunkItems(TCPDF $pdf, SuratJalan $sj): array
    {
        $pdf->SetFont('times', '', 9);
        $chunks = [[]];
        $used = 0;
        foreach ($sj->items as $item) {
            $h = $this->rowHeight($pdf, $item);
            if ($used + $h > self::ROWS_AREA_H + 0.01 && !empty($chunks[count($chunks) - 1])) {
                $chunks[] = [];
                $used = 0;
            }
            $chunks[count($chunks) - 1][] = $item;
            $used += $h;
        }
        return $chunks;
    }

    private function rowCells($item): array
    {
        return [(string) $item->line_no, $item->jenis_barang, $item->qtyFormatted(), (string) $item->keterangan];
    }

    private function rowHeight(TCPDF $pdf, $item): float
    {
        $lines = 1;
        foreach ($this->rowCells($item) as $i => $text) {
            $lines = max($lines, $pdf->getNumLines($text, self::COLS[$i] - 2));
        }
        return max(self::ROW_MIN_H, $lines * 3.6 + 1.7);
    }

    /** Garis potong putus-putus + gunting + "Potong disini" di antara 2 salinan. */
    private function drawCutLine(TCPDF $pdf, float $y): void
    {
        $pdf->SetFont('times', 'I', 7);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY(self::FRAME_X, $y - 1.8);
        $pdf->Cell(15, 3.6, 'Potong disini', 0, 0, 'L');
        $pdf->SetFont('zapfdingbats', '', 8);
        $pdf->Cell(4, 3.6, '"', 0, 0, 'C');   // ✂ (ZapfDingbats)

        $pdf->SetLineStyle(['width' => 0.45, 'dash' => '3,1,1,1', 'color' => [0, 0, 0]]);
        $pdf->Line(self::FRAME_X + 19.5, $y, self::FRAME_X + self::FRAME_W, $y);
        $pdf->SetLineStyle(['width' => 0.2, 'dash' => 0, 'color' => [0, 0, 0]]);
    }

    /** Kop surat ukuran penuh (dipakai PDF Audit History). */
    private function drawLetterhead(TCPDF $pdf): float
    {
        $company = config('surat_jalan.company');
        $logo = public_path($company['logo']);
        $textX = self::M_LEFT;
        $top = 8;

        $pdf->SetTextColor(20, 20, 20);
        if (!empty($company['tagline'])) {
            $pdf->SetFont('helvetica', 'I', 7);
            $pdf->SetXY(self::M_LEFT, $top);
            $pdf->Cell(self::CONTENT_W, 3.5, $company['tagline'], 0, 1, 'C');
            $top += 4;
        }

        if (is_file($logo)) {
            $pdf->Image($logo, self::M_LEFT, $top + 1, 30, 15, '', '', '', true, 300, '', false, false, 0, 'LM');
            $textX = self::M_LEFT + 33;
        }

        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->SetXY($textX, $top);
        $pdf->Cell(0, 6, $company['name'], 0, 1);
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->SetX($textX);
        $pdf->MultiCell(self::CONTENT_W - ($textX - self::M_LEFT), 3.5, trim($company['address'] . ($company['phone'] ? "\nTelp : " . $company['phone'] : '')), 0, 'L');

        $lineY = max($top + 17, $pdf->GetY() + 1.5);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(self::M_LEFT, $lineY, self::PAGE_W - self::M_RIGHT, $lineY);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(self::M_LEFT, $lineY + 0.9, self::PAGE_W - self::M_RIGHT, $lineY + 0.9);

        return $lineY + 1;
    }

    private function drawStamp(TCPDF $pdf, SuratJalan $sj, ?SuratJalanSigner $signer, float $x, float $y, float $w, float $h): void
    {
        $pad = 2;
        if (!$signer || !$signer->isSigned()) {
            $pdf->SetFont('helvetica', 'I', 7.5);
            if ($signer && $signer->status === SuratJalanSigner::STATUS_REJECTED) {
                $pdf->SetTextColor(220, 38, 38);
                $pdf->SetFont('helvetica', 'B', 11);
                $pdf->MultiCell($w, $h, 'REJECTED', 0, 'C', false, 0, $x, $y, true, 0, false, true, $h, 'M');
            } elseif ($signer && $signer->status === SuratJalanSigner::STATUS_PENDING) {
                $pdf->SetTextColor(150, 150, 150);
                $pdf->MultiCell($w, $h, 'Menunggu tanda tangan', 0, 'C', false, 0, $x, $y, true, 0, false, true, $h, 'M');
            }
            $pdf->SetTextColor(20, 20, 20);
            return;
        }

        $file = $this->service->stampAbsolutePath($signer);
        if ($file) {
            // fitbox 'CM' = proporsional, center-middle, tidak keluar dari kotak
            $pdf->Image($file, $x + $pad, $y + $pad, $w - 2 * $pad, $h - 2 * $pad, '', '', '', true, 300, '', false, false, 0, 'CM');
            return;
        }

        // QR stamp: QR di kiri + ringkasan teks di kanan. Ukuran QR & huruf menyesuaikan lebar kotak
        // agar teks tidak terpotong pada kotak sempit (template rev: 5 kotak berjajar).
        $qr = min($h - 2 * $pad, $w * 0.45);
        $pdf->write2DBarcode($signer->qrPayload($sj), 'QRCODE,M', $x + $pad, $y + ($h - $qr) / 2, $qr, $qr,
            ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false], 'N');
        $tx = $x + $pad + $qr + 1;
        $tw = $x + $w - $tx - 0.8;
        $date = $signer->signed_at->format('d-m-Y');
        $time = $signer->signed_at->format('H:i:s');

        $bold = 6;
        $pdf->SetFont('helvetica', 'B', $bold);
        while ($bold > 3.5 && $pdf->GetStringWidth('DIGITALLY') > $tw) {
            $pdf->SetFont('helvetica', 'B', $bold -= 0.25);
        }
        $small = min(5.5, $bold);
        $pdf->SetFont('helvetica', '', $small);
        while ($small > 3.5 && $pdf->GetStringWidth($date) > $tw) {
            $pdf->SetFont('helvetica', '', $small -= 0.25);
        }

        $lineB = $bold * 0.45;
        $lineS = $small * 0.45;
        $ty = $y + ($h - (2 * $lineB + 2 * $lineS + 0.5)) / 2;
        $pdf->SetFont('helvetica', 'B', $bold);
        $pdf->SetTextColor(22, 101, 52);
        $pdf->MultiCell($tw, $lineB, "DIGITALLY\nSIGNED", 0, 'L', false, 1, $tx, $ty, true, 0, false, true, 2 * $lineB, 'T', true);
        $pdf->SetFont('helvetica', '', $small);
        $pdf->SetTextColor(60, 60, 60);
        $pdf->MultiCell($tw, $lineS, $date . "\n" . $time, 0, 'L', false, 1, $tx, $ty + 2 * $lineB + 0.5, true, 0, false, true, 2 * $lineS, 'T', true);
        $pdf->SetTextColor(20, 20, 20);
    }

    /* =====================================================================
     |  2. PDF AUDIT HISTORY (on-demand dari document_audit_logs)
     * =================================================================== */

    public function auditHistory(SuratJalan $sj): string
    {
        $sj->loadMissing(['items', 'signers', 'creator', 'departement']);
        $logs = $sj->auditLogs()->get();

        $pdf = $this->newPdf('Audit History ' . ($sj->sj_no ?? ''), sprintf(
            'Audit History di-generate %s dari tabel document_audit_logs oleh %s. Doc ID: %s',
            now()->format('d-m-Y H:i:s'), auth()->user()?->name ?? '-', $sj->uuid
        ));
        $pdf->AddPage();
        $pdf->SetY($this->drawLetterhead($pdf) + 3);
        $pdf->SetFont('helvetica', 'B', 15);
        $pdf->Cell(0, 8, 'AUDIT HISTORY / CERTIFICATE OF COMPLETION', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(0, 5, 'Surat Jalan ' . ($sj->sj_no ?? '(draft)'), 0, 1, 'C');
        $pdf->Ln(3);

        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $statusColor = [
            SuratJalan::STATUS_COMPLETED => '#15803d',
            SuratJalan::STATUS_REJECTED  => '#dc2626',
        ][$sj->status] ?? '#b45309';

        $created = $logs->firstWhere('action', DocumentAuditLogger::DOCUMENT_CREATED);
        $info = [
            'Document ID / UUID'     => $sj->uuid,
            'Jenis Dokumen'          => 'Surat Jalan (Barang Keluar)',
            'No. Surat Jalan'        => $sj->sj_no ?? '-',
            'Kepada / No. Kendaraan' => $sj->kepada . ' / ' . ($sj->no_kendaraan ?: '-'),
            'Status Akhir'           => '<b style="color:' . $statusColor . '">' . $e($sj->status) . '</b>',
            'Created By'             => $e($sj->creator?->name)
                . ($sj->creator?->email ? ' &lt;' . $e($sj->creator->email) . '&gt;' : '')
                . ' — ' . $e($sj->created_at->format('d-m-Y H:i:s')),
            'Submitted'              => $sj->submitted_at?->format('d-m-Y H:i:s') ?? '-',
            ($sj->status === SuratJalan::STATUS_REJECTED ? 'Rejected' : 'Completed') =>
                ($sj->status === SuratJalan::STATUS_REJECTED
                    ? $e($sj->rejected_at?->format('d-m-Y H:i:s')) . ' — alasan: ' . $e($sj->rejected_reason)
                    : ($sj->completed_at?->format('d-m-Y H:i:s') ?? '-')),
            'Data Fingerprint (SHA-256)' => '<span style="font-family:courier;font-size:7px">' . $this->fingerprint($sj) . '</span>',
        ];

        $html = '<table cellpadding="3" border="0.3" style="font-size:8.5px">';
        foreach ($info as $k => $v) {
            $safe = in_array($k, ['Status Akhir', 'Created By', 'Data Fingerprint (SHA-256)', 'Rejected'], true) ? $v : $e($v);
            $html .= '<tr><td width="32%" style="background-color:#f1f1f1"><b>' . $e($k) . '</b></td><td width="68%">' . $safe . '</td></tr>';
        }
        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        // --- Signer summary
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Signer Summary', 0, 1);
        $html = '<table cellpadding="3" border="0.3" style="font-size:8px">
            <tr style="background-color:#e5e5e5;font-weight:bold">
              <td width="5%" align="center">#</td><td width="14%">Slot</td><td width="22%">Nama</td>
              <td width="20%">Jabatan / Dept.</td><td width="11%">Status</td><td width="14%">Waktu</td><td width="14%">IP / Stamp</td>
            </tr>';
        foreach ($sj->signers as $s) {
            $html .= '<tr>'
                . '<td align="center">' . $s->step . '</td>'
                . '<td>' . $e($s->slotLabel()) . '</td>'
                . '<td>' . $e($s->signer_name) . '<br/><span style="color:#666">' . $e($s->user?->email ?: '-') . '</span></td>'
                . '<td>' . $e($s->signer_position ?: '-') . '<br/><span style="color:#666">' . $e($s->signer_departement ?: '-') . '</span></td>'
                . '<td>' . $e($s->status) . '</td>'
                . '<td>' . $e($s->signed_at?->format('d-m-Y H:i:s') ?? '-') . '</td>'
                . '<td>' . $e($s->ip_address ?: '-') . '<br/><span style="color:#666">' . $e($s->stamp_type ?: '-') . '</span></td>'
                . '</tr>';
        }
        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        // --- Chronological event log
        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 6, 'Chronological Event Log', 0, 1);
        $html = '<table cellpadding="3" border="0.3" style="font-size:7.5px">
            <thead><tr style="background-color:#e5e5e5;font-weight:bold">
              <td width="4%" align="center">#</td><td width="15%">Timestamp</td><td width="15%">Event</td>
              <td width="20%">Actor</td><td width="28%">Keterangan</td><td width="18%">IP / Device</td>
            </tr></thead>';
        foreach ($logs as $i => $log) {
            $html .= '<tr nobr="true">'
                . '<td width="4%" align="center">' . ($i + 1) . '</td>'
                . '<td width="15%">' . $e($log->created_at->format('d-m-Y H:i:s')) . '</td>'
                . '<td width="15%"><b>' . $e(DocumentAuditLogger::label($log->action)) . '</b></td>'
                . '<td width="20%">' . $e($log->actor_name ?: 'System') . '<br/><span style="color:#666">'
                    . $e(collect([$log->actor_email, $log->actor_position])->filter()->implode(' · ')) . '</span></td>'
                . '<td width="28%">' . $e($log->description) . '</td>'
                . '<td width="18%">' . $e($log->ip_address ?: '-') . '<br/><span style="color:#666">' . $e(self::describeUserAgent($log->user_agent)) . '</span></td>'
                . '</tr>';
        }
        $html .= '</table>';
        $pdf->writeHTML($html, true, false, true, false, '');

        $pdf->Ln(2);
        $pdf->SetFont('helvetica', 'I', 7.5);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->MultiCell(0, 4, 'Metode autentikasi seluruh aksi: Authenticated Internal Session (login aplikasi, tanpa OTP). '
            . 'Seluruh waktu dalam zona ' . config('app.timezone') . '. Laporan ini dibentuk langsung dari tabel document_audit_logs '
            . '(single source of truth) dan terpisah dari PDF Surat Jalan.', 0, 'L');

        return $pdf->Output('', 'S');
    }

    /** Ringkas user agent → "Chrome · Windows" */
    public static function describeUserAgent(?string $ua): string
    {
        if (!$ua) {
            return '-';
        }
        if ($ua === 'system') {
            return 'System';
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/')     => 'Edge',
            str_contains($ua, 'OPR/')     => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/')  => 'Chrome',
            str_contains($ua, 'Safari/')  => 'Safari',
            default                       => 'Browser',
        };
        $os = match (true) {
            str_contains($ua, 'Windows')                                  => 'Windows',
            str_contains($ua, 'Android')                                  => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad')      => 'iOS',
            str_contains($ua, 'Mac OS')                                   => 'macOS',
            str_contains($ua, 'Linux')                                    => 'Linux',
            default                                                       => 'Unknown OS',
        };
        return "{$browser} · {$os}";
    }

    /** Sidik jari isi dokumen (header + item + tanda tangan) untuk bukti integritas data. */
    public function fingerprint(SuratJalan $sj): string
    {
        $sj->loadMissing(['items', 'signers']);
        return hash('sha256', json_encode([
            'uuid'     => $sj->uuid,
            'sj_no'    => $sj->sj_no,
            'kepada'   => $sj->kepada,
            'kend'     => $sj->no_kendaraan,
            'kategori' => $sj->kategori,
            'lain'     => $sj->kategori_lain,
            'items'    => $sj->items->map(fn ($i) => [$i->line_no, $i->jenis_barang, (string) $i->qty, $i->satuan, $i->keterangan])->all(),
            'signers'  => $sj->signers->map(fn ($s) => [$s->step, $s->user_id, $s->status, $s->signed_at?->format('Y-m-d H:i:s.v')])->all(),
        ]));
    }

    /* =====================================================================
     |  Helpers
     * =================================================================== */

    private function newPdf(string $title, string $footerNote): TCPDF
    {
        $pdf = new class('P', 'mm', 'A4', true, 'UTF-8', false) extends TCPDF {
            public string $footerNote = '';

            public function Footer()
            {
                $this->SetY(-12);
                $this->SetFont('helvetica', '', 6.5);
                $this->SetTextColor(110, 110, 110);
                $this->MultiCell(150, 3, $this->footerNote, 0, 'L', false, 0);
                $this->Cell(0, 3, 'Hal. ' . $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
            }
        };
        $pdf->footerNote = $footerNote;
        $pdf->SetCreator(config('app.name'));
        $pdf->SetAuthor(config('surat_jalan.company.name'));
        $pdf->SetTitle($title);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(self::M_LEFT, 12, self::M_RIGHT);
        $pdf->SetAutoPageBreak(true, self::FOOTER_H);
        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor(30, 30, 30);

        return $pdf;
    }

    private function watermark(TCPDF $pdf, string $text, array $rgb): void
    {
        $pages = $pdf->getNumPages();
        $auto = $pdf->getAutoPageBreak();
        $pdf->SetAutoPageBreak(false);
        for ($p = 1; $p <= $pages; $p++) {
            $pdf->setPage($p);
            // Satu watermark di tengah tiap format (atas & bawah), karena kertas akan dirobek dua.
            foreach ([self::HALF_H / 2, self::HALF_H * 1.5] as $cy) {
                $pdf->SetAlpha(0.12);
                $pdf->SetFont('helvetica', 'B', 46);
                $pdf->SetTextColor(...$rgb);
                $pdf->StartTransform();
                $pdf->Rotate(20, self::PAGE_W / 2, $cy);
                $pdf->SetXY(0, $cy - 10);
                $pdf->Cell(self::PAGE_W, 20, $text, 0, 0, 'C');
                $pdf->StopTransform();
                $pdf->SetAlpha(1);
            }
        }
        $pdf->SetTextColor(20, 20, 20);
        $pdf->SetAutoPageBreak($auto, self::FOOTER_H);
        $pdf->lastPage();
    }
}
