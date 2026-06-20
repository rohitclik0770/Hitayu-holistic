<?php

namespace Tests\Unit;

use App\Actions\AssignOrderRoundRobinAction;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignOrderRoundRobinActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_assigns_orders_to_users_in_round_robin_sequence(): void
    {
        $users = User::factory()->count(3)->create()->sortBy('id')->values();
        $orders = Order::factory()->count(4)->create();
        $action = new AssignOrderRoundRobinAction;

        $assignments = $orders->map(fn (Order $order) => $action->execute($order, $users));

        $this->assertSame($users[0]->id, $assignments[0]->assigned_to);
        $this->assertSame($users[1]->id, $assignments[1]->assigned_to);
        $this->assertSame($users[2]->id, $assignments[2]->assigned_to);
        $this->assertSame($users[0]->id, $assignments[3]->assigned_to);
    }
}
