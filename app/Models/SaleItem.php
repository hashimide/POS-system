<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class SaleItem extends Model
{
    /** @use HasFactory<SaleItemFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Sale items are strictly server-constructed snapshots inside CompleteSale; no attributes are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_quantity_per_pack' => 'decimal:3',
            'quantity' => 'decimal:3',
            'unit_price_paisa' => 'integer',
            'unit_cost' => 'decimal:4',
            'discount_paisa' => 'integer',
            'tax_paisa' => 'integer',
            'line_total_paisa' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Sale items are immutable.');
        });

        static::deleting(function (): void {
            throw new LogicException('Sale items are immutable.');
        });
    }

    /**
     * Get the parent sale for this line item.
     *
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * Get the stocked variant sold on this line.
     *
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Get the variant pack sold on this line.
     *
     * @return BelongsTo<VariantPack, $this>
     */
    public function variantPack(): BelongsTo
    {
        return $this->belongsTo(VariantPack::class, 'variant_pack_id');
    }
}
