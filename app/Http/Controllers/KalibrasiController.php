<?php

namespace App\Http\Controllers;

use App\Models\AlatUkur;
use App\Models\Kalibrasi;
use App\Models\KalibrasiReviewer;
use App\Models\User;
use App\Models\Vendor;
use App\Services\KalibrasiPdfService;
use App\Services\KalibrasiSigningService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RealRashid\SweetAlert\Facades\Alert;

class KalibrasiController extends Controller
{
    public function __construct(
        protected KalibrasiPdfService $pdfService,
        protected KalibrasiSigningService $signingService
    ) {}

    /* ------------------------------------------------------------------ */
    /*  1. TAB 1: DASHBOARD UTAMA - PERLU KALIBRASI                        */
    /* ------------------------------------------------------------------ */

    public function index(Request $request)
    {
        $today = Carbon::today()->format('Y-m-d');
        $in30Days = Carbon::today()->addDays(30)->format('Y-m-d');

        $eligibleBase = AlatUkur::query()
            ->whereNotIn('current_status', ['BROKEN', 'RETIRED', 'OUT_OF_PREMISE']);

        $query = (clone $eligibleBase)->with([
            'kalibrasiRecords' => fn ($q) => $q->where('status', 'PENDING_APPROVAL')->latest('id'),
        ]);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('asset_code', 'LIKE', "%{$search}%")
                  ->orWhere('name', 'LIKE', "%{$search}%")
                  ->orWhere('brand_model', 'LIKE', "%{$search}%")
                  ->orWhere('serial_number', 'LIKE', "%{$search}%")
                  ->orWhere('location', 'LIKE', "%{$search}%");
            });
        }

        if ($cat = $request->input('category')) {
            if (in_array($cat, ['KI', 'KE'], true)) {
                $query->where('category_type', $cat);
            }
        }

        if ($filterDue = $request->input('due_filter')) {
            if ($filterDue === 'overdue') {
                $query->where('next_calibration_date', '<', $today);
            } elseif ($filterDue === 'due_30') {
                $query->whereBetween('next_calibration_date', [$today, $in30Days]);
            } elseif ($filterDue === 'unscheduled') {
                $query->whereNull('next_calibration_date');
            } elseif ($filterDue === 'pending_approval') {
                $query->where('current_status', 'PENDING_APPROVAL');
            }
        } else {
            // Focus strictly on actionable items: unscheduled, overdue, due <= 30 days, or currently in approval
            $query->where(function ($q) use ($in30Days) {
                $q->whereNull('next_calibration_date')
                  ->orWhere('next_calibration_date', '<=', $in30Days)
                  ->orWhere('current_status', 'PENDING_APPROVAL');
            });
        }

        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        $tools = $query->orderByRaw('next_calibration_date IS NULL ASC, next_calibration_date ASC')
            ->paginate($perPage)
            ->withQueryString();

        $tabCounts = Kalibrasi::navigationTabCounts();
        $counts = [
            'total_all'        => AlatUkur::count(),
            'actionable'       => $tabCounts['actionable_due'],
            'overdue'          => (clone $eligibleBase)->where('next_calibration_date', '<', $today)->count(),
            'due_soon'         => (clone $eligibleBase)->whereBetween('next_calibration_date', [$today, $in30Days])->count(),
            'unscheduled'      => (clone $eligibleBase)->whereNull('next_calibration_date')->count(),
            'pending_return'   => $tabCounts['pending_return'],
            'pending_approval' => $tabCounts['pending_approval'],
        ];

        $vendors = Vendor::active()->calibrator()->orderBy('name')->get(['id', 'code', 'name']);

        return view('content.kalibrasi.index', compact('tools', 'counts', 'vendors'));
    }

    /* ------------------------------------------------------------------ */
    /*  2. KALIBRASI INTERNAL - FORM & SUBMIT                              */
    /* ------------------------------------------------------------------ */

    public function createInternal(AlatUkur $alatUkur)
    {
        $defaultCalDate = Carbon::today()->format('Y-m-d');
        $defaultNextDue = $alatUkur->calculateNextCalibrationDate(Carbon::today())->format('Y-m-d');

        $technician = Auth::user();
        $reviewers = $this->signingService->resolveReviewers();
        $checker = $reviewers['checker'];
        $approver = $reviewers['approver'];

        return view('content.kalibrasi.internal_form', compact(
            'alatUkur',
            'defaultCalDate',
            'defaultNextDue',
            'technician',
            'checker',
            'approver'
        ));
    }

    public function storeInternal(Request $request, AlatUkur $alatUkur)
    {
        $request->validate([
            'calibration_date' => 'required|date',
            'next_due_date'    => 'required|date|after:calibration_date',
            'conclusion'       => 'required|in:PASS,PASS_WITH_NOTE,FAIL',
            'temperature'      => 'nullable|numeric|between:10,40',
            'humidity'         => 'nullable|numeric|between:10,95',
            'calibrator_used'  => 'nullable|string|max:150',
            'attachment_pdf'   => 'required|file|mimes:pdf|max:15360',
        ]);

        $reviewers = $this->signingService->resolveReviewers();
        if (!$reviewers['checker'] || !$reviewers['approver']) {
            Alert::error('Konfigurasi Reviewer Belum Lengkap', 'PIC Checker / Approver Kalibrasi belum dikonfigurasi aktif oleh Admin.');
            return redirect()->back()->withInput();
        }

        try {
            $technician = Auth::user();

            $file = $request->file('attachment_pdf');
            $fileName = 'worksheets/' . time() . '_' . Str::slug($alatUkur->asset_code) . '.pdf';
            $attachmentPath = $file->storeAs('kalibrasi', $fileName, 'public');

            $certNumber = $this->pdfService->generateCertificateNumber('INTERNAL');

            $kalibrasi = Kalibrasi::create([
                'certificate_number' => $certNumber,
                'alat_ukur_id'       => $alatUkur->id,
                'calibration_type'   => 'INTERNAL',
                'calibration_date'   => $request->calibration_date,
                'next_due_date'      => $request->next_due_date,
                'conclusion'         => $request->conclusion,
                'technician_id'      => $technician->id,
                'checker_id'         => $reviewers['checker']->id,
                'approver_id'        => $reviewers['approver']->id,
                'temperature'        => $request->temperature ?: 20.0,
                'humidity'           => $request->humidity ?: 55.0,
                'calibrator_used'    => $request->calibrator_used ?: $alatUkur->calibrator_ref,
                'raw_attachment_pdf' => $attachmentPath,
                'status'             => 'PENDING_APPROVAL',
                'current_step'       => 1,
                'created_by'         => $technician->id,
            ]);

            $alatUkur->update([
                'current_status' => 'PENDING_APPROVAL',
            ]);

            $this->signingService->initializeSigners($kalibrasi, $technician);

            Alert::info('Silakan Tanda Tangani', "Draft {$certNumber} dibuat. Bubuhkan tanda tangan Anda pada Tahap 1 untuk melanjutkan ke Checker & Approver.");
            return redirect()->route('kalibrasi.preview', ['kalibrasi' => $kalibrasi->id, 'sign' => 1]);
        } catch (Exception $e) {
            Alert::error('Gagal', 'Terjadi kesalahan: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }
    }

    /* ------------------------------------------------------------------ */
    /*  3. KALIBRASI EKSTERNAL - OUT OF PREMISE & VERIFICATION FLOW        */
    /* ------------------------------------------------------------------ */

    public function markEksternal(Request $request, AlatUkur $alatUkur)
    {
        $alatUkur->update([
            'current_status' => 'OUT_OF_PREMISE',
        ]);

        Alert::success('Alat Ditandai Keluar', "Alat {$alatUkur->asset_code} telah berstatus Sedang Kalibrasi di luar pabrik.");
        return redirect()->route('kalibrasi.pending-return');
    }

    /* ------------------------------------------------------------------ */
    /*  4. TAB 2: PENDING RETURN (KALIBRASI EKSTERNAL)                     */
    /* ------------------------------------------------------------------ */

    public function pendingReturn(Request $request)
    {
        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }
        $tools = AlatUkur::outOfPremise()->orderBy('updated_at', 'desc')->paginate($perPage)->withQueryString();
        $vendors = Vendor::active()->calibrator()->orderBy('name')->get(['id', 'code', 'name']);

        return view('content.kalibrasi.pending_return', compact('tools', 'vendors'));
    }

    public function returnForm(AlatUkur $alatUkur)
    {
        $vendors = Vendor::active()->calibrator()->orderBy('name')->get(['id', 'code', 'name']);
        $defaultCalDate = Carbon::today()->format('Y-m-d');
        $defaultNextDue = $alatUkur->calculateNextCalibrationDate(Carbon::today())->format('Y-m-d');

        $technician = Auth::user();
        $reviewers = $this->signingService->resolveReviewers();
        $checker = $reviewers['checker'];
        $approver = $reviewers['approver'];

        return view('content.kalibrasi.return_form', compact(
            'alatUkur',
            'vendors',
            'defaultCalDate',
            'defaultNextDue',
            'technician',
            'checker',
            'approver'
        ));
    }

    public function storeReturn(Request $request, AlatUkur $alatUkur)
    {
        $request->validate([
            'certificate_number' => ['required', 'string', 'max:100', Rule::unique('t_kalibrasi', 'certificate_number')],
            'vendor_id'          => ['nullable', 'integer', Rule::exists('m_vendor', 'id')->where('is_calibrator', 1)],
            'vendor_name'        => 'nullable|string|max:200',
            'calibration_date'   => 'required|date',
            'next_due_date'      => 'required|date|after:calibration_date',
            'conclusion'         => 'required|in:PASS,PASS_WITH_NOTE,FAIL',
            'vendor_cert_pdf'    => 'required|file|mimes:pdf|max:15360',
        ], [
            'certificate_number.unique' => 'Nomor sertifikat vendor ini sudah pernah diinput.',
        ]);

        $reviewers = $this->signingService->resolveReviewers();
        if (!$reviewers['checker'] || !$reviewers['approver']) {
            Alert::error('Konfigurasi Reviewer Belum Lengkap', 'PIC Checker / Approver Kalibrasi belum dikonfigurasi aktif oleh Admin.');
            return redirect()->back()->withInput();
        }

        try {
            $user = Auth::user();

            $file = $request->file('vendor_cert_pdf');
            $fileName = 'vendor_certs/' . time() . '_' . Str::slug($alatUkur->asset_code) . '.pdf';
            $certPath = $file->storeAs('kalibrasi', $fileName, 'public');

            $vendorName = $request->vendor_name;
            if ($request->vendor_id) {
                $vendor = Vendor::find($request->vendor_id);
                if ($vendor) {
                    $vendorName = $vendor->name;
                }
            }

            // External calibration also requires 3-tier signing (Creator -> Checker -> Approver)
            $kalibrasi = Kalibrasi::create([
                'certificate_number' => trim($request->certificate_number),
                'alat_ukur_id'       => $alatUkur->id,
                'calibration_type'   => 'EKSTERNAL',
                'calibration_date'   => $request->calibration_date,
                'next_due_date'      => $request->next_due_date,
                'conclusion'         => $request->conclusion,
                'technician_id'      => $user->id,
                'checker_id'         => $reviewers['checker']->id,
                'approver_id'        => $reviewers['approver']->id,
                'vendor_id'          => $request->vendor_id,
                'vendor_name'        => $vendorName ?: 'Vendor Kalibrasi Eksternal',
                'raw_attachment_pdf' => $certPath,
                'status'             => 'PENDING_APPROVAL',
                'current_step'       => 1,
                'created_by'         => $user->id,
            ]);

            $alatUkur->update([
                'current_status' => 'PENDING_APPROVAL',
            ]);

            $this->signingService->initializeSigners($kalibrasi, $user);

            Alert::info('Silakan Tanda Tangani', "Sertifikat eksternal {$kalibrasi->certificate_number} diunggah. Silakan tanda tangan pada Tahap 1 untuk diteruskan ke Checker & Approver.");
            return redirect()->route('kalibrasi.preview', ['kalibrasi' => $kalibrasi->id, 'sign' => 1]);
        } catch (Exception $e) {
            Alert::error('Gagal', 'Terjadi kesalahan: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }
    }

    /* ------------------------------------------------------------------ */
    /*  5. TAB 3: ANTREAN APPROVAL & SIGNING                               */
    /* ------------------------------------------------------------------ */

    public function approvalQueue(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->hasRole('ADM');

        $query = Kalibrasi::pendingApproval()->with(['alatUkur', 'technician', 'checker', 'approver', 'signers']);

        if (!$isAdmin) {
            $query->where(function ($q) use ($user) {
                $q->whereHas('signers', fn ($sq) => $sq->where('user_id', $user->id))
                  ->orWhere('technician_id', $user->id)
                  ->orWhere('checker_id', $user->id)
                  ->orWhere('approver_id', $user->id);
            });
        }

        // Prioritize items currently waiting on the logged-in user's signature turn
        $query->orderByRaw(
            "CASE WHEN EXISTS (
                SELECT 1 FROM t_kalibrasi_signers s
                WHERE s.kalibrasi_id = t_kalibrasi.id AND s.user_id = ? AND s.status = 'PENDING'
            ) THEN 0 ELSE 1 END",
            [$user->id]
        )->orderBy('created_at', 'asc');

        $perPage = (int) $request->input('per_page', 20);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }
        $items = $query->paginate($perPage)->withQueryString();

        return view('content.kalibrasi.approval_queue', compact('items'));
    }

    /* ------------------------------------------------------------------ */
    /*  6. LIVE PREVIEW, MANUAL SIGN & REJECT                              */
    /* ------------------------------------------------------------------ */

    public function preview(Request $request, Kalibrasi $kalibrasi)
    {
        $kalibrasi->load([
            'alatUkur',
            'technician.employee.departements',
            'checker.employee.departements',
            'approver.employee.departements',
            'signers.user.employee.positions',
            'vendor',
        ]);

        if (!$kalibrasi->final_merged_pdf || !Storage::disk('public')->exists($kalibrasi->final_merged_pdf)) {
            $previewPath = $this->pdfService->generateMergedPdf($kalibrasi, $kalibrasi->status === 'COMPLETED');
            $kalibrasi->update(['final_merged_pdf' => $previewPath]);
        }

        $user = Auth::user();
        $canSign = $this->signingService->canSign($kalibrasi, $user);
        $canReject = $this->signingService->canReject($kalibrasi, $user);
        $currentSigner = $kalibrasi->currentSigner();
        $autoOpenSign = $canSign && $request->boolean('sign');

        $myProfile = $this->signingService->profile($user);
        $myStampUrl = $this->signingService->hasStampImage($user)
            ? asset('storage/signature/' . rawurlencode($myProfile['signature']))
            : null;

        return view('content.kalibrasi.preview', compact(
            'kalibrasi',
            'canSign',
            'canReject',
            'currentSigner',
            'autoOpenSign',
            'myProfile',
            'myStampUrl'
        ));
    }

    public function approve(Request $request, Kalibrasi $kalibrasi)
    {
        $data = $request->validate([
            'sign_mode'       => ['required', Rule::in(['pad', 'profile'])],
            'signature_pad'   => ['nullable', 'required_if:sign_mode,pad', 'string', 'max:1400000'],
            'save_to_profile' => ['nullable', 'boolean'],
            'confirm'         => ['accepted'],
        ], [
            'signature_pad.required_if' => 'Silakan gambar tanda tangan Anda terlebih dahulu.',
            'confirm.accepted'          => 'Centang pernyataan konfirmasi sebelum menandatangani.',
        ]);

        $isPad = $data['sign_mode'] === 'pad';
        $padDataUrl = $isPad ? $data['signature_pad'] : null;
        $saveToProfile = $isPad && $request->boolean('save_to_profile');

        try {
            $updated = $this->signingService->signStep($kalibrasi, Auth::user(), $padDataUrl, $saveToProfile);

            if ($updated->status === 'COMPLETED') {
                Alert::success('Kalibrasi Selesai (Sah)', "Seluruh tanda tangan (3/3) lengkap untuk {$updated->certificate_number}. Alat ukur aktif kembali.");
            } else {
                $next = $updated->currentSigner();
                $nextDesc = $next ? "{$next->slot_label} ({$next->signer_name})" : 'tahap berikutnya';
                Alert::success('Tanda Tangan Tersimpan', "Dokumen telah ditandatangani dan diteruskan ke {$nextDesc}.");
            }

            return redirect()->route('kalibrasi.preview', $updated->id);
        } catch (Exception $e) {
            Alert::error('Gagal Menandatangani', $e->getMessage());
            return redirect()->back();
        }
    }

    public function reject(Request $request, Kalibrasi $kalibrasi)
    {
        $request->validate([
            'rejection_note' => 'required|string|max:500',
        ]);

        try {
            $this->signingService->rejectStep($kalibrasi, Auth::user(), $request->rejection_note);

            Alert::warning('Dokumen Ditolak', 'Pengajuan kalibrasi telah ditolak.');
            return redirect()->route('kalibrasi.approval-queue');
        } catch (Exception $e) {
            Alert::error('Gagal', $e->getMessage());
            return redirect()->back();
        }
    }

    /* ------------------------------------------------------------------ */
    /*  7. PENGATURAN REVIEWER KALIBRASI (ADMIN ONLY)                      */
    /* ------------------------------------------------------------------ */

    public function reviewers()
    {
        abort_unless(Auth::user()?->hasRole('ADM'), 403, 'Hanya Admin yang dapat mengakses pengaturan Reviewer Kalibrasi.');

        $checkerRow = KalibrasiReviewer::with('user')->where('step_order', KalibrasiReviewer::STEP_CHECKER)->first();
        $approverRow = KalibrasiReviewer::with('user')->where('step_order', KalibrasiReviewer::STEP_APPROVER)->first();

        $users = User::query()
            ->where('is_active', 1)
            ->with(['employee.positions', 'employee.departements'])
            ->orderBy('name')
            ->get();

        $openPendingCount = Kalibrasi::pendingApproval()->count();

        return view('content.kalibrasi.reviewers', compact(
            'checkerRow',
            'approverRow',
            'users',
            'openPendingCount'
        ));
    }

    public function updateReviewers(Request $request)
    {
        abort_unless(Auth::user()?->hasRole('ADM'), 403, 'Hanya Admin yang dapat mengubah Reviewer Kalibrasi.');

        $validated = $request->validate([
            'checker_user_id'    => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', 1)],
            'approver_user_id'   => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', 1), 'different:checker_user_id'],
            'apply_to_open_docs' => ['nullable', 'boolean'],
        ], [
            'checker_user_id.required'   => 'PIC Checker (Tahap 2) wajib dipilih.',
            'approver_user_id.required'  => 'PIC Approver (Tahap 3) wajib dipilih.',
            'approver_user_id.different' => 'PIC Checker dan PIC Approver harus user yang berbeda.',
        ]);

        $this->signingService->updateConfiguredReviewers(
            (int) $validated['checker_user_id'],
            (int) $validated['approver_user_id'],
            Auth::user(),
            $request->boolean('apply_to_open_docs', true)
        );

        Alert::success('Berhasil', 'Konfigurasi Reviewer Kalibrasi (Checker & Approver) berhasil diperbarui.');
        return redirect()->route('kalibrasi.reviewers');
    }

    /* ------------------------------------------------------------------ */
    /*  8. TAB 4: ARSIP SAH & RIWAYAT DOKUMEN                              */
    /* ------------------------------------------------------------------ */

    public function archive(Request $request)
    {
        $query = Kalibrasi::completed()->with(['alatUkur', 'technician', 'checker', 'approver', 'vendor']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('certificate_number', 'LIKE', "%{$search}%")
                  ->orWhere('vendor_name', 'LIKE', "%{$search}%")
                  ->orWhereHas('alatUkur', function ($aq) use ($search) {
                      $aq->where('asset_code', 'LIKE', "%{$search}%")
                        ->orWhere('name', 'LIKE', "%{$search}%");
                  });
            });
        }

        if ($type = $request->input('type')) {
            if (in_array($type, ['INTERNAL', 'EKSTERNAL'], true)) {
                $query->where('calibration_type', $type);
            }
        }

        $perPage = (int) $request->input('per_page', 20);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }
        $records = $query->orderBy('calibration_date', 'desc')->paginate($perPage)->withQueryString();

        return view('content.kalibrasi.archive', compact('records'));
    }

    public function downloadPdf(Kalibrasi $kalibrasi)
    {
        $relPath = $kalibrasi->final_merged_pdf ?: $kalibrasi->raw_attachment_pdf;
        if (!$relPath || !Storage::disk('public')->exists($relPath)) {
            abort(404, 'File PDF sertifikat tidak ditemukan.');
        }

        $fullPath = Storage::disk('public')->path($relPath);
        $fileName = Str::slug($kalibrasi->certificate_number) . '.pdf';

        return response()->file($fullPath, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $fileName . '"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }
}
