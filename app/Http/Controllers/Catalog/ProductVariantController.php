<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateProductVariant;
use App\Actions\Catalog\UpdateProductVariant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductVariantRequest;
use App\Http\Requests\Catalog\UpdateProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ProductVariantController extends Controller
{
    public function store(StoreProductVariantRequest $request, Product $product, CreateProductVariant $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, [
                ...$request->validated(),
                'product_id' => $product->id,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateVariantName($exception);
        }

        return to_route('catalog.products.show', $product)
            ->with('success', __('messages.variant_created'));
    }

    public function update(
        UpdateProductVariantRequest $request,
        Product $product,
        ProductVariant $variant,
        UpdateProductVariant $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $variant, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateVariantName($exception);
        }

        return to_route('catalog.products.show', $product)
            ->with('success', __('messages.variant_updated'));
    }

    private function rethrowDuplicateVariantName(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'product_variants_tenant_product_lower_name_unique')) {
            throw ValidationException::withMessages([
                'name' => __('messages.duplicate_variant_name'),
            ]);
        }

        throw $exception;
    }
}
