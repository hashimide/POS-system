<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateVariantPack;
use App\Actions\Catalog\UpdateVariantPack;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreVariantPackRequest;
use App\Http\Requests\Catalog\UpdateVariantPackRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\VariantPack;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class VariantPackController extends Controller
{
    public function store(
        StoreVariantPackRequest $request,
        Product $product,
        ProductVariant $variant,
        CreateVariantPack $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        unset($validated['price_pkr']);

        try {
            $action->execute($actor, [
                ...$validated,
                'variant_id' => $variant->id,
                'price_paisa' => $request->pricePaisa(),
            ]);
        } catch (ValidationException $exception) {
            $this->rethrowRemappedPriceErrors($exception);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicatePackConstraint($exception);
        }

        return to_route('catalog.products.show', $product)
            ->with('success', __('messages.pack_created'));
    }

    public function update(
        UpdateVariantPackRequest $request,
        Product $product,
        ProductVariant $variant,
        VariantPack $pack,
        UpdateVariantPack $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        unset($validated['price_pkr']);

        try {
            $action->execute($actor, $pack, [
                ...$validated,
                'price_paisa' => $request->pricePaisa(),
            ]);
        } catch (ValidationException $exception) {
            $this->rethrowRemappedPriceErrors($exception);
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicatePackConstraint($exception);
        }

        return to_route('catalog.products.show', $product)
            ->with('success', __('messages.pack_updated'));
    }

    private function rethrowRemappedPriceErrors(ValidationException $exception): never
    {
        $errors = $exception->errors();

        if (isset($errors['price_paisa'])) {
            $errors['price_pkr'] = $errors['price_paisa'];
            unset($errors['price_paisa']);

            throw ValidationException::withMessages($errors);
        }

        throw $exception;
    }

    private function rethrowDuplicatePackConstraint(UniqueConstraintViolationException $exception): never
    {
        $message = $exception->getMessage();

        if (str_contains($message, 'variant_packs_tenant_variant_lower_name_unique')) {
            throw ValidationException::withMessages([
                'name' => __('messages.duplicate_pack_name'),
            ]);
        }

        if (str_contains($message, 'variant_packs_tenant_lower_barcode_unique')) {
            throw ValidationException::withMessages([
                'barcode' => __('messages.duplicate_barcode'),
            ]);
        }

        throw $exception;
    }
}
