<?php

namespace App\Http\Resources;

use App\Services\CartSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Publica únicamente la selección autorizada y sus importes calculados. */
class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return app(CartSummary::class)->for($this->resource);
    }
}
