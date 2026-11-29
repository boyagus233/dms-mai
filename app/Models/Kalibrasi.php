<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Kalibrasi extends Model
{
    use HasFactory;

    protected $table = 't_kalibrasi';

    protected $fillable = [
        'certificate_number',
        'alat_ukur_id',
        'calibration_type',
        'calibration_date',
        'next_due_date',
        'conclusion',
        'technician_id',
        'checker_id',
        'approver_id',
        'vendor_id',
        'vendor_name',
        'temperature',
        'humidity',
        'calibrator_used',
        'raw_attachment_pdf',
        'final_merged_pdf',
        'status',
        'current_step',
        'rejection_note',
        'checked_at',
        'approved_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'calibration_date' => 'date',
        'next_due_date'    => 'date',
        'checked_at'       => 'datetime',
        'approved_at'      => 'datetime',
        'current_step'     => 'integer',
        'temperature'      => 'decimal:2',
        'humidity'         => 'decimal:2',
    ];

    /* ------------------------------------------------------------------ */
    /*  Scopes                                                             */
    /* ------------------------------------------------------------------ */

    public function scopePendingApproval($query)
    {
        return $query->where('status', 'PENDING_APPROVAL');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'COMPLETED');
    }

    /* ------------------------------------------------------------------ */
    /*  Accessors                                                          */
    /* ------------------------------------------------------------------ */

    public function getConclusionBadgeAttribute(): array
    {
        return match ($this->conclusion) {
            'PASS'           => ['label' => 'Laik Pakai (Pass)', 'cls' => 'bg-success text-white'],
            'PASS_WITH_NOTE' => ['label' => 'Laik dengan Catatan', 'cls' => 'bg-warning text-dark'],
            'FAIL'           => ['label' => 'Tidak Laik (Fail)', 'cls' => 'bg-danger text-white'],
            default          => ['label' => $this->conclusion ?? '-', 'cls' => 'bg-secondary text-white'],
        };
    }

    public function getStatusBadgeAttribute(): array
    {
        if ($this->status === 'PENDING_APPROVAL') {
            $stepText = match ((int) $this->current_step) {
                1       => 'Step 1/3: TTD Pembuat',
                2       => 'Step 2/3: Review Checker',
                3       => 'Step 3/3: Approval Akhir',
                default => 'Menunggu Approval',
            };
            return ['label' => $stepText, 'cls' => 'bg-warning text-dark'];
        }

        return match ($this->status) {
            'COMPLETED'        => ['label' => 'Selesai (Sah)', 'cls' => 'bg-success text-white'],
            'REJECTED'         => ['label' => 'Ditolak', 'cls' => 'bg-danger text-white'],
            default            => ['label' => 'Draft', 'cls' => 'bg-secondary text-white'],
        };
    }

    /* ------------------------------------------------------------------ */
    /*  Relationships                                                      */
    /* ------------------------------------------------------------------ */

    public function alatUkur(): BelongsTo
    {
        return $this->belongsTo(AlatUkur::class, 'alat_ukur_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checker_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function signers()
    {
        return $this->hasMany(KalibrasiSigner::class, 'kalibrasi_id')->orderBy('step');
    }

    public function signerForStep(int $step): ?KalibrasiSigner
    {
        return $this->signers->firstWhere('step', $step);
    }

    public function currentSigner(): ?KalibrasiSigner
    {
        return $this->signers->firstWhere('status', KalibrasiSigner::STATUS_PENDING)
            ?: ($this->current_step ? $this->signerForStep((int) $this->current_step) : null);
    }

    /**
     * Shared badge counters for Calibration top navigation tabs.
     *
     * @return array{actionable_due:int, pending_return:int, pending_approval:int}
     */
    public static function navigationTabCounts(): array
    {
        $in30Days = Carbon::today()->addDays(30)->format('Y-m-d');

        return [
            'actionable_due' => AlatUkur::query()
                ->whereNotIn('current_status', ['BROKEN', 'RETIRED', 'OUT_OF_PREMISE'])
                ->where(function ($q) use ($in30Days) {
                    $q->whereNull('next_calibration_date')
                      ->orWhere('next_calibration_date', '<=', $in30Days)
                      ->orWhere('current_status', 'PENDING_APPROVAL');
                })
                ->count(),
            'pending_return'   => AlatUkur::where('current_status', 'OUT_OF_PREMISE')->count(),
            'pending_approval' => self::where('status', 'PENDING_APPROVAL')->count(),
        ];
    }
}
