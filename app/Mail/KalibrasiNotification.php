<?php

namespace App\Mail;

use App\Models\Kalibrasi;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class KalibrasiNotification extends Mailable
{
    use Queueable, SerializesModels;

    public const TYPE_SIGN_REQUEST = 'SIGN_REQUEST';
    public const TYPE_COMPLETED = 'COMPLETED';
    public const TYPE_REJECTED = 'REJECTED';

    public function __construct(
        public string $type,
        public Kalibrasi $kalibrasi,
        public string $recipientName,
        public string $documentLink,
        public ?string $slotLabel = null,
        public ?int $step = null,
        public ?string $actorName = null,
        public ?string $reason = null,
    ) {}

    public function build()
    {
        $certNo = $this->kalibrasi->certificate_number;
        $toolCode = $this->kalibrasi->alatUkur?->asset_code ?? '-';
        $testMode = !empty(config('mail.test_to'));
        $testPrefix = $testMode ? "[TEST -> {$this->recipientName}] " : '';

        $subject = match ($this->type) {
            self::TYPE_SIGN_REQUEST => "{$testPrefix}[Kalibrasi] Permintaan Tanda Tangan Tahap {$this->step}/3 ({$this->slotLabel}) - {$toolCode} ({$certNo})",
            self::TYPE_COMPLETED    => "{$testPrefix}[Kalibrasi] Selesai & Sah - {$toolCode} ({$certNo})",
            self::TYPE_REJECTED     => "{$testPrefix}[Kalibrasi] Ditolak - {$toolCode} ({$certNo})",
            default                 => "{$testPrefix}[Kalibrasi] {$toolCode} ({$certNo})",
        };

        return $this->subject($subject)->markdown('emails.kalibrasi', [
            'type'          => $this->type,
            'kalibrasi'     => $this->kalibrasi,
            'recipientName' => $this->recipientName,
            'documentLink'  => $this->documentLink,
            'slotLabel'     => $this->slotLabel,
            'step'          => $this->step,
            'actorName'     => $this->actorName,
            'reason'        => $this->reason,
            'testMode'      => $testMode,
        ]);
    }
}
