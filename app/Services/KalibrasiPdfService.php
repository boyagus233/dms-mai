<?php

namespace App\Services;

use App\Models\Kalibrasi;
use App\Models\KalibrasiReviewer;
use App\Models\KalibrasiSigner;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Tcpdf\Fpdi;

class KalibrasiPdfService
{
    private const STORAGE_DIR = 'kalibrasi';
    private const M_LEFT = 12;
    private const M_RIGHT = 12;
    private const CONTENT_W = 186; // 210 - 12 - 12

    /**
     * Generate unique certificate number: CAL/INT/YYYY/MM/0001 or CAL/EXT/...
     */
    public function generateCertificateNumber(string $type = 'INTERNAL'): string
    {
        $prefix = $type === 'EKSTERNAL' ? 'CAL/EXT' : 'CAL/INT';
        $year = date('Y');
        $month = date('m');

        $latest = Kalibrasi::where('certificate_number', 'LIKE', "{$prefix}/{$year}/{$month}/%")
            ->orderBy('id', 'desc')
            ->first();

        $seq = 1;
        if ($latest) {
            $parts = explode('/', $latest->certificate_number);
            $lastSeq = end($parts);
            if (is_numeric($lastSeq)) {
                $seq = (int) $lastSeq + 1;
            }
        }

        return sprintf('%s/%s/%s/%04d', $prefix, $year, $month, $seq);
    }

    /**
     * Resolve configured Approver (Step 3) for backwards compatibility.
     */
    public function resolveApprover(?User $technician = null): ?User
    {
        return KalibrasiReviewer::resolveActiveReviewers()['approver'];
    }

    /**
     * Generate Merged PDF:
     * Page 1: Calibration Certificate / External Verification Sheet with 3 sequential signature boxes
     * Page 2..N: Uploaded measurement worksheet or official vendor PDF
     */
    public function generateMergedPdf(Kalibrasi $kalibrasi, bool $isFinal = false): string
    {
        $kalibrasi->loadMissing([
            'alatUkur',
            'technician.employee.positions',
            'checker.employee.positions',
            'approver.employee.positions',
            'signers.user.employee.positions',
            'vendor',
        ]);

        $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);

        $titlePrefix = $kalibrasi->calibration_type === 'EKSTERNAL'
            ? 'Lembar Verifikasi Kalibrasi Eksternal - '
            : 'Sertifikat Kalibrasi - ';

        $pdf->SetCreator('SYS-DOCS QMS Calibration');
        $pdf->SetAuthor('Quality Assurance Dept');
        $pdf->SetTitle($titlePrefix . $kalibrasi->certificate_number);
        $pdf->SetSubject('Calibration Certificate');

        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::M_LEFT, 10, self::M_RIGHT);
        $pdf->SetAutoPageBreak(false);

        // -------------------------------------------------------------
        // Halaman 1: Template Sertifikat / Verifikasi Kalibrasi
        // -------------------------------------------------------------
        $pdf->AddPage();

        $html = view('content.kalibrasi.pdf.certificate_template', [
            'kalibrasi' => $kalibrasi,
            'isFinal'   => $isFinal,
        ])->render();

        $pdf->writeHTML($html, true, false, true, false, '');

        $sigStartY = min(max((float) $pdf->GetY() + 1.5, 195.0), 232.0);
        $this->drawThreeSignatures($pdf, $kalibrasi, $sigStartY);

        // -------------------------------------------------------------
        // Halaman 2 dst.: Import attachment PDF (worksheet / vendor cert)
        // -------------------------------------------------------------
        if ($kalibrasi->raw_attachment_pdf) {
            $attachmentFullPath = Storage::disk('public')->path($kalibrasi->raw_attachment_pdf);

            if (File::exists($attachmentFullPath)) {
                try {
                    $pageCount = $pdf->setSourceFile($attachmentFullPath);
                    for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                        $templateId = $pdf->importPage($pageNo);
                        $size = $pdf->getTemplateSize($templateId);

                        $orientation = $size['width'] > $size['height'] ? 'L' : 'P';
                        $pdf->AddPage($orientation, [$size['width'], $size['height']]);
                        $pdf->useTemplate($templateId);

                        $bannerPrefix = $kalibrasi->calibration_type === 'EKSTERNAL'
                            ? 'Lampiran Sertifikat Vendor Resmi'
                            : 'Lampiran Hasil Kalibrasi Internal';

                        $pdf->SetFont('helvetica', 'I', 8);
                        $pdf->SetTextColor(120, 120, 120);
                        $pdf->Text(12, 6, "{$bannerPrefix} | No. Sertifikat: {$kalibrasi->certificate_number} | Hal " . ($pageNo + 1));
                    }
                } catch (\Throwable $e) {
                    // Proceed gracefully if attachment PDF is encrypted or unsupported by FPDI parser
                }
            }
        }

        $subDir = $isFinal ? 'final' : 'previews';
        $relativeDir = self::STORAGE_DIR . "/{$subDir}";
        Storage::disk('public')->makeDirectory($relativeDir);

        $safeCertNo = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $kalibrasi->certificate_number), '_') ?: 'cert';
        $fileName = "{$safeCertNo}_{$kalibrasi->id}_" . ($isFinal ? 'FINAL' : 'DRAFT') . '.pdf';
        $relativePath = "{$relativeDir}/{$fileName}";
        $savePath = Storage::disk('public')->path($relativePath);

        $pdf->Output($savePath, 'F');

        return $relativePath;
    }

    /**
     * Draw 3 side-by-side signature boxes (Creator, Checker, Approver) + footer note on Page 1.
     */
    protected function drawThreeSignatures(Fpdi $pdf, Kalibrasi $kalibrasi, float $y): void
    {
        $w = self::CONTENT_W / 3; // 62mm per column
        $labelH = 5.5;
        $stampH = 19.0;
        $nameH = 4.2;
        $metaH = 3.5;
        $dateH = 3.5;

        $stepDefinitions = [
            1 => ['label' => 'Dibuat / Dikalibrasi Oleh', 'fallback' => $kalibrasi->technician],
            2 => ['label' => 'Diperiksa Oleh (Checker)', 'fallback' => $kalibrasi->checker],
            3 => ['label' => 'Disetujui Oleh (Approver)', 'fallback' => $kalibrasi->approver],
        ];

        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetLineWidth(0.2);

        foreach ($stepDefinitions as $step => $def) {
            $colIdx = $step - 1;
            $x = self::M_LEFT + ($colIdx * $w);
            /** @var ?KalibrasiSigner $signer */
            $signer = $kalibrasi->signerForStep($step);

            $boxLabel = $signer?->slot_label ?: $def['label'];
            $fallbackUser = $def['fallback'];
            $displayName = $signer?->signer_name ?: ($fallbackUser?->employee?->name ?: ($fallbackUser?->name ?: '-'));
            $displayPos = $signer?->signer_position
                ?: ($fallbackUser?->employee?->positions?->name ?: ($step === 1 ? 'Teknisi / User' : ($step === 2 ? 'Checker' : 'Approver')));

            // Role header
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->SetFillColor(241, 245, 249);
            $pdf->SetTextColor(30, 41, 59);
            $pdf->MultiCell($w, $labelH, $boxLabel, 1, 'C', true, 0, $x, $y, true, 0, false, true, $labelH, 'M');

            // Signature / QR stamp frame
            $sy = $y + $labelH;
            $pdf->Rect($x, $sy, $w, $stampH);
            $this->drawSignerStampCell($pdf, $kalibrasi, $signer, $x, $sy, $w, $stampH);

            // Signer Name
            $ny = $sy + $stampH;
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->SetTextColor(15, 23, 42);
            $pdf->MultiCell($w, $nameH, $displayName, 'LR', 'C', false, 0, $x, $ny, true, 0, false, true, $nameH, 'M', true);

            // Position
            $pdf->SetFont('helvetica', '', 6.5);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->MultiCell($w, $metaH, $displayPos, 'LR', 'C', false, 0, $x, $ny + $nameH, true, 0, false, true, $metaH, 'M', true);

            // Date/status footer line
            $dateText = 'Status: Menunggu';
            if ($signer && $signer->isSigned() && $signer->signed_at) {
                $dateText = 'Signed: ' . $signer->signed_at->format('d/m/Y H:i');
            } elseif ($signer && $signer->isRejected() && $signer->signed_at) {
                $dateText = 'Ditolak: ' . $signer->signed_at->format('d/m/Y H:i');
            } elseif ($signer && $signer->isPending()) {
                $dateText = 'Menunggu TTD';
            }
            $pdf->MultiCell($w, $dateH, $dateText, 'LRB', 'C', false, 0, $x, $ny + $nameH + $metaH, true, 0, false, true, $dateH, 'M', true);
        }

        $footerY = $y + $labelH + $stampH + $nameH + $metaH + $dateH + 2.5;
        $pdf->SetFont('helvetica', '', 7.0);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Line(self::M_LEFT, $footerY, self::M_LEFT + self::CONTENT_W, $footerY);

        $note = $kalibrasi->calibration_type === 'EKSTERNAL'
            ? "Catatan: 1. Lembar verifikasi ini menjadi bukti pemeriksaan internal atas sertifikat kalibrasi eksternal dari vendor terlampir.\n2. Sertifikat resmi laboratorium eksternal terlampir utuh pada halaman berikutnya."
            : "Catatan: 1. Sertifikat ini sah sebagai bukti kelayakan alat ukur sejak tanggal kalibrasi hingga jatuh tempo berikutnya.\n2. Rincian titik ukur, nilai koreksi, dan lembar kerja terlampir pada halaman-halaman berikutnya.";

        $pdf->MultiCell(self::CONTENT_W, 9, $note, 0, 'L', false, 1, self::M_LEFT, $footerY + 1.5);
        $pdf->SetTextColor(15, 23, 42);
    }

    protected function drawSignerStampCell(Fpdi $pdf, Kalibrasi $kalibrasi, ?KalibrasiSigner $signer, float $x, float $y, float $w, float $h): void
    {
        $pad = 2.0;

        if (!$signer || (!$signer->isSigned() && !$signer->isRejected())) {
            $pdf->SetFont('helvetica', 'I', 7.5);
            if ($signer && $signer->isPending()) {
                $pdf->SetTextColor(217, 119, 6);
                $pdf->MultiCell($w, $h, '[ Menunggu Tanda Tangan ]', 0, 'C', false, 0, $x, $y, true, 0, false, true, $h, 'M');
            } else {
                $pdf->SetTextColor(148, 163, 184);
                $pdf->MultiCell($w, $h, '[ Menunggu Giliran ]', 0, 'C', false, 0, $x, $y, true, 0, false, true, $h, 'M');
            }
            return;
        }

        if ($signer->isRejected()) {
            $pdf->SetFont('helvetica', 'B', 9.0);
            $pdf->SetTextColor(220, 38, 38);
            $pdf->MultiCell($w, $h, 'DITOLAK (REJECTED)', 0, 'C', false, 0, $x, $y, true, 0, false, true, $h, 'M');
            return;
        }

        if ($signer->stamp_path && Storage::disk('local')->exists($signer->stamp_path)) {
            $absPath = Storage::disk('local')->path($signer->stamp_path);
            $pdf->Image($absPath, $x + $pad, $y + $pad, $w - (2 * $pad), $h - (2 * $pad), '', '', '', true, 300, '', false, false, 0, 'CM');
            return;
        }

        // Fallback QR stamp when signer uses profile stamp without saved image
        $qrSize = $h - (2 * $pad);
        $pdf->write2DBarcode(
            $signer->qrPayload($kalibrasi),
            'QRCODE,M',
            $x + $pad + 1,
            $y + $pad,
            $qrSize,
            $qrSize,
            ['border' => false, 'padding' => 0, 'fgcolor' => [15, 23, 42], 'bgcolor' => false],
            'N'
        );

        $tx = $x + $pad + $qrSize + 2.5;
        $tw = $w - $qrSize - (2 * $pad) - 3.5;
        $pdf->SetFont('helvetica', 'B', 6.5);
        $pdf->SetTextColor(22, 101, 52);
        $pdf->MultiCell($tw, 3.2, "DIGITALLY\nSIGNED", 0, 'L', false, 1, $tx, $y + $pad + 1.5);
        $pdf->SetFont('helvetica', '', 5.8);
        $pdf->SetTextColor(71, 85, 105);
        $pdf->MultiCell($tw, 3.0, $signer->signed_at?->format('d/m/Y') . "\n" . $signer->signed_at?->format('H:i:s'), 0, 'L', false, 1, $tx, $pdf->GetY() + 0.5);
    }
}
