<?php

namespace App\Models;

use App\Enums\GoodsReceiptStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\GoodsReceiptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class GoodsReceipt extends Model
{
    /** @use HasFactory<GoodsReceiptFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'branch_id',
        'vendor_id',
        'vendor_invoice_no',
        'received_on',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'status' => GoodsReceiptStatus::class,
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $receipt): void {
            if ($receipt->wasOriginallyPosted()) {
                throw new LogicException('Posted goods receipts are immutable.');
            }
        });

        static::deleting(function (self $receipt): void {
            if ($receipt->wasOriginallyPosted()) {
                throw new LogicException('Posted goods receipts are immutable.');
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === GoodsReceiptStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === GoodsReceiptStatus::Posted;
    }

    /**
     * Get the branch receiving this goods receipt.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the vendor supplying this goods receipt.
     *
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Get the user who posted this goods receipt.
     *
     * @return BelongsTo<User, $this>
     */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /**
     * Get the line items for this goods receipt.
     *
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    private function wasOriginallyPosted(): bool
    {
        $original = $this->getRawOriginal('status');

        if ($original instanceof GoodsReceiptStatus) {
            return $original === GoodsReceiptStatus::Posted;
        }

        return $original === GoodsReceiptStatus::Posted->value;
    }
}
