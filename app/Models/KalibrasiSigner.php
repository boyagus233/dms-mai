<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KalibrasiSigner extends Model
{
    public const STATUS_WAITING = 'WAITING';
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_SIGNED = 'SIGNED';
    public const STATUS_REJECTED = 'REJECTED';

    public const STAMP_PAD = 'PAD';
    public const STAMP_IMAGE = 'IMAGE';
    public const STAMP_QR = 'QR';

    public const SLOT_CREATOR = 'CREATOR';
    public const SLOT_CHECKER = 'CHECKER';
    public const SLOT_APPROVER = 'APPROVER';

    protected $table = 't_kalibrasi_signers';

    protected $fillable = [
        'kalibrasi_id',
        'step',
        'slot',
        'slot_label',
        'user_id',
        'signer_name',
        'signer_position',
        'signer_nik',
        'status',
        'stamp_type',
        'stamp_path',
        'signed_at',
        'note',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'step'      => 'integer',
        'signed_at' => 'datetime',
    ];

    public function kalibrasi(): BelongsTo
    {
        return $this->belongsTo(Kalibrasi::class, 'kalibrasi_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isSigned(): bool
    {
        return $this->status === self::STATUS_SIGNED;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function statusBadge(): array
    {
        return match ($this->status) {
            self::STATUS_SIGNED   => ['label' => 'Signed', 'cls' => 'bg-success text-white'],
            self::STATUS_PENDING  => ['label' => 'Giliran TTD', 'cls' => 'bg-warning text-dark'],
            self::STATUS_REJECTED => ['label' => 'Ditolak', 'cls' => 'bg-danger text-white'],
            default               => ['label' => 'Menunggu', 'cls' => 'bg-label-secondary'],
        };
    }

    public function qrPayload(Kalibrasi $kalibrasi): string
    {
        return implode(' | ', [
            'MAI-QMS KALIBRASI',
            'Cert: ' . $kalibrasi->certificate_number,
            'Tool: ' . ($kalibrasi->alatUkur?->asset_code ?? '-'),
            'Role: ' . $this->slot_label,
            'Signer: ' . $this->signer_name . ($this->signer_nik ? " ({$this->signer_nik})" : ''),
            'Signed: ' . ($this->signed_at?->format('Y-m-d H:i:s') ?? '-'),
        ]);
    }
}
