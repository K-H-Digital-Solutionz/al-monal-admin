<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_a_restricted_sub_admin_who_lands_on_an_allowed_page(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->actingAs($superAdmin)->get(route('admin.admins.create'))->assertOk();

        $this->post(route('admin.admins.store'), [
            'name' => 'City Operator',
            'email' => 'cities@example.com',
            'password' => 'operator-password',
            'password_confirmation' => 'operator-password',
            'permissions' => ['cities.view'],
            'is_super_admin' => true,
            'role' => 'rider',
        ])->assertRedirectToRoute('admin.admins.index');

        $operator = User::where('email', 'cities@example.com')->firstOrFail();
        $this->assertTrue($operator->isAdmin());
        $this->assertFalse($operator->isSuperAdmin());
        $this->assertSame(['cities.view'], $operator->permissionKeys());

        $this->post(route('logout'));
        $this->get(route('admin.dashboard'))->assertRedirectToRoute('login');
        $this->post(route('login'), [
            'email' => $operator->email,
            'password' => 'operator-password',
        ])->assertRedirectToRoute('admin.home');

        $this->get(route('admin.home'))->assertRedirectToRoute('admin.cities.index');
        $this->get(route('admin.cities.index'))->assertOk()
            ->assertDontSee(route('admin.admins.index'))
            ->assertDontSee('href="'.route('admin.orders.index').'"', false);
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('admin.orders.store'))->assertForbidden();
    }

    public function test_only_super_admins_can_manage_admins_and_grant_listed_permissions(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $operator = User::factory()->create(['role' => 'admin', 'permissions' => ['*', 'admins.manage']]);
        $rider = User::factory()->create(['role' => 'rider', 'is_super_admin' => true]);

        $this->actingAs($operator)->get(route('admin.admins.index'))->assertForbidden();
        $this->post(route('admin.admins.store'))->assertForbidden();
        $this->put(route('admin.admins.update', $operator))->assertForbidden();
        $this->delete(route('admin.admins.destroy', $superAdmin))->assertForbidden();
        $this->actingAs($rider)->get(route('admin.home'))->assertForbidden();

        $this->actingAs($superAdmin)->postJson(route('admin.admins.store'), [
            'name' => 'Invalid Operator',
            'email' => 'invalid@example.com',
            'password' => 'operator-password',
            'password_confirmation' => 'operator-password',
            'permissions' => ['*', 'admins.manage'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['permissions.0', 'permissions.1']);
        $this->assertDatabaseMissing('users', ['email' => 'invalid@example.com']);

        $this->deleteJson(route('admin.admins.destroy', $superAdmin))->assertUnprocessable();
    }

    public function test_changes_and_removal_take_effect_for_existing_sub_admin_accounts(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $operator = User::factory()->create(['role' => 'admin', 'permissions' => ['orders.manage']]);

        $this->actingAs($operator)->get(route('admin.orders.index'))->assertOk();
        $this->get(route('admin.orders.export'))->assertForbidden();
        $this->get(route('admin.riders.export'))->assertForbidden();

        $this->actingAs($superAdmin)->get(route('admin.admins.edit', $operator))->assertOk();
        $this->put(route('admin.admins.update', $operator), [
            'name' => $operator->name,
            'email' => $operator->email,
        ])->assertRedirectToRoute('admin.admins.index');

        $this->actingAs($operator->refresh())->get(route('admin.orders.index'))->assertForbidden();
        $this->get(route('admin.home'))->assertOk()->assertSee('Access pending');
        $this->get(route('admin.password.form'))->assertOk();

        $order = Order::create([
            'customer_name' => 'Order customer',
            'customer_phone' => '03000000000',
            'pickup_address' => 'Shop',
            'destination_address' => 'Customer address',
            'payment_type' => Order::PAYMENT_COD,
            'total' => 100,
            'status' => Order::STATUS_ORDER_CREATED,
            'created_by' => $operator->id,
        ]);

        $this->actingAs($superAdmin)->deleteJson(route('admin.admins.destroy', $operator))->assertNoContent();
        $this->assertSoftDeleted($operator);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'created_by' => $operator->id]);
        $this->assertSame($operator->name, $order->fresh()->creator->name);

        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => $operator->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_read_only_and_specialist_permissions_stay_within_their_sections(): void
    {
        $reader = User::factory()->create(['role' => 'admin', 'permissions' => ['orders.view', 'riders.manage']]);
        $reporter = User::factory()->create(['role' => 'admin', 'permissions' => ['reports.view']]);
        $collector = User::factory()->create(['role' => 'admin', 'permissions' => ['riders.settle']]);

        $this->actingAs($reader)->get(route('admin.orders.index'))->assertOk()
            ->assertDontSee(route('admin.orders.create'));
        $this->post(route('admin.orders.store'))->assertForbidden();
        $this->get(route('admin.riders.settlements'))->assertForbidden();

        $this->actingAs($reporter)->get(route('admin.home'))->assertRedirectToRoute('admin.reports');
        $this->get(route('admin.reports'))->assertOk();
        $this->get(route('admin.orders.index'))->assertForbidden();

        $this->actingAs($collector)->get(route('admin.home'))->assertRedirectToRoute('admin.riders.settlements');
        $this->get(route('admin.riders.settlements'))->assertOk();
        $this->get(route('admin.riders.index'))->assertForbidden();
    }

    public function test_existing_order_permissions_do_not_unlock_other_menu_pages(): void
    {
        $operator = User::factory()->create([
            'role' => 'admin',
            'permissions' => ['dashboard.view', 'orders.view', 'orders.manage'],
        ]);

        $this->actingAs($operator)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(route('admin.orders.index'))
            ->assertSee(route('admin.orders.create'))
            ->assertDontSee(route('admin.payments.online'))
            ->assertDontSee(route('admin.orders.dailyHistory'))
            ->assertDontSee(route('admin.riders.index'));

        $this->get(route('admin.payments.online'))->assertForbidden();
        $this->get(route('admin.orders.dailyHistory'))->assertForbidden();

        $operator->update(['permissions' => ['orders.history']]);
        $this->get(route('admin.home'))->assertRedirectToRoute('admin.orders.dailyHistory');
        $this->get(route('admin.orders.dailyHistory'))->assertOk()->assertDontSee('href="'.route('admin.orders.index').'"', false);
        $this->get(route('admin.orders.index'))->assertForbidden();

        $operator->update(['permissions' => ['payments.view']]);
        $this->get(route('admin.home'))->assertRedirectToRoute('admin.payments.online');
        $this->get(route('admin.payments.online'))->assertOk()->assertDontSee('href="'.route('admin.orders.index').'"', false);
        $this->get(route('admin.orders.dailyHistory'))->assertForbidden();
    }

    public function test_action_permissions_require_their_page_and_are_independently_enforced(): void
    {
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $operator = User::factory()->create(['role' => 'admin', 'permissions' => ['orders.view', 'orders.create']]);
        $data = [
            'name' => $operator->name,
            'email' => $operator->email,
            'permissions' => ['orders.delete'],
        ];

        $this->actingAs($superAdmin)->putJson(route('admin.admins.update', $operator), $data)
            ->assertUnprocessable()->assertJsonValidationErrors('permissions');

        $this->actingAs($operator)->get(route('admin.orders.create'))->assertOk()
            ->assertDontSee('id="assignedRider"', false);
        $this->postJson(route('admin.orders.store'), ['rider_id' => 1])->assertForbidden();

        $order = Order::create([
            'customer_name' => 'Order customer',
            'customer_phone' => '03000000000',
            'pickup_address' => 'Shop',
            'destination_address' => 'Customer address',
            'payment_type' => Order::PAYMENT_COD,
            'total' => 100,
            'status' => Order::STATUS_ORDER_CREATED,
            'created_by' => $operator->id,
        ]);

        $operator->update(['permissions' => ['orders.view', 'orders.status', 'payments.view']]);
        $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee(route('admin.orders.status', $order))
            ->assertDontSee(route('admin.orders.assign', $order));
        $this->postJson(route('admin.orders.status', $order), ['status' => Order::STATUS_CANCELLED])->assertForbidden();
        $this->deleteJson(route('admin.orders.destroy', $order))->assertForbidden();
        $this->deleteJson(route('admin.payments.online.destroy', $order))->assertForbidden();
        $this->assertSame(Order::STATUS_ORDER_CREATED, $order->fresh()->status);
    }
}
