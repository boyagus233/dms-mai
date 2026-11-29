<?php

namespace App\Services;

use App\Mail\KalibrasiNotification;
use App\Models\Kalibrasi;
use App\Models\KalibrasiReviewer;
use App\Models\KalibrasiSigner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class KalibrasiSigningService
{
    private const STAMP_DIR = 'kalibrasi/stamps';

    public function __construct(
        protected KalibrasiPdfService $pdfService
    ) {}

    /**
     * Resolve currently configured active reviewers (Checker & Approver).
     *
     * @return array{checker:?User, approver:?User}
     */
    public function resolveReviewers(): array
    {
        return KalibrasiReviewer::resolveActiveReviewers();
    }

    /**
     * Initialize 3-step sequential signers (Creator -> Checker -> Approver)
     * without auto-signing step 1.
     */
    public function initializeSigners(Kalibrasi $kalibrasi, User $creator): Kalibrasi
    {
        $reviewers = $this->resolveReviewers();
        $checker = $reviewers['checker'];
        $approver = $reviewers['approver'];

        if (!$checker || !$approver) {
            throw ValidationException::withMessages([
                'kalibrasi' => 'PIC Checker / Approver Kalibrasi belum dikonfigurasi aktif. Hubungi Admin untuk mengatur Reviewer Kalibrasi.',
            ]);
        }

        $result = DB::transaction(function () use ($kalibrasi, $creator, $checker, $approver) {
            $kalibrasi->update([
                'technician_id' => $creator->id,
                'checker_id'    => $checker->id,
                'approver_id'   => $approver->id,
                'status'        => 'PENDING_APPROVAL',
                'current_step'  => 1,
            ]);

            $kalibrasi->signers()->delete();

            $slots = [
                [
                    'step'       => 1,
                    'slot'       => KalibrasiSigner::SLOT_CREATOR,
                    'slot_label' => 'Dibuat / Dikalibrasi Oleh',
                    'user'       => $creator,
                    'status'     => KalibrasiSigner::STATUS_PENDING,
                ],
                [
                    'step'       => 2,
                    'slot'       => KalibrasiSigner::SLOT_CHECKER,
                    'slot_label' => 'Diperiksa Oleh (Checker)',
                    'user'       => $checker,
                    'status'     => KalibrasiSigner::STATUS_WAITING,
                ],
                [
                    'step'       => 3,
                    'slot'       => KalibrasiSigner::SLOT_APPROVER,
                    'slot_label' => 'Disetujui Oleh (Approver)',
                    'user'       => $approver,
                    'status'     => KalibrasiSigner::STATUS_WAITING,
                ],
            ];

            foreach ($slots as $item) {
                $profile = $this->profile($item['user']);
                $kalibrasi->signers()->create([
                    'step'            => $item['step'],
                    'slot'            => $item['slot'],
                    'slot_label'      => $item['slot_label'],
                    'user_id'         => $item['user']->id,
                    'signer_name'     => $profile['name'],
                    'signer_position' => $profile['position'],
                    'signer_nik'      => $profile['nik'],
                    'status'          => $item['status'],
                ]);
            }

            $kalibrasi->load('signers');

            $previewPath = $this->pdfService->generateMergedPdf($kalibrasi, false);
            $kalibrasi->update(['final_merged_pdf' => $previewPath]);

            return $kalibrasi->fresh(['signers.user.employee', 'alatUkur', 'technician', 'checker', 'approver']);
        });

        $this->notifySigner($result, $result->signerForStep(1));

        return $result;
    }

    public function canSign(Kalibrasi $kalibrasi, ?User $user): bool
    {
        if (!$user || $kalibrasi->status !== 'PENDING_APPROVAL') {
            return false;
        }
        $current = $kalibrasi->currentSigner();

        return $current !== null
            && $current->isPending()
            && (int) $current->user_id === (int) $user->id;
    }

    public function canReject(Kalibrasi $kalibrasi, ?User $user): bool
    {
        if (!$this->canSign($kalibrasi, $user)) {
            return false;
        }
        $current = $kalibrasi->currentSigner();

        return $current !== null && (int) $current->step >= 2;
    }

    /**
     * Sign the active step cleanly (manual canvas pad or profile stamp/QR) and advance workflow.
     */
    public function signStep(Kalibrasi $kalibrasi, User $user, ?string $padDataUrl = null, bool $saveToProfile = false): Kalibrasi
    {
        $completed = false;
        $nextStep = null;

        $result = DB::transaction(function () use ($kalibrasi, $user, $padDataUrl, $saveToProfile, &$completed, &$nextStep) {
            /** @var Kalibrasi $locked */
            $locked = Kalibrasi::whereKey($kalibrasi->id)->lockForUpdate()->firstOrFail();
            $this->ensure($locked->status === 'PENDING_APPROVAL', 'Dokumen kalibrasi tidak dalam status menunggu tanda tangan.');

            /** @var ?KalibrasiSigner $signer */
            $signer = $locked->signers()->where('status', KalibrasiSigner::STATUS_PENDING)->lockForUpdate()->first();
            $this->ensure(
                $signer !== null && (int) $signer->user_id === (int) $user->id,
                'Saat ini bukan giliran Anda untuk menandatangani dokumen kalibrasi ini.'
            );

            $profile = $this->profile($user);
            [$stampType, $stampPath] = $this->snapshotStamp($locked, $signer, $profile, $padDataUrl);

            if ($saveToProfile && $stampType === KalibrasiSigner::STAMP_PAD && $stampPath) {
                $this->saveSignatureToProfile($user, Storage::disk('local')->get($stampPath));
            }

            $request = request();
            $signer->update([
                'status'          => KalibrasiSigner::STATUS_SIGNED,
                'signer_name'     => $profile['name'],
                'signer_position' => $profile['position'],
                'signer_nik'      => $profile['nik'],
                'stamp_type'      => $stampType,
                'stamp_path'      => $stampPath,
                'signed_at'       => now(),
                'ip_address'      => $request?->ip(),
                'user_agent'      => Str::limit((string) $request?->userAgent(), 495),
            ]);

            if ((int) $signer->step === 2) {
                $locked->checked_at = now();
            }

            $next = $locked->signers()
                ->where('step', '>', $signer->step)
                ->orderBy('step')
                ->lockForUpdate()
                ->first();

            if ($next) {
                $next->update(['status' => KalibrasiSigner::STATUS_PENDING]);
                $locked->current_step = $next->step;
                $locked->updated_by = $user->id;
                $locked->save();

                $locked->load(['signers', 'alatUkur', 'technician', 'checker', 'approver', 'vendor']);
                $draftPath = $this->pdfService->generateMergedPdf($locked, false);
                $locked->update(['final_merged_pdf' => $draftPath]);
                $nextStep = (int) $next->step;
            } else {
                $locked->status = 'COMPLETED';
                $locked->current_step = 0;
                $locked->approved_at = now();
                $locked->approver_id = $user->id;
                $locked->updated_by = $user->id;
                $locked->save();

                $locked->load(['signers', 'alatUkur', 'technician', 'checker', 'approver', 'vendor']);
                $finalPath = $this->pdfService->generateMergedPdf($locked, true);
                $locked->update(['final_merged_pdf' => $finalPath]);

                $locked->alatUkur?->update([
                    'current_status'        => 'ACTIVE',
                    'last_calibration_date' => $locked->calibration_date,
                    'next_calibration_date' => $locked->next_due_date,
                ]);
                $completed = true;
            }

            return $locked->fresh(['signers.user.employee', 'alatUkur', 'technician', 'checker', 'approver', 'vendor']);
        });

        if ($nextStep) {
            $this->notifySigner($result, $result->signerForStep($nextStep));
        } elseif ($completed) {
            $this->notifyCompleted($result);
        }

        return $result;
    }

    /**
     * Reject (or cancel at step 2/3) the calibration record and restore tool status cleanly.
     */
    public function rejectStep(Kalibrasi $kalibrasi, User $user, string $reason): Kalibrasi
    {
        $result = DB::transaction(function () use ($kalibrasi, $user, $reason) {
            /** @var Kalibrasi $locked */
            $locked = Kalibrasi::whereKey($kalibrasi->id)->lockForUpdate()->firstOrFail();
            $this->ensure($locked->status === 'PENDING_APPROVAL', 'Dokumen kalibrasi tidak sedang dalam proses persetujuan.');

            /** @var ?KalibrasiSigner $signer */
            $signer = $locked->signers()->where('status', KalibrasiSigner::STATUS_PENDING)->lockForUpdate()->first();
            $this->ensure(
                $signer !== null && (int) $signer->user_id === (int) $user->id,
                'Anda tidak memiliki akses menolak pada tahap ini.'
            );

            $profile = $this->profile($user);
            $request = request();
            $signer->update([
                'signer_name'     => $profile['name'],
                'signer_position' => $profile['position'],
                'signer_nik'      => $profile['nik'],
                'status'          => KalibrasiSigner::STATUS_REJECTED,
                'signed_at'       => now(),
                'note'            => $reason,
                'ip_address'      => $request?->ip(),
                'user_agent'      => Str::limit((string) $request?->userAgent(), 495),
            ]);

            $locked->update([
                'status'         => 'REJECTED',
                'current_step'   => 0,
                'rejection_note' => $reason,
                'updated_by'     => $user->id,
            ]);

            $locked->load(['signers', 'alatUkur', 'technician', 'checker', 'approver', 'vendor']);
            $rejectedPdf = $this->pdfService->generateMergedPdf($locked, false);
            $locked->update(['final_merged_pdf' => $rejectedPdf]);

            // Return External calibration back to Pending Return so corrected certificate can be re-uploaded cleanly.
            $nextToolStatus = $locked->calibration_type === 'EKSTERNAL' ? 'OUT_OF_PREMISE' : 'ACTIVE';
            $locked->alatUkur?->update([
                'current_status' => $nextToolStatus,
            ]);

            return $locked->fresh(['signers.user.employee', 'alatUkur', 'technician.employee']);
        });

        $this->notifyRejected($result, $user, $reason);

        return $result;
    }

    /**
     * Admin-only update for configured Calibration Checker (Step 2) and Approver (Step 3).
     */
    public function updateConfiguredReviewers(int $checkerUserId, int $approverUserId, User $admin, bool $applyToOpenDocs = true): void
    {
        $reassignedPending = [];

        DB::transaction(function () use ($checkerUserId, $approverUserId, $admin, $applyToOpenDocs, &$reassignedPending) {
            $checkerUser = User::with('employee.positions')->findOrFail($checkerUserId);
            $approverUser = User::with('employee.positions')->findOrFail($approverUserId);

            KalibrasiReviewer::updateOrCreate(
                ['step_order' => KalibrasiReviewer::STEP_CHECKER],
                [
                    'role_key'   => 'checker',
                    'role_label' => 'Diperiksa Oleh (Checker)',
                    'user_id'    => $checkerUser->id,
                    'updated_by' => $admin->id,
                ]
            );

            KalibrasiReviewer::updateOrCreate(
                ['step_order' => KalibrasiReviewer::STEP_APPROVER],
                [
                    'role_key'   => 'approver',
                    'role_label' => 'Disetujui Oleh (Approver)',
                    'user_id'    => $approverUser->id,
                    'updated_by' => $admin->id,
                ]
            );

            if ($applyToOpenDocs) {
                $reassignedPending = array_merge(
                    $this->retargetOpenSignerStep(2, $checkerUser, 'checker_id'),
                    $this->retargetOpenSignerStep(3, $approverUser, 'approver_id')
                );
            }
        });

        foreach ($reassignedPending as $signerRow) {
            $signerRow->loadMissing(['kalibrasi.alatUkur', 'user.employee']);
            if ($signerRow->kalibrasi) {
                $this->notifySigner($signerRow->kalibrasi, $signerRow);
            }
        }
    }

    /**
     * @return array<int, KalibrasiSigner> Newly reassigned currently-PENDING signers
     */
    protected function retargetOpenSignerStep(int $step, User $newUser, string $kalibrasiColumn): array
    {
        $profile = $this->profile($newUser);
        $reassignedPending = [];

        $openSigners = KalibrasiSigner::query()
            ->with('kalibrasi')
            ->where('step', $step)
            ->whereIn('status', [KalibrasiSigner::STATUS_WAITING, KalibrasiSigner::STATUS_PENDING])
            ->whereHas('kalibrasi', fn ($q) => $q->where('status', 'PENDING_APPROVAL'))
            ->get();

        foreach ($openSigners as $signerRow) {
            $wasChanged = (int) $signerRow->user_id !== (int) $newUser->id;

            $signerRow->update([
                'user_id'         => $newUser->id,
                'signer_name'     => $profile['name'],
                'signer_position' => $profile['position'],
                'signer_nik'      => $profile['nik'],
            ]);

            if ($signerRow->kalibrasi) {
                $signerRow->kalibrasi->update([$kalibrasiColumn => $newUser->id]);
            }

            if ($wasChanged && $signerRow->isPending()) {
                $reassignedPending[] = $signerRow->fresh();
            }
        }

        return $reassignedPending;
    }

    protected function notifySigner(Kalibrasi $kalibrasi, ?KalibrasiSigner $signer): void
    {
        if (!$signer) {
            return;
        }

        $signer->loadMissing('user.employee');
        $kalibrasi->loadMissing('alatUkur');

        $link = route('kalibrasi.preview', ['kalibrasi' => $kalibrasi->id, 'sign' => 1]);
        $this->dispatchMail(
            $signer->user,
            $signer->signer_name,
            new KalibrasiNotification(
                KalibrasiNotification::TYPE_SIGN_REQUEST,
                $kalibrasi,
                $signer->signer_name,
                $link,
                $signer->slot_label,
                (int) $signer->step
            )
        );
    }

    protected function notifyCompleted(Kalibrasi $kalibrasi): void
    {
        $kalibrasi->loadMissing(['signers.user.employee', 'alatUkur']);
        $link = route('kalibrasi.preview', $kalibrasi->id);

        foreach ($kalibrasi->signers->unique('user_id') as $signer) {
            $this->dispatchMail(
                $signer->user,
                $signer->signer_name,
                new KalibrasiNotification(
                    KalibrasiNotification::TYPE_COMPLETED,
                    $kalibrasi,
                    $signer->signer_name,
                    $link
                )
            );
        }
    }

    protected function notifyRejected(Kalibrasi $kalibrasi, User $actor, string $reason): void
    {
        $kalibrasi->loadMissing(['technician.employee', 'alatUkur']);
        $creator = $kalibrasi->technician;
        $creatorName = $creator?->employee?->name ?: ($creator?->name ?: 'Pembuat');
        $actorName = $this->profile($actor)['name'];
        $link = route('kalibrasi.preview', $kalibrasi->id);

        $this->dispatchMail(
            $creator,
            $creatorName,
            new KalibrasiNotification(
                KalibrasiNotification::TYPE_REJECTED,
                $kalibrasi,
                $creatorName,
                $link,
                null,
                null,
                $actorName,
                $reason
            )
        );
    }

    protected function dispatchMail(?User $recipient, string $recipientName, KalibrasiNotification $mailable): void
    {
        $realEmail = $recipient?->email ?: $recipient?->employee?->email;
        $testTo = trim((string) config('mail.test_to'));
        $target = $realEmail ?: ($testTo ?: null);

        if (!$target) {
            return;
        }

        try {
            Mail::to($target)->send($mailable);
        } catch (Throwable $e) {
            Log::warning('Kalibrasi: gagal mengirim email notifikasi', [
                'target'    => $target,
                'recipient' => $recipientName,
                'error'     => Str::limit($e->getMessage(), 250),
            ]);
        }
    }

    public function profile(User $user): array
    {
        $user->loadMissing(['employee.positions', 'employee.departements']);
        $employee = $user->employee;

        return [
            'employee_id' => $employee?->id,
            'name'        => $employee?->name ?: $user->name,
            'nik'         => $employee?->nik ?: $user->user_name,
            'position'    => $employee?->positions?->name,
            'departement' => $employee?->departements?->name,
            'signature'   => $employee?->signature ?: $user->signature,
        ];
    }

    public function hasStampImage(User $user): bool
    {
        $file = $this->profile($user)['signature'];
        return $file && Storage::disk('public')->exists('signature/' . $file);
    }

    public function stampAbsolutePath(KalibrasiSigner $signer): ?string
    {
        if (!$signer->stamp_path || !Storage::disk('local')->exists($signer->stamp_path)) {
            return null;
        }
        return Storage::disk('local')->path($signer->stamp_path);
    }

    private function snapshotStamp(Kalibrasi $kalibrasi, KalibrasiSigner $signer, array $profile, ?string $padDataUrl): array
    {
        $dir = self::STAMP_DIR . '/' . $kalibrasi->id;
        $base = 'step' . $signer->step . '_' . now()->format('YmdHis');

        if ($padDataUrl) {
            $binary = $this->decodePngDataUrl($padDataUrl);
            $path = "{$dir}/{$base}_pad.png";
            Storage::disk('local')->put($path, $binary);
            return [KalibrasiSigner::STAMP_PAD, $path];
        }

        $file = $profile['signature'];
        if ($file && Storage::disk('public')->exists('signature/' . $file)) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION)) ?: 'png';
            $path = "{$dir}/{$base}.{$ext}";
            Storage::disk('local')->put($path, Storage::disk('public')->get('signature/' . $file));
            return [KalibrasiSigner::STAMP_IMAGE, $path];
        }

        return [KalibrasiSigner::STAMP_QR, null];
    }

    private function saveSignatureToProfile(User $user, string $pngBinary): void
    {
        $filename = time() . '_' . Str::random(12) . '.png';
        Storage::disk('public')->put('signature/' . $filename, $pngBinary);

        $user->signature = $filename;
        $user->save();

        if ($user->employee) {
            $user->employee->signature = $filename;
            $user->employee->save();
        }
    }

    private function decodePngDataUrl(string $dataUrl): string
    {
        $this->ensure(str_starts_with($dataUrl, 'data:image/png;base64,'), 'Format tanda tangan tidak valid.');
        $binary = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        $this->ensure($binary !== false && strlen($binary) < 1024 * 1024, 'Ukuran tanda tangan tidak valid.');
        $info = @getimagesizefromstring($binary);
        $this->ensure($info !== false && $info[2] === IMAGETYPE_PNG, 'File tanda tangan bukan PNG.');
        return $binary;
    }

    private function ensure(bool $condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['kalibrasi' => $message]);
        }
    }
}
