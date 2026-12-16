<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\Money;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'opening_cash_paisa',
        'counted_cash_paisa',
        'note',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'opening_cash_paisa' => 'integer',
            'expected_cash_paisa' => 'integer',
            'counted_cash_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $shift): void {
            if ($shift->getRawOriginal('closed_at') !== null) {
                throw new LogicException('Closed shifts are immutable.');
            }

            if ($shift->isDirty(['id', 'tenant_id', 'branch_id', 'user_id', 'opened_at', 'opening_cash_paisa'])) {
                throw new LogicException('Core shift fields are immutable.');
            }

            if ($shift->closed_at === null) {
                throw new LogicException('Open shifts can only be updated to close.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Shifts cannot be deleted.');
        });
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function variancePaisa(): ?int
    {
        if ($this->isOpen() || $this->counted_cash_paisa === null || $this->expected_cash_paisa === null) {
            return null;
        }

        return Money::subtractPaisa($this->counted_cash_paisa, $this->expected_cash_paisa);
    }

    /**
     * Get the branch this shift belongs to.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the staff member who owns this shift.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the user who closed this shift.
     *
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * Get the drawer cash movements recorded during this shift.
     *
     * @return HasMany<CashMovement, $this>
     */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /**
     * Get the sales completed during this shift.
     *
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
