<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Muestra el resultado y una referencia enmascarada, sin credenciales del formulario. */
class PaymentAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'outcome' => $this->outcome, 'result_code' => $this->result_code,
            'amount' => $this->amount, 'attempt_number' => $this->attempt_number,
            'last_four' => $this->whenLoaded('card', fn () => $this->card?->last_four),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
