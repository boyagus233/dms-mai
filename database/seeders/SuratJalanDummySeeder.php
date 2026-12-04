<?php

namespace Database\Seeders;

use App\Models\Departement;
use App\Models\SuratJalan;
use App\Models\SuratJalanItem;
use App\Models\SuratJalanSigner;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder data dummy realistis Modul Surat Jalan untuk demo/testing dashboard & export.
 *
 * Seluruh record dummy ditandai prefix UUID "00000000-0000-4d5a-9999-..." sehingga
 * mudah dibedakan dan dapat dibersihkan kapan saja lewat SuratJalanDummySeeder::purge()
 * tanpa menyentuh data asli buatan user.
 */
class SuratJalanDummySeeder extends Seeder
{
    public const UUID_PREFIX = '00000000-0000-4d5a-9999-';

    private const ROMAN_MONTHS = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    /**
     * Hapus semua data dummy yang dibuat seeder ini tanpa mengganggu transaksi asli.
     */
    public static function purge(): int
    {
        return DB::transaction(function () {
            $ids = SuratJalan::where('uuid', 'like', self::UUID_PREFIX . '%')->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }
            SuratJalanSigner::whereIn('surat_jalan_id', $ids)->delete();
            SuratJalanItem::whereIn('surat_jalan_id', $ids)->delete();

            return SuratJalan::whereIn('id', $ids)->delete();
        });
    }

    public function run(): void
    {
        $depts = Departement::query()->get()->keyBy('code');
        $fallbackDept = $depts->first();
        if (!$fallbackDept) {
            $this->command?->error('Master m_departement kosong.');
            return;
        }

        $pemeriksaDept = $depts->get(config('surat_jalan.pemeriksa_departement_code', 'HR')) ?? $fallbackDept;

        $activeUsers = User::query()
            ->where('is_active', 1)
            ->with(['employee.positions', 'employee.departements'])
            ->orderBy('id')
            ->get();

        if ($activeUsers->isEmpty()) {
            $this->command?->error('Tabel users tidak memiliki user aktif.');
            return;
        }

        $fallbackUser = $activeUsers->first();
        $usersByDept = [];
        foreach ($activeUsers as $u) {
            $dId = (int) ($u->employee?->departement ?? 0);
            if ($dId > 0) {
                $usersByDept[$dId][] = $u;
            }
        }
        $hrMembers = $usersByDept[$pemeriksaDept->id] ?? [$fallbackUser];

        $existingUuids = SuratJalan::where('uuid', 'like', self::UUID_PREFIX . '%')
            ->pluck('uuid')
            ->flip()
            ->all();

        // Hitung nomor urut terakhir yg sudah ada di DB per suffix supaya tidak bentrok dengan data asli.
        $seqCache = [];
        $nextSjNo = function (string $deptCode, Carbon $date) use (&$seqCache): string {
            $roman = self::ROMAN_MONTHS[$date->month] ?? 'I';
            $company = config('surat_jalan.company_code', 'MAI');
            $digits = (int) config('surat_jalan.number_digits', 3);
            $suffix = "/{$deptCode}/{$company}/{$roman}/{$date->year}";

            if (!isset($seqCache[$suffix])) {
                $last = SuratJalan::where('sj_no', 'like', '%' . $suffix)
                    ->selectRaw("MAX(CAST(SUBSTRING_INDEX(sj_no, '/', 1) AS UNSIGNED)) AS last_seq")
                    ->value('last_seq');
                $seqCache[$suffix] = (int) $last;
            }

            $seqCache[$suffix]++;

            return str_pad((string) $seqCache[$suffix], $digits, '0', STR_PAD_LEFT) . $suffix;
        };

        $scenarios = $this->scenarios();
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (
            $scenarios,
            $existingUuids,
            $depts,
            $fallbackDept,
            $pemeriksaDept,
            $usersByDept,
            $hrMembers,
            $activeUsers,
            $fallbackUser,
            $nextSjNo,
            &$created,
            &$skipped
        ) {
            foreach ($scenarios as $idx => $sc) {
                $seq = $idx + 1;
                $uuid = self::UUID_PREFIX . str_pad((string) $seq, 12, '0', STR_PAD_LEFT);
                if (isset($existingUuids[$uuid])) {
                    $skipped++;
                    continue;
                }

                $dept = $depts->get($sc['dept']) ?? $fallbackDept;
                $deptUsers = $usersByDept[$dept->id] ?? [$fallbackUser];
                $creator = $deptUsers[$seq % count($deptUsers)];
                $atasan = count($deptUsers) > 1
                    ? $deptUsers[($seq + 1) % count($deptUsers)]
                    : ($activeUsers->firstWhere('id', '!=', $creator->id) ?? $creator);
                $hrSigner = $hrMembers[$seq % count($hrMembers)];

                $date = Carbon::createFromFormat('!Y-m-d', $sc['date']);
                $submittedAt = $date->copy()->setTime(8 + ($seq % 5), 10 + (($seq * 7) % 45), 0);
                $leadHours = (float) ($sc['lead_hours'] ?? 6.0);
                $status = $sc['status'];

                $step2At = $submittedAt->copy()->addMinutes((int) round(max(25, $leadHours * 22)));
                $step3At = $submittedAt->copy()->addMinutes((int) round(max(45, $leadHours * 60)));

                $completedAt = $status === SuratJalan::STATUS_COMPLETED ? $step3At : null;
                $rejectedAt = $status === SuratJalan::STATUS_REJECTED ? $step2At : null;
                $pendingStep = (int) ($sc['pending_step'] ?? 3);

                $currentStep = match ($status) {
                    SuratJalan::STATUS_COMPLETED   => 3,
                    SuratJalan::STATUS_IN_PROGRESS => $pendingStep,
                    SuratJalan::STATUS_REJECTED    => 2,
                    default                        => 0,
                };

                $sj = new SuratJalan([
                    'uuid'            => $uuid,
                    'sj_no'           => $nextSjNo($dept->code ?: 'GEN', $date),
                    'departement_id'  => $dept->id,
                    'location'        => config('surat_jalan.default_location', 'Karawang'),
                    'sj_date'         => $date->format('Y-m-d'),
                    'kepada_tipe'     => $sc['kepada_tipe'],
                    'kepada'          => $sc['kepada'],
                    'no_kendaraan'    => $sc['plate'],
                    'kategori'        => $sc['kategori'],
                    'kategori_lain'   => in_array('LAIN_LAIN', $sc['kategori'], true) ? ($sc['kategori_lain'] ?? 'Keperluan Operasional') : null,
                    'status'          => $status,
                    'current_step'    => $currentStep,
                    'rejected_reason' => $status === SuratJalan::STATUS_REJECTED ? ($sc['reject_reason'] ?? 'Perlu revisi kelengkapan dokumen/qty.') : null,
                    'rejected_by'     => $status === SuratJalan::STATUS_REJECTED ? $atasan->id : null,
                    'rejected_at'     => $rejectedAt,
                    'submitted_at'    => $submittedAt,
                    'completed_at'    => $completedAt,
                    'created_by'      => $creator->id,
                    'updated_by'      => $status === SuratJalan::STATUS_COMPLETED ? $hrSigner->id : $creator->id,
                ]);
                $sj->timestamps = false;
                $sj->created_at = $submittedAt;
                $sj->updated_at = $completedAt ?? $rejectedAt ?? $submittedAt;
                $sj->save();

                foreach ($sc['items'] as $lineIdx => $it) {
                    $sj->items()->create([
                        'line_no'      => $lineIdx + 1,
                        'jenis_barang' => $it[0],
                        'qty'          => $it[1],
                        'satuan'       => $it[2],
                        'keterangan'   => $it[3] ?? null,
                    ]);
                }

                // Step 1: User / Pemohon (selalu SIGNED saat submitted)
                $this->createSigner($sj, 1, 'DISERAHKAN', $creator, null, SuratJalanSigner::STATUS_SIGNED, $submittedAt, null);

                // Step 2: Atasan User
                $step2Status = match (true) {
                    $status === SuratJalan::STATUS_COMPLETED                              => SuratJalanSigner::STATUS_SIGNED,
                    $status === SuratJalan::STATUS_REJECTED                               => SuratJalanSigner::STATUS_REJECTED,
                    $status === SuratJalan::STATUS_IN_PROGRESS && $pendingStep === 2      => SuratJalanSigner::STATUS_PENDING,
                    default                                                               => SuratJalanSigner::STATUS_SIGNED,
                };
                $this->createSigner(
                    $sj,
                    2,
                    'MENGETAHUI',
                    $atasan,
                    null,
                    $step2Status,
                    in_array($step2Status, [SuratJalanSigner::STATUS_SIGNED, SuratJalanSigner::STATUS_REJECTED], true) ? $step2At : null,
                    $step2Status === SuratJalanSigner::STATUS_REJECTED ? ($sc['reject_reason'] ?? null) : null
                );

                // Step 3: Member HR-GA
                $step3Status = match (true) {
                    $status === SuratJalan::STATUS_COMPLETED                         => SuratJalanSigner::STATUS_SIGNED,
                    $status === SuratJalan::STATUS_IN_PROGRESS && $pendingStep === 3 => SuratJalanSigner::STATUS_PENDING,
                    default                                                          => SuratJalanSigner::STATUS_WAITING,
                };
                if ($step3Status === SuratJalanSigner::STATUS_SIGNED) {
                    $this->createSigner($sj, 3, 'PEMERIKSA', $hrSigner, $pemeriksaDept->id, SuratJalanSigner::STATUS_SIGNED, $step3At, null);
                } else {
                    $sj->signers()->create([
                        'step'                 => 3,
                        'slot'                 => 'PEMERIKSA',
                        'user_id'              => null,
                        'group_departement_id' => $pemeriksaDept->id,
                        'employee_id'          => null,
                        'signer_name'          => 'Member ' . $pemeriksaDept->name,
                        'signer_position'      => null,
                        'signer_departement'   => $pemeriksaDept->name,
                        'status'               => $step3Status,
                    ]);
                }

                $created++;
            }
        });

        $this->command?->info("SuratJalanDummySeeder selesai: {$created} dibuat, {$skipped} sudah ada.");
    }

    private function createSigner(
        SuratJalan $sj,
        int $step,
        string $slot,
        User $user,
        ?int $groupDeptId,
        string $status,
        ?Carbon $signedAt,
        ?string $note
    ): void {
        $emp = $user->employee;
        $isActed = in_array($status, [SuratJalanSigner::STATUS_SIGNED, SuratJalanSigner::STATUS_REJECTED], true);

        $sj->signers()->create([
            'step'                 => $step,
            'slot'                 => $slot,
            'user_id'              => $user->id,
            'group_departement_id' => $groupDeptId,
            'employee_id'          => $emp?->id,
            'signer_name'          => $emp?->name ?: $user->name,
            'signer_position'      => $emp?->positions?->name,
            'signer_departement'   => $emp?->departements?->name,
            'status'               => $status,
            'stamp_type'           => $isActed ? SuratJalanSigner::STAMP_QR : null,
            'stamp_path'           => null,
            'signed_at'            => $signedAt,
            'ip_address'           => $isActed ? '10.10.1.' . (20 + ($step * 7)) : null,
            'note'                 => $note,
        ]);
    }

    private function scenarios(): array
    {
        return [
            // --- JANUARI 2026 (2) ---
            [
                'date' => '2026-01-09', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 14.5,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Prima Tooling Indonesia', 'plate' => 'T 9124 AB',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Dies Stamping Part Bracket RH', 2, 'SET', 'Regrind punch & die'], ['Guide Post & Bushing 32mm', 4, 'PCS', 'Ganti aus']],
            ],
            [
                'date' => '2026-01-22', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 6.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Samator Indo Gas', 'plate' => 'T 8411 KB',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Tabung Gas Argon Kosong (Tukar Isi)', 12, 'UNIT', 'Refill welding line']],
            ],

            // --- FEBRUARI 2026 (3) ---
            [
                'date' => '2026-02-05', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 5.2,
                'kepada_tipe' => 'LAINNYA', 'kepada' => 'CV. Mitra Kalibrasi Presisi', 'plate' => 'B 9021 UYA',
                'kategori' => ['LAIN_LAIN'], 'kategori_lain' => 'Kalibrasi Eksternal Alat Ukur',
                'items' => [['Digital Caliper Mitutoyo 300mm', 5, 'UNIT', 'Kalibrasi tahunan'], ['Micrometer Outside 0-25mm', 3, 'UNIT', 'Sertifikat KAN']],
            ],
            [
                'date' => '2026-02-14', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 28.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Karya Logam Daur Ulang', 'plate' => 'T 9802 DA',
                'kategori' => ['DIBUANG'],
                'items' => [['Scrap Potongan Plat SPCC 1.2mm', 850, 'KG', 'Area press line A']],
            ],
            [
                'date' => '2026-02-24', 'dept' => 'EG', 'status' => 'COMPLETED', 'lead_hours' => 9.5,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Astra Honda Motor', 'plate' => 'B 9455 FKA',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Part Stay Comp Mirror K1A', 15, 'PCS', 'Trial fitting masspro']],
            ],

            // --- MARET 2026 (2) ---
            [
                'date' => '2026-03-11', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 18.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Sinar Teknik Elektro', 'plate' => 'T 8831 DA',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Motor Servo Press 15KW Mitsubishi', 1, 'UNIT', 'Rewinding & cek encoder']],
            ],
            [
                'date' => '2026-03-26', 'dept' => 'HR', 'status' => 'COMPLETED', 'lead_hours' => 4.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'CV. Bersih Mandiri Sejahtera', 'plate' => 'T 9015 KL',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Drum Besi Bekas Oli Hidrolik', 8, 'UNIT', 'Tukar drum baru']],
            ],

            // --- APRIL 2026 (3) ---
            [
                'date' => '2026-04-06', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 7.8,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Indokarya Presisi Tooling', 'plate' => 'B 9711 BXT',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Jig Welding Sub-Assy Frame B', 2, 'SET', 'Setting ulang clamp']],
            ],
            [
                'date' => '2026-04-17', 'dept' => 'QC', 'status' => 'COMPLETED', 'lead_hours' => 4.6,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Steel Pipe Industry Tbk', 'plate' => 'T 8190 MM',
                'kategori' => ['SAMPLE_SUPPLIER'],
                'items' => [['Sample Coil Return NG Gelombang', 1, 'ROLL', 'Claim material ke supplier']],
            ],
            [
                'date' => '2026-04-28', 'dept' => 'PROD', 'status' => 'REJECTED', 'lead_hours' => 3.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Cahaya Logam Abadi', 'plate' => 'T 9204 BC',
                'kategori' => ['DIBUANG'],
                'items' => [['Scrap Skeleton Dies Line 3', 620, 'KG', 'Belum ditimbang ulang']],
                'reject_reason' => 'Mohon lampirkan tiket timbangan resmi dari area scrap sebelum keluar.',
            ],

            // --- MEI 2026 (4) ---
            [
                'date' => '2026-05-04', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 11.2,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Cooltech Chiller Nusantara', 'plate' => 'B 9321 VPA',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Unit Compressor Chiller Spot Weld', 1, 'UNIT', 'Overhaul & ganti bearing']],
            ],
            [
                'date' => '2026-05-12', 'dept' => 'PP', 'status' => 'COMPLETED', 'lead_hours' => 5.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Kemas Plastik Indonesia', 'plate' => 'T 8552 KA',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Box Polybox Part Retur Cacat', 24, 'BOX', 'Tukar box kondisi baik']],
            ],
            [
                'date' => '2026-05-19', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 8.4,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Astra Daihatsu Motor', 'plate' => 'B 9110 SXR',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Bracket Bumper Front D26A', 10, 'PCS', 'Initial sample ISIR']],
            ],
            [
                'date' => '2026-05-27', 'dept' => 'HR', 'status' => 'COMPLETED', 'lead_hours' => 3.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'CV. Karya Printer Karawang', 'plate' => 'T 1742 EA',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Cartridge Toner Printer Kosong', 14, 'PCS', 'Refill / tukar unit']],
            ],

            // --- JUNI 2026 (3) ---
            [
                'date' => '2026-06-08', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 16.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Mitra Scrap Industri', 'plate' => 'T 9540 DD',
                'kategori' => ['DIBUANG'],
                'items' => [['Limbah Potongan Plat Galvalum', 1200, 'KG', 'Muat truk wingbox'], ['Pallet Kayu Rusak', 18, 'PALLET', 'Afval gudang']],
            ],
            [
                'date' => '2026-06-16', 'dept' => 'EG', 'status' => 'COMPLETED', 'lead_hours' => 22.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Machining Presisi Jaya', 'plate' => 'B 9088 UTX',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Checking Fixture Door Hinge LH', 1, 'SET', 'Modifikasi pin locator']],
            ],
            [
                'date' => '2026-06-25', 'dept' => 'IT', 'status' => 'COMPLETED', 'lead_hours' => 4.2,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Solusi Network Mandiri', 'plate' => 'B 2145 KZM',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['UPS Server APC 3000VA', 2, 'UNIT', 'Ganti modul baterai']],
            ],

            // --- JULI 2026 (4) ---
            [
                'date' => '2026-07-03', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 9.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Prima Tooling Indonesia', 'plate' => 'T 9124 AB',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Die Piercing Bracket Tank 600T', 1, 'SET', 'Sharpening punch']],
            ],
            [
                'date' => '2026-07-11', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 6.4,
                'kepada_tipe' => 'LAINNYA', 'kepada' => 'PT. Sucofindo Cibitung', 'plate' => 'B 9633 JLA',
                'kategori' => ['LAIN_LAIN'], 'kategori_lain' => 'Pengujian Salt Spray Lab Eksternal',
                'items' => [['Test Piece Coating Plating Zn', 20, 'PCS', 'Uji ketahanan karat 96 jam']],
            ],
            [
                'date' => '2026-07-20', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 12.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Samator Indo Gas', 'plate' => 'T 8411 KB',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Tabung Gas CO2 Kosong', 15, 'UNIT', 'Tukar tabung isi'], ['Tabung Oksigen Kosong', 6, 'UNIT', 'Tukar tabung isi']],
            ],
            [
                'date' => '2026-07-29', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 15.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Karya Logam Daur Ulang', 'plate' => 'T 9802 DA',
                'kategori' => ['DIBUANG'],
                'items' => [['Scrap Aluminium Offcut Line 2', 430, 'KG', 'Periode Juli']],
            ],

            // --- AGUSTUS 2026 (5) ---
            [
                'date' => '2026-08-05', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 8.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Sinar Welding Nusantara', 'plate' => 'B 9221 KPR',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Welding Gun Spot Robotic Line B', 3, 'UNIT', 'Service silinder & tip']],
            ],
            [
                'date' => '2026-08-12', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 5.0,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Yamaha Indonesia Motor Mfg', 'plate' => 'B 9180 TYU',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Muffler Stay B65', 12, 'PCS', 'Confirm dimensi CMM']],
            ],
            [
                'date' => '2026-08-19', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 32.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Hidrolik Power Bekasi', 'plate' => 'B 9504 FRT',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Pompa Hidrolik Press 400T', 1, 'UNIT', 'Ganti seal kit & tes tekanan']],
            ],
            [
                'date' => '2026-08-24', 'dept' => 'HR', 'status' => 'COMPLETED', 'lead_hours' => 3.8,
                'kepada_tipe' => 'LAINNYA', 'kepada' => 'Yayasan Limbah Ramah Lingkungan', 'plate' => 'T 8771 PL',
                'kategori' => ['DIBUANG'],
                'items' => [['Kardus Kemasan Bekas Gudang', 310, 'KG', 'Pemusnahan arsip kemasan'], ['Kursi Kantor Rusak', 6, 'UNIT', 'Aset afval']],
            ],
            [
                'date' => '2026-08-29', 'dept' => 'QC', 'status' => 'REJECTED', 'lead_hours' => 2.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Denso Manufacturing Indonesia', 'plate' => 'B 9007 WZA',
                'kategori' => ['SAMPLE_SUPPLIER'],
                'items' => [['Sample Bracket Sensor NG', 8, 'PCS', 'Salah kode part']],
                'reject_reason' => 'Part number pada fisik belum sama dengan form NCR QA.',
            ],

            // --- SEPTEMBER 2026 (4) ---
            [
                'date' => '2026-09-04', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 10.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Kemas Plastik Indonesia', 'plate' => 'T 8552 KA',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Pallet Besi Return Vendor', 10, 'PALLET', 'Tukar pallet ukuran standar']],
            ],
            [
                'date' => '2026-09-14', 'dept' => 'EG', 'status' => 'COMPLETED', 'lead_hours' => 7.2,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Nippon Steel Karawang', 'plate' => 'T 9301 MN',
                'kategori' => ['SAMPLE_SUPPLIER'],
                'items' => [['Potongan Material Uji Tarik SPHC 2.0mm', 6, 'LEMBAR', 'Validasi spesifikasi batch baru']],
            ],
            [
                'date' => '2026-09-21', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 6.0,
                'kepada_tipe' => 'LAINNYA', 'kepada' => 'CV. Mitra Kalibrasi Presisi', 'plate' => 'B 9021 UYA',
                'kategori' => ['LAIN_LAIN'], 'kategori_lain' => 'Kalibrasi Eksternal Alat Ukur',
                'items' => [['Dial Test Indicator Mitutoyo', 4, 'UNIT', 'Kalibrasi berkala Q3'], ['Height Gauge 600mm', 1, 'UNIT', 'Kalibrasi berkala Q3']],
            ],
            [
                'date' => '2026-09-28', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 14.0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Sinar Teknik Elektro', 'plate' => 'T 8831 DA',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Inverter Conveyor Line Welding', 2, 'UNIT', 'Perbaikan board power']],
            ],

            // --- OKTOBER 2026 (6) ---
            [
                'date' => '2026-10-03', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 8.5,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Prima Tooling Indonesia', 'plate' => 'T 9124 AB',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Dies Forming Crossmember LH', 1, 'SET', 'Polish radius & ganti spring']],
            ],
            [
                'date' => '2026-10-09', 'dept' => 'PP', 'status' => 'COMPLETED', 'lead_hours' => 4.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Samator Indo Gas', 'plate' => 'T 8411 KB',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Tabung Gas Nitrogen Kosong', 8, 'UNIT', 'Tukar isi penuh']],
            ],
            [
                'date' => '2026-10-15', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 6.8,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Astra Honda Motor', 'plate' => 'B 9455 FKA',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Frame Sub-Assy K2F', 20, 'PCS', 'Trial line Plant Cikarang']],
            ],
            [
                'date' => '2026-10-20', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 11.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Mitra Scrap Industri', 'plate' => 'T 9540 DD',
                'kategori' => ['DIBUANG'],
                'items' => [['Scrap Coil & Plat Reject Press', 980, 'KG', 'Keluar sesuai BA scrap']],
            ],
            [
                'date' => '2026-10-26', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 19.5,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Hidrolik Power Bekasi', 'plate' => 'B 9504 FRT',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Silinder Cushion Press 250T', 1, 'UNIT', 'Honing & ganti seal']],
            ],
            [
                'date' => '2026-10-30', 'dept' => 'HR', 'status' => 'COMPLETED', 'lead_hours' => 3.2,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Aneka Safety Indonesia', 'plate' => 'T 8120 RA',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Sepatu Safety Ukuran Salah Kirim', 12, 'SET', 'Tukar ukuran 41 & 42']],
            ],

            // --- NOVEMBER 2026 (6) --- (plus 1 existing BOD = 7 total)
            [
                'date' => '2026-11-04', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 7.4,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Sinar Welding Nusantara', 'plate' => 'B 9221 KPR',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Torch Welding MIG Panasonic 350A', 4, 'UNIT', 'Ganti liner & kabel']],
            ],
            [
                'date' => '2026-11-10', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 5.5,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Karya Presisi Komponen', 'plate' => 'B 9741 HJK',
                'kategori' => ['SAMPLE_SUPPLIER'],
                'items' => [['Sample Bolt & Nut Flange M8 Reject', 50, 'PCS', 'Investigasi supplier']],
            ],
            [
                'date' => '2026-11-14', 'dept' => 'EG', 'status' => 'COMPLETED', 'lead_hours' => 15.2,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Toyota Motor Manufacturing', 'plate' => 'B 9890 TMT',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Bracket Pedal Assembly', 12, 'PCS', 'Engineering trial ECI']],
            ],
            [
                'date' => '2026-11-19', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 9.8,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Karya Logam Daur Ulang', 'plate' => 'T 9802 DA',
                'kategori' => ['DIBUANG'],
                'items' => [['Scrap Potongan Blanking Line 1', 1150, 'KG', 'Penimbangan gerbang 2']],
            ],
            [
                'date' => '2026-11-24', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 6.0,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Samator Indo Gas', 'plate' => 'T 8411 KB',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Tabung Gas Argon & CO2 Kosong', 16, 'UNIT', 'Refill rutin mingguan']],
            ],
            [
                'date' => '2026-11-28', 'dept' => 'QC', 'status' => 'REJECTED', 'lead_hours' => 2.0,
                'kepada_tipe' => 'LAINNYA', 'kepada' => 'PT. Lab Uji Material Mandiri', 'plate' => 'B 9123 KKL',
                'kategori' => ['LAIN_LAIN'], 'kategori_lain' => 'Uji Kekerasan Material Eksternal',
                'items' => [['Sample Plat Baja HRC 3.2mm', 4, 'PCS', 'Belum ada memo QA']],
                'reject_reason' => 'Wajib mencantumkan nomor permintaan pengujian dari QA Lab.',
            ],

            // --- DESEMBER 2026 (5) --- (plus 1 existing HR 001/HR/MAI/XII/2026 = 6 total)
            [
                'date' => '2026-12-01', 'dept' => 'PROD', 'status' => 'COMPLETED', 'lead_hours' => 4.5,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Prima Tooling Indonesia', 'plate' => 'T 9124 AB',
                'kategori' => ['DIPERBAIKI'],
                'items' => [['Die Trimming Upper Arm R/L', 2, 'SET', 'Repair insert trimming'], ['Coil Spring Die Heavy Duty', 6, 'PCS', 'Penggantian rutin']],
            ],
            [
                'date' => '2026-12-02', 'dept' => 'MTC', 'status' => 'COMPLETED', 'lead_hours' => 3.8,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Samator Indo Gas', 'plate' => 'T 8411 KB',
                'kategori' => ['TUKAR_GULING'],
                'items' => [['Tabung Gas Argon Kosong', 10, 'UNIT', 'Tukar guling dengan isi']],
            ],
            [
                'date' => '2026-12-02', 'dept' => 'QA', 'status' => 'COMPLETED', 'lead_hours' => 5.2,
                'kepada_tipe' => 'CUSTOMER', 'kepada' => 'PT. Astra Honda Motor', 'plate' => 'B 9455 FKA',
                'kategori' => ['SAMPLE_CUSTOMER'],
                'items' => [['Sample Bracket Rear Fender K3V', 18, 'PCS', 'Trial assembly Plant Sunter']],
            ],
            [
                'date' => '2026-12-03', 'dept' => 'HR', 'status' => 'COMPLETED', 'lead_hours' => 2.6,
                'kepada_tipe' => 'SUPPLIER', 'kepada' => 'PT. Mitra Scrap Industri', 'plate' => 'T 9540 DD',
                'kategori' => ['DIBUANG'],
                'items' => [['Limbah Karton & Plastik Kemasan', 240, 'KG', 'Area TPS Non-B3']],
            ],
            [
                'date' => '2026-12-04', 'dept' => 'PROD', 'status' => 'IN_PROGRESS', 'pending_step' => 3, 'lead_hours' => 0,
                'kepada_tipe' => 'VENDOR_REPAIR', 'kepada' => 'PT. Machining Presisi Jaya', 'plate' => 'B 9088 UTX',
                'kategori' => ['DIPERBAIKI', 'LAIN_LAIN'], 'kategori_lain' => 'Uji Kelurusan Pin Jig',
                'items' => [['Jig Checking Rear Frame Sub-Assy', 1, 'SET', 'Menunggu approval HR-GA sebelum keluar']],
            ],
        ];
    }
}
