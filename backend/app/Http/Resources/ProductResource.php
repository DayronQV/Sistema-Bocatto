<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** El precio conserva sus decimales y la imagen se sirve desde una ruta del negocio. */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = $request->routeIs('api.admin.products.*', 'central.*.api.admin.products.*');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => 'USD',
            'is_active' => $this->is_active,
            'is_available' => $this->is_available,
            'can_order' => $this->is_active && $this->is_available && (bool) $this->category?->is_active,
            'category' => $this->whenLoaded('category', fn (): array => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'is_active' => $this->category->is_active,
            ]),
            'image_url' => $this->image_path ? route(
                $admin ? 'api.admin.products.image' : 'api.catalog.products.image',
                ['product' => $this->id], false,
            ).'?v='.$this->updated_at->format('Uu') : null,
        ];
    }
}
