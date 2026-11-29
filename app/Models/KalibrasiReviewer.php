<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KalibrasiReviewer extends Model
{
    public const STEP_CHECKER = 2;
    public const STEP_APPROVER = 3;

    protected $table = 'm_kalibrasi_reviewers';

    protected $fillable = [
        'step_order',
        'role_key',
        'role_label',
        'user_id',
        'updated_by',
    ];

    protected $casts = [
        'step_order' => 'integer',
        'user_id'    => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Resolve configured active checker (step 2) and approver (step 3) users.
     *
     * @return array{checker:?User, approver:?User}
     */
    public static function resolveActiveReviewers(): array
    {
        $rows = static::with(['user.employee.positions', 'user.employee.departements'])
            ->whereIn('step_order', [self::STEP_CHECKER, self::STEP_APPROVER])
            ->get()
            ->keyBy('step_order');

        $pick = function (int $step) use ($rows): ?User {
            $user = $rows->get($step)?->user;
            return ($user && (int) $user->is_active === 1) ? $user : null;
        };

        return [
            'checker'  => $pick(self::STEP_CHECKER),
            'approver' => $pick(self::STEP_APPROVER),
        ];
    }
}
