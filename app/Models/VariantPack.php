<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\VariantPackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VariantPack extends Model
{
    /** @use HasFactory<VariantPackFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'variant_id',
        'name',
        'base_quantity',
        'price_paisa',
        'barcode',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_quantity' => 'decimal:3',
            'price_paisa' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Get the variant this pack belongs to.
     *
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /**
     * Get the sale line items sold under this pack size.
     *
     * @return HasMany<SaleItem, $this>
     */
    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'variant_pack_id');
    }
}
