<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<PaymentAttempt> */
class PaymentAttemptFactory extends Factory
{
    public function definition(): array
    {
        return ['tenant_id' => fn (): int => app(TenantContext::class)->id(), 'order_id' => Order::factory(),
            'demo_card_id' => null, 'request_key' => Str::uuid()->toString(), 'request_digest' => hash('sha256', Str::random()),
            'attempt_number' => 1, 'outcome' => 'declined', 'result_code' => 'unknown_card',
            'amount' => fn (array $attributes): string => Order::findOrFail($attributes['order_id'])->total];
    }
}
