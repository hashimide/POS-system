<?php

namespace App\Models;

use App\Enums\GoodsReceiptStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\GoodsReceiptItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class GoodsReceiptItem extends Model
{
    /** @use HasFactory<GoodsReceiptItemFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'goods_receipt_id',
        'variant_id',
        'variant_pack_id',
        'quantity',
        'base_quantity_per_pack',
        'unit_cost',
        'line_total_paisa',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'base_quantity_per_pack' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'line_total_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $item): void {
            if (self::receiptIsPosted($item->goods_receipt_id)) {
                throw new LogicException('Items of a posted goods receipt are immutable.');
            }
        });

        static::updating(function (self $item): void {
            $originalReceiptId = $item->getRawOriginal('goods_receipt_id');

            if (self::receiptIsPosted($item->goods_receipt_id) || self::receiptIsPosted($originalReceiptId)) {
                throw new LogicException('Items of a posted goods receipt are immutable.');
            }
        });

        static::deleting(function (self $item): void {
            $receiptId = $item->getRawOriginal('goods_receipt_id') ?? $item->goods_receipt_id;

            if (self::receiptIsPosted($receiptId)) {
                throw new LogicException('Items of a posted goods receipt are immutable.');
            }
        });
    }

    /**
     * Get the parent goods receipt.
     *
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    /**
     * Get the stocked product variant for this line.
     *
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Get the variant pack used to receive this line.
     *
     * @return BelongsTo<VariantPack, $this>
     */
    public function variantPack(): BelongsTo
    {
        return $this->belongsTo(VariantPack::class, 'variant_pack_id');
    }

    private static function receiptIsPosted(mixed $receiptId): bool
    {
        if (! is_int($receiptId) && ! (is_string($receiptId) && ctype_digit($receiptId))) {
            return false;
        }

        return GoodsReceipt::withoutTenantScope()
            ->whereKey((int) $receiptId)
            ->where('status', GoodsReceiptStatus::Posted->value)
            ->exists();
    }
}
