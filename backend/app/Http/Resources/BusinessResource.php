<?php

namespace App\Http\Resources;

use App\Services\TenantLogos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Ficha de un negocio para el superadministrador. */
class BusinessResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'domain' => $this->slug.'.'.config('tenancy.base_domain'),
            'tax_id' => $this->tax_id,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'address' => $this->address,
            'city' => $this->city,
            'is_active' => $this->is_active,
            'logo_url' => app(TenantLogos::class)->url($this->resource, '/api/platform/businesses/'.$this->id.'/logo'),
            'staff_count' => $this->getAttribute('staff_count'),
            'owner' => $this->getAttribute('owner'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
