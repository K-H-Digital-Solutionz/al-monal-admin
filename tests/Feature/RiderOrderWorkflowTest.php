<?php

namespace Tests\Feature;

use App\Models\CashSettlement;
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

    public function test_admin_sees_each_rider_completion_and_cash_settlement(): void
    {
        Storage::fake('public');
        $orders = [];
        foreach (['cod', 'online', 'split'] as $payment) {
            $this->actingAs($this->admin, 'web')
                ->post(route('admin.orders.store'), [
                    'customer_name' => 'Completion ' . $payment,
                    'customer_phone' => '0300000000' . count($orders),
                    'payment_type' => Order::PAYMENT_COD,
                    'items' => [['name' => 'Test item', 'quantity' => 1, 'unit_price' => 100]],
                    'pickup_address' => 'Shop',
                    'destination_address' => 'Customer address',
                    'city_id' => $this->city->id,
                    'rider_id' => $payment === 'cod' ? null : $this->rider->id,
                ])->assertSessionHasNoErrors()->assertRedirect();

            $order = Order::where('customer_name', 'Completion ' . $payment)->firstOrFail();
            $orders[] = $order;
            $url = "/api/orders/{$order->id}";
            $this->actingAs($this->riderUser, 'sanctum');

            if ($payment === 'cod') {
                $this->getJson('/api/orders/available')->assertJsonPath('data.0.id', $order->id);
                $this->postJson($url . '/accept')->assertOk();
                $this->postJson($url . '/pickup')->assertJsonPath('data.new_status', Order::STATUS_PICKUP);
                $this->postJson($url . '/in-transit')->assertJsonPath('data.new_status', Order::STATUS_IN_TRANSIT);
            }

            $this->postJson($url . '/delivery')->assertUnprocessable();
            if ($payment !== 'cod') {
                $this->post($url . '/mark-online', [
                    'online_amount' => $payment === 'online' ? '100.00' : '40.00',
                    'slip' => UploadedFile::fake()->image('proof.jpg'),
                ], ['Accept' => 'application/json'])->assertOk();
                Storage::disk('public')->assertExists($order->fresh()->payment_slip_path);
            }
            if ($payment !== 'online') {
                $this->postJson($url . '/collect-cod')
                    ->assertOk()->assertJsonPath('data.cod_due', $payment === 'split' ? 60 : 100);
            }

            $this->postJson($url . '/delivery')
                ->assertOk()->assertJsonPath('data.new_status', Order::STATUS_DELIVERY);
            $this->postJson($url . '/complete')
                ->assertOk()->assertJsonPath('data.new_status', Order::STATUS_COMPLETED);
            $this->postJson($url . '/complete')->assertUnprocessable();
            $this->getJson('/api/orders?status=active')->assertJsonCount(0, 'data');
            $this->getJson('/api/orders?status=done')->assertJsonFragment([
                'id' => $order->id, 'status' => Order::STATUS_COMPLETED,
            ]);

            $this->actingAs($this->admin, 'web')
                ->get(route('admin.orders.index', ['status' => Order::STATUS_COMPLETED]))
                ->assertOk()->assertSee($order->customer_name);
            $this->get(route('admin.orders.show', $order))
                ->assertOk()->assertSee('Order completed successfully');
        }

        $this->get(route('admin.dashboard'))->assertOk()->assertViewHas('stats', fn ($stats) =>
            $stats['completed_orders'] === 3 && $stats['active_orders'] === 0
        );
        $this->get(route('admin.riders.history', $this->rider))
            ->assertOk()->assertViewHas('summary', fn ($summary) =>
                $summary['total_completed'] === 3 && $summary['total_clear'] === 1
                && $summary['total_cash'] === 160.0
            );
        $this->post(route('admin.riders.settle', $this->rider))->assertSessionHas('success');
        $this->assertDatabaseHas('cash_settlements', [
            'rider_id' => $this->rider->id,
            'amount' => 160,
            'cod_orders_count' => 2,
            'clear_orders_count' => 1,
        ]);
        foreach ($orders as $order) {
            $this->assertTrue($order->fresh()->cod_settled);
        }

        $this->get(route('admin.riders.history', $this->rider))
            ->assertOk()
            ->assertViewHas('summary', fn ($summary) =>
                $summary['total_cash'] === 0.0 && $summary['total_cash_settled'] === 160.0
            )
            ->assertViewHas('byDay', fn ($days) =>
                $days->first()->cash_orders === 2 && $days->first()->cash_amount === 160.0
            )
            ->assertViewHas('byMonth', fn ($months) =>
                $months->first()->cash_orders === 2 && $months->first()->cash_amount === 160.0
            );

        $this->actingAs($this->riderUser, 'sanctum')
            ->getJson('/api/rider/history')->assertOk()
            ->assertJsonPath('data.summary.total_completed', 0)
            ->assertJsonPath('data.summary.total_clear', 0)
            ->assertJsonPath('data.summary.total_items', 0)
            ->assertJsonPath('data.summary.total_cash', 0)
            ->assertJsonPath('data.summary.total_cod_orders', 0)
            ->assertJsonPath('data.by_month.0.completed_count', 3)
            ->assertJsonPath('data.by_month.0.clear_orders', 1)
            ->assertJsonPath('data.by_day.0.completed_count', 3)
            ->assertJsonPath('data.by_day.0.clear_orders', 1);

        $this->getJson('/api/orders?status=done')->assertJsonCount(3, 'data');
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
            ->assertJsonPath('data.summary.total_completed', 2)
            ->assertJsonPath('data.summary.total_clear', 0)
            ->assertJsonPath('data.summary.total_cod_orders', 2)
            ->assertJsonPath('data.summary.total_cash', 150)
            ->assertJsonPath('data.by_month.0.clear_orders', 1)
            ->assertJsonPath('data.by_day.0.clear_orders', 1);
    }

    public function test_admin_can_close_paid_orders_when_no_cash_is_due(): void
    {
        $order = $this->order($this->city, $this->rider);
        $order->update([
            'status' => Order::STATUS_COMPLETED,
            'completed_at' => now(),
            'payment_type' => Order::PAYMENT_CLEAR,
            'cod_collected' => true,
        ]);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.riders.history', $this->rider))
            ->assertOk()->assertSee('Close online paid orders');
        $this->post(route('admin.riders.settle', $this->rider))->assertSessionHas('success');
        $this->assertDatabaseHas('cash_settlements', [
            'rider_id' => $this->rider->id,
            'amount' => 0,
            'cod_orders_count' => 0,
            'clear_orders_count' => 1,
        ]);
        $this->get(route('admin.riders.settlements', ['rider_id' => $this->rider->id]))
            ->assertOk()
            ->assertSee('Online paid in this settlement:')
            ->assertSee(route('admin.orders.show', $order));
    }

    public function test_online_payment_history_counts_only_the_online_portion_and_links_the_slip(): void
    {
        $full = $this->order($this->city, $this->rider);
        $full->update(['customer_name' => 'Full online customer', 'payment_type' => Order::PAYMENT_CLEAR]);
        $split = $this->order($this->city, $this->rider);
        $split->update([
            'customer_name' => 'Split customer',
            'prepaid_amount' => 40,
            'payment_marked_online_at' => now(),
            'payment_slip_path' => 'payment_slips/example.jpg',
        ]);
        $this->order($this->city, $this->rider)->update([
            'customer_name' => 'Cash already paid customer',
            'prepaid_amount' => 35,
        ]);

        $this->actingAs($this->admin, 'web')
            ->get(route('admin.payments.online'))
            ->assertOk()
            ->assertSee('Full online customer')
            ->assertSee('Split customer')
            ->assertSee('SAR 140.00')
            ->assertSee('SAR 60.00')
            ->assertSee('storage/payment_slips/example.jpg')
            ->assertDontSee('Cash already paid customer');
        $this->get(route('admin.payments.online', ['method' => 'split', 'q' => '#' . $split->id]))
            ->assertOk()->assertSee('Split customer')->assertDontSee('Full online customer');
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

    public function test_rider_deletion_checks_the_admin_password_and_preserves_completed_orders(): void
    {
        $order = $this->order($this->city, $this->rider);
        $this->riderUser->createToken('test');
        $url = route('admin.riders.destroy', $this->rider);

        $this->actingAs($this->admin, 'web');
        $this->deleteJson(route('admin.admins.destroy', $this->riderUser))->assertNotFound();
        $this->deleteJson($url, ['current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($url, ['current_password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('deletion');

        $order->update(['status' => Order::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->deleteJson($url, ['current_password' => 'password'])->assertNoContent();
        $this->assertSoftDeleted($this->rider);
        $this->assertSame(0, $this->riderUser->tokens()->count());
        $this->assertSame($this->rider->id, $order->fresh()->rider->id);
        $this->get(route('admin.riders.history', $this->rider))->assertOk()->assertSee('Deleted');
    }

    public function test_deleting_a_collection_reopens_cash_without_removing_delivery_history(): void
    {
        $order = $this->order($this->city, $this->rider);
        $order->update(['status' => Order::STATUS_COMPLETED, 'cod_collected' => true]);

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.riders.settle', $this->rider))->assertSessionHas('success');
        $settlement = CashSettlement::firstOrFail();
        $settlementUrl = route('admin.riders.settlements.destroy', $settlement);
        $orderUrl = route('admin.orders.destroy', $order);

        $this->get(route('admin.riders.settlements'))->assertOk()->assertSee($settlementUrl);
        $this->get(route('admin.riders.history', $this->rider))->assertOk()->assertSee($settlementUrl);
        $this->deleteJson($orderUrl)->assertUnprocessable()->assertJsonValidationErrors('deletion');
        $this->deleteJson($settlementUrl)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($settlementUrl, ['current_password' => 'password'])->assertNoContent();

        $this->assertSoftDeleted($settlement);
        $this->assertFalse($order->fresh()->cod_settled);
        $this->assertTrue($order->fresh()->cod_collected);
        $this->get(route('admin.riders.history', $this->rider))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['total_cash'] === 100.0);
        $this->deleteJson($orderUrl)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($orderUrl, ['current_password' => 'password'])->assertNoContent();
        $this->assertModelMissing($order);
        $unpaid = $this->order($this->city, $this->rider);
        $this->deleteJson(route('admin.orders.destroy', $unpaid))->assertNoContent();
        $this->assertModelMissing($unpaid);
    }

    public function test_online_payment_requires_admin_password_and_removes_only_the_payment(): void
    {
        Storage::fake('public');
        $order = $this->order($this->city, $this->rider);
        $path = 'payment_slips/test.jpg';
        Storage::disk('public')->put($path, 'test');
        $order->update([
            'payment_type' => Order::PAYMENT_CLEAR,
            'prepaid_amount' => 100,
            'payment_slip_path' => $path,
            'cod_collected' => true,
        ]);

        $url = route('admin.payments.online.destroy', $order);
        $this->actingAs($this->admin, 'web');
        $this->deleteJson($url, ['current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($url, ['current_password' => 'password'])->assertNoContent();
        $this->assertSame(Order::PAYMENT_COD, $order->fresh()->payment_type);
        $this->assertSame(100.0, $order->fresh()->codDueAmount());
        $this->assertSame(Order::STATUS_RIDER_ASSIGNED, $order->fresh()->status);
        Storage::disk('public')->assertMissing($path);
        $this->get(route('admin.payments.online'))->assertOk()->assertDontSee($order->customer_name);
    }

    public function test_completed_payments_can_be_removed_without_rewriting_delivery_or_cash_settlement(): void
    {
        Storage::fake('public');
        $full = $this->order($this->city, $this->rider);
        $split = $this->order($this->city, $this->rider);
        foreach ([$full, $split] as $order) {
            $order->update([
                'status' => Order::STATUS_COMPLETED,
                'completed_at' => now(),
                'cod_collected' => true,
                'payment_marked_online_at' => now(),
                'payment_slip_path' => "payment_slips/{$order->id}.jpg",
            ]);
            Storage::disk('public')->put($order->payment_slip_path, 'test');
        }
        $full->update(['payment_type' => Order::PAYMENT_CLEAR, 'prepaid_amount' => 100]);
        $split->update(['prepaid_amount' => 40]);

        $this->actingAs($this->admin, 'web')
            ->post(route('admin.riders.settle', $this->rider))->assertSessionHas('success');
        $this->get(route('admin.payments.online'))
            ->assertOk()->assertSee(route('admin.payments.online.destroy', $full))
            ->assertSee(route('admin.payments.online.destroy', $split));

        foreach ([$full, $split] as $order) {
            $url = route('admin.payments.online.destroy', $order);
            $this->deleteJson($url, ['current_password' => 'wrong'])
                ->assertUnprocessable()->assertJsonValidationErrors('current_password');
            $this->deleteJson($url, ['current_password' => 'password'])->assertNoContent();
            $this->deleteJson($url, ['current_password' => 'password'])->assertNotFound();

            $after = $order->fresh();
            $this->assertNotNull($after->online_payment_removed_at);
            $this->assertSame(Order::STATUS_COMPLETED, $after->status);
            $this->assertSame($order->payment_type, $after->payment_type);
            $this->assertEquals($order->prepaid_amount, $after->prepaid_amount);
            $this->assertTrue($after->cod_settled);
            Storage::disk('public')->assertMissing($order->payment_slip_path);
            $this->get(route('admin.orders.show', $order))->assertOk()
                ->assertSee('Online payment entry removed');
        }

        $this->get(route('admin.payments.online'))->assertOk()
            ->assertSee('No online payments match your filters.');
        $this->assertDatabaseHas('cash_settlements', [
            'rider_id' => $this->rider->id,
            'amount' => 60,
            'cod_orders_count' => 1,
            'clear_orders_count' => 1,
        ]);
    }

    public function test_completed_order_back_links_preserve_filtered_rider_history(): void
    {
        $order = $this->order($this->city, $this->rider);
        $order->update(['status' => Order::STATUS_COMPLETED, 'completed_at' => now()]);

        $riderList = route('admin.riders.index', ['page' => 2], false);
        $riderEdit = route('admin.riders.edit', ['rider' => $this->rider, 'back' => $riderList], false);
        $history = route('admin.riders.history', [
            'rider' => $this->rider,
            'back' => $riderEdit,
            'month' => now()->format('Y-m'),
            'payment_type' => 'cod',
        ], false);
        $detail = route('admin.orders.show', ['order' => $order, 'back' => $history]);
        $editOrder = route('admin.orders.edit', [
            'order' => $order,
            'back' => route('admin.orders.show', ['order' => $order, 'back' => $history], false),
        ]);

        $this->actingAs($this->admin, 'web')->get($riderEdit)->assertOk()
            ->assertSee('href="'.e($riderList).'"', false);
        $this->get($history)->assertOk()
            ->assertSee('href="'.e($detail).'"', false)
            ->assertSee('href="'.e($riderEdit).'"', false);
        $this->get($detail)->assertOk()
            ->assertSee('href="'.e($history).'"', false)
            ->assertSee('href="'.e($editOrder).'"', false);
        $this->get($editOrder)->assertOk()
            ->assertSee('href="'.e(route('admin.orders.show', ['order' => $order, 'back' => $history], false)).'"', false);
    }

    public function test_order_back_link_falls_back_for_external_or_unauthorized_destinations(): void
    {
        $order = $this->order($this->city, $this->rider);
        $reader = User::factory()->create(['role' => 'admin', 'permissions' => ['orders.view']]);

        $this->actingAs($reader, 'web');
        foreach (['https://example.com', '//example.com', '/admin/orders/export', '/admin/riders'] as $invalidBack) {
            $this->get(route('admin.orders.show', ['order' => $order, 'back' => $invalidBack]))
                ->assertOk()
                ->assertSee('href="'.route('admin.orders.index').'" class="btn btn-outline-secondary btn-sm">Back', false);
        }
    }

    public function test_new_orders_only_conflict_with_open_orders_for_the_same_phone(): void
    {
        $existing = $this->order($this->city);
        $data = [
            'customer_name' => $existing->customer_name,
            'customer_phone' => '03000000001',
            'pickup_address' => 'Shop',
            'destination_address' => 'Customer address',
            'payment_type' => Order::PAYMENT_COD,
            'city_id' => $this->city->id,
            'items' => [['name' => 'Perfume', 'unit_price' => 100, 'quantity' => 1]],
        ];

        $this->actingAs($this->admin, 'web')->post(route('admin.orders.store'), $data)
            ->assertSessionHas('success');
        $this->assertDatabaseCount('orders', 2);

        $data['customer_name'] = 'Different customer name';
        $data['customer_phone'] = '0300-000 0000';
        $message = "Order #{$existing->id} is still open for this phone number.";
        $this->post(route('admin.orders.store'), $data)
            ->assertRedirectToRoute('admin.orders.show', $existing)
            ->assertSessionHas('error', $message);
        $this->assertDatabaseCount('orders', 2);
        $response = $this->get(route('admin.orders.show', $existing))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), $message));

        $existing->update(['status' => Order::STATUS_COMPLETED, 'completed_at' => now()]);
        $this->post(route('admin.orders.store'), $data)->assertSessionHas('success');
        $this->assertDatabaseCount('orders', 3);

        Order::where('customer_phone', $data['customer_phone'])->update(['status' => Order::STATUS_CANCELLED]);
        $this->post(route('admin.orders.store'), $data)->assertSessionHas('success');
        $this->assertDatabaseCount('orders', 4);
    }

    public function test_payment_registers_default_to_seven_days_and_apply_date_city_and_rider_filters(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $otherCity = City::create(['name' => 'Other city', 'is_active' => true]);
        $otherRider = Rider::create([
            'user_id' => User::factory()->create(['role' => 'rider'])->id,
            'status' => 'active',
        ]);

        $createPaidOrder = function (City $city, Rider $rider, string $name, string $recordedAt, int $amount) {
            $order = $this->order($city, $rider);
            $order->update([
                'customer_name' => $name,
                'payment_type' => Order::PAYMENT_CLEAR,
                'payment_marked_online_at' => $recordedAt,
                'total' => $amount,
            ]);

            return $order;
        };

        $matching = $createPaidOrder($this->city, $this->rider, 'Matching customer', '2026-12-04 00:00:00', 80);
        $old = $createPaidOrder($this->city, $this->rider, 'Old customer', '2026-12-03 23:59:59', 60);
        $elsewhere = $createPaidOrder($otherCity, $this->rider, 'Other city customer', '2026-12-10 23:59:59', 50);
        $other = $createPaidOrder($this->city, $otherRider, 'Other rider customer', '2026-12-10 23:59:59', 40);

        $makeSettlement = function (Rider $rider, array $orderIds, array $clearOrderIds, int $amount, string $date) {
            $settlement = CashSettlement::create([
                'rider_id' => $rider->id,
                'amount' => $amount,
                'currency' => 'SAR',
                'orders_count' => count($orderIds) + count($clearOrderIds),
                'items_count' => count($orderIds) + count($clearOrderIds),
                'order_ids' => $orderIds,
                'clear_order_ids' => $clearOrderIds,
            ]);
            $settlement->forceFill(['created_at' => $date])->save();
        };

        $makeSettlement($this->rider, [$elsewhere->id], [(string) $matching->id], 123, '2026-12-04 00:00:00');
        $makeSettlement($this->rider, [$old->id], [], 234, '2026-12-03 23:59:59');
        $makeSettlement($this->rider, [$elsewhere->id], [], 345, '2026-12-10 23:59:59');
        $makeSettlement($otherRider, [$other->id], [], 456, '2026-12-10 23:59:59');

        $this->actingAs($this->admin, 'web');
        $this->get(route('admin.payments.online'))->assertOk()
            ->assertSee('SAR 170.00')->assertDontSee('Old customer');
        $this->get(route('admin.riders.settlements'))->assertOk()
            ->assertSee('SAR 924.00')->assertDontSee('SAR 234.00');

        $filters = [
            'date_from' => '2026-12-04',
            'date_to' => '2026-12-10',
            'city_id' => $this->city->id,
            'rider_id' => $this->rider->id,
        ];
        $this->get(route('admin.payments.online', $filters))->assertOk()
            ->assertSee('Matching customer')->assertSee('SAR 80.00')
            ->assertDontSee('Other city customer')->assertDontSee('Other rider customer');
        $this->get(route('admin.riders.settlements', $filters))->assertOk()
            ->assertSee('Showing whole settlements')->assertSee('SAR 123.00')
            ->assertDontSee('SAR 345.00')->assertDontSee('SAR 456.00');

        $earlier = ['date_from' => '2026-12-03', 'date_to' => '2026-12-03'] + $filters;
        $this->get(route('admin.payments.online', $earlier))->assertOk()
            ->assertSee('Old customer')->assertSee('SAR 60.00')->assertDontSee('Matching customer');
        $this->get(route('admin.riders.settlements', $earlier))->assertOk()
            ->assertSee('SAR 234.00')->assertDontSee('SAR 123.00');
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
