<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'order_number' => '#'.$this->faker->unique()->numberBetween(1000, 9999),
            'status' => OrderStatus::VerificationPending,
            'payment_status' => PaymentStatus::Pending,
            'grand_total' => $this->faker->randomFloat(2, 100, 5000),
            'ordered_at' => now(),
        ];
    }
}
