<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationJob;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PaymentLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentReminderAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_payment_links_queue_multichannel_reminders_once_per_day(): void
    {
        Queue::fake();

        $customer = Customer::create([
            'name' => 'Payment Customer',
            'email' => 'pay@example.com',
            'phone' => '+919999999999',
        ]);
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'order_number' => '#PAY-DUE',
            'grand_total' => 1500,
        ]);
        $link = PaymentLink::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'provider' => 'payu',
            'link_id' => 'pay-due-1',
            'url' => 'https://payments.example.test/pay-due-1',
            'amount' => 1500,
            'status' => 'created',
            'due_at' => now()->endOfDay(),
        ]);

        Artisan::call('payments:queue-reminders');

        $this->assertSame(3, NotificationLog::where('event', 'payment_due_today')->count());
        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'whatsapp',
            'event' => 'payment_due_today',
            'recipient' => '+919999999999',
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'email',
            'event' => 'payment_due_today',
            'recipient' => 'pay@example.com',
        ]);
        Queue::assertPushed(SendNotificationJob::class, 3);

        $link->refresh();
        $this->assertSame('sent', $link->status);
        $this->assertSame('payment_due_today', $link->reminder_stage);
        $this->assertSame(1, $link->reminder_count);
        $this->assertNotNull($link->last_reminder_sent_at);

        Artisan::call('payments:queue-reminders');

        $this->assertSame(3, NotificationLog::where('event', 'payment_due_today')->count());
        $this->assertSame(1, $link->refresh()->reminder_count);
    }
}
