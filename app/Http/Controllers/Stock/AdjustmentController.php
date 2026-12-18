<?php

namespace App\Http\Controllers\Stock;

use App\Actions\Stock\AdjustStock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreAdjustmentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class AdjustmentController extends Controller
{
    public function store(StoreAdjustmentRequest $request, AdjustStock $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $action->execute($actor, $request->validated());

        return to_route('stock.movements.index')->with('success', __('messages.stock_adjusted'));
    }
}
