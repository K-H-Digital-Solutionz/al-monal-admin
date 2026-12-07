<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiderOrderWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $riderUser;
    private Rider $rider;
    private City $city;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->riderUser = User::factory()->create(['role' => 'rider']);
        $this->rider = Rider::create(['user_id' => $this->riderUser->id, 'status' => 'active']);
        $this->city = City::create(['name' => 'Test city', 'is_active' => true]);
        $this->rider->cities()->attach($this->city);
    }

    public function test_payment_proof_and_cancellation_are_visible_in_both_apps(): void
    {
        Storage::fake('public');
        $order = $this->order($this->city, $this->rider);
        $apiUrl = "/api/orders/{$order->id}";

        $this->actingAs($this->riderUser, 'sanctum')
            ->post($apiUrl . '/mark-online', [
                'online_amount' => '100.00',
                'slip' => UploadedFile::fake()->image('proof.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.payment_type', Order::PAYMENT_CLEAR);
        Storage::disk('public')->assertExists($order->fresh()->payment_slip_path);

        $this->getJson($apiUrl)->assertJsonPath('data.cancel_reasons', Order::CANCEL_REASONS);
        $this->postJson($apiUrl . '/cancel', ['reason_code' => 'other'])->assertUnprocessable();
        $this->postJson($apiUrl . '/cancel', ['reason_code' => 'changed_mind'])->assertOk();
        $this->getJson('/api/orders?status=done')
            ->assertJsonPath('data.0.payment_type', Order::PAYMENT_CLEAR)
            ->assertJsonPath('data.0.cancel_reason', Order::CANCEL_REASONS['changed_mind']);
        $this->getJson($apiUrl)->assertJsonPath('data.cancel_reason', Order::CANCEL_REASONS['changed_mind']);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.orders.index', ['payment_type' => Order::PAYMENT_CLEAR]))
            ->assertOk()->assertSee('Workflow customer');
        $this->get(route('admin.orders.show', $order))
            ->assertOk()->assertSee($order->fresh()->payment_slip_path);
        $this->get(route('admin.riders.history', $this->rider))
            ->assertOk()->assertSee(Order::CANCEL_REASONS['changed_mind']);
    }

    public function test_riders_can_only_be_assigned_orders_in_their_approved_cities(): void
    {
        $otherCity = City::create(['name' => 'Another city', 'is_active' => true]);
        $blockedOrder = $this->order($otherCity);
        $allowedOrder = $this->order($this->city);

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.orders.assign', $blockedOrder), ['rider_id' => $this->rider->id])
            ->assertSessionHasErrors('rider_id');
        $this->assertNull($blockedOrder->fresh()->assigned_rider_id);
        $this->get(route('admin.orders.create'))->assertOk()->assertSee('Destination city')->assertSee('js/admin-select.js');

        $this->actingAs($this->riderUser, 'sanctum')
            ->getJson('/api/orders/available')
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $allowedOrder->id);
        $this->postJson("/api/orders/{$blockedOrder->id}/accept")->assertUnprocessable();
        $this->postJson("/api/orders/{$allowedOrder->id}/accept")->assertOk();
    }

    public function test_admin_can_mark_a_split_payment_clear_and_assign_a_cancellation_reason(): void
    {
        $order = $this->order($this->city, $this->rider);
        $order->update(['prepaid_amount' => 25]);

        $this->actingAs($this->admin, 'web')
            ->put(route('admin.orders.update.put', $order), [
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'payment_type' => Order::PAYMENT_CLEAR,
                'shipping' => 0,
                'items' => [['name' => 'Test item', 'quantity' => 1, 'unit_price' => 100]],
                'pickup_address' => $order->pickup_address,
                'destination_address' => $order->destination_address,
                'city_id' => $this->city->id,
            ])->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('admin.orders.cancel', $order), ['reason_code' => 'did_not_order'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('admin.dashboard'))->assertOk()
            ->assertSeeInOrder(['Cancelled orders', 'Recent orders'])
            ->assertSeeInOrder(['Order status breakdown', 'Cancelled', 'Awaiting rider']);
        $this->get(route('admin.orders.index', [
            'status' => Order::STATUS_CANCELLED,
            'date_from' => today()->subDays(6)->toDateString(),
            'date_to' => today()->toDateString(),
        ]))->assertOk()->assertSee('Workflow customer');
        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSeeInOrder(['Order cancelled', Order::CANCEL_REASONS['did_not_order'], 'Order Items']);

        $this->actingAs($this->riderUser, 'sanctum')
            ->getJson("/api/orders/{$order->id}")
            ->assertJsonPath('data.payment_type', Order::PAYMENT_CLEAR)
            ->assertJsonPath('data.cancel_reason', Order::CANCEL_REASONS['did_not_order']);
    }

    public function test_history_counts_paid_deliveries_after_settlement_without_increasing_pending_cash(): void
    {
        $finished = [
            'status' => Order::STATUS_COMPLETED,
            'completed_at' => now(),
            'cod_collected' => true,
        ];
        $this->order($this->city, $this->rider)->update($finished);
        $this->order($this->city, $this->rider)->update($finished + ['prepaid_amount' => 50]);
        $this->order($this->city, $this->rider)->update($finished + [
            'payment_type' => Order::PAYMENT_CLEAR,
            'cod_settled' => true,
        ]);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.riders.history', $this->rider))
            ->assertOk()->assertViewHas('summary', fn ($summary) =>
                $summary['total_completed'] === 3 && $summary['total_clear'] === 1
            );

        $this->actingAs($this->riderUser, 'sanctum')
            ->getJson('/api/rider/history')
            ->assertOk()
            ->assertJsonPath('data.summary.total_completed', 3)
            ->assertJsonPath('data.summary.total_clear', 1)
            ->assertJsonPath('data.summary.total_cod_orders', 2)
            ->assertJsonPath('data.summary.total_cash', 150)
            ->assertJsonPath('data.by_month.0.clear_orders', 1)
            ->assertJsonPath('data.by_day.0.clear_orders', 1);
    }

    public function test_duty_timestamps_follow_actual_status_transitions(): void
    {
        $this->actingAs($this->riderUser, 'sanctum');
        $this->freezeSecond();
        $startedAt = $this->postJson('/api/rider/status', ['status' => 'active'])
            ->assertOk()->json('data.duty_started_at');
        $this->assertNotNull($startedAt);

        $this->travel(5)->minutes();
        $this->postJson('/api/rider/status', ['status' => 'active'])
            ->assertJsonPath('data.duty_started_at', $startedAt);
        $this->postJson('/api/rider/status', ['status' => 'inactive'])
            ->assertJsonPath('data.status_changed_at', now()->toIso8601String());
        $this->getJson('/api/me')
            ->assertJsonPath('data.rider.duty_started_at', $startedAt)
            ->assertJsonPath('data.rider.status', 'inactive');
        $this->assertSame(2, $this->rider->statusLogs()->count());
    }

    private function order(City $city, ?Rider $rider = null): Order
    {
        return Order::create([
            'customer_name' => 'Workflow customer',
            'customer_phone' => '03000000000',
            'pickup_address' => 'Shop',
            'destination_address' => 'Customer address',
            'payment_type' => Order::PAYMENT_COD,
            'total' => 100,
            'city_id' => $city->id,
            'assigned_rider_id' => $rider?->id,
            'status' => $rider ? Order::STATUS_RIDER_ASSIGNED : Order::STATUS_ORDER_CREATED,
            'created_by' => $this->admin->id,
        ]);
    }
}
