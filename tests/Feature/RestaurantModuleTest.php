<?php

namespace Tests\Feature;

use App\Helpers\DateHelper;
use App\Models\Account;
use App\Models\Item;
use App\Models\Party;
use App\Models\Payment;
use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashPartyService;
use App\Services\SaleBalanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestaurantModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_navigation_is_hidden_when_module_is_disabled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Restaurant')
            ->assertDontSee('Manage Tables')
            ->assertDontSee('Kitchen');

        $this->actingAs($user)
            ->get(route('restaurant.index'))
            ->assertForbidden()
            ->assertSee('not enabled');
    }

    public function test_restaurant_module_appears_when_enabled_for_tenant(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Restaurant')
            ->assertSee('Customers')
            ->assertSee('Manage Tables')
            ->assertSee('Kitchen')
            ->assertSee('Open Tables')
            ->assertSee('Active Kitchen Orders')
            ->assertSee('Restaurant Tables');
    }

    public function test_restaurant_customers_page_supports_crud_and_protects_default_customer(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 1]);
        $this->enableModules($user, ['restaurant']);

        $this->actingAs($user)
            ->get(route('restaurant.customers.index'))
            ->assertOk()
            ->assertSee('Customers')
            ->assertSee('Restaurant Customers')
            ->assertSee('Walk-in')
            ->assertSee('Add Customer');

        $walkIn = RestaurantCustomer::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_default', true)
            ->firstOrFail();

        $this->assertNotEmpty($walkIn->code);

        $this->actingAs($user)
            ->post(route('restaurant.customers.store'), [
                'name' => 'Amit Guest',
            ])
            ->assertRedirect(route('restaurant.customers.index'));

        $customer = RestaurantCustomer::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('name', 'Amit Guest')
            ->firstOrFail();

        $this->assertNotEmpty($customer->code);

        $this->actingAs($user)
            ->patch(route('restaurant.customers.update', $customer), [
                'name' => 'Amit Regular',
            ])
            ->assertRedirect(route('restaurant.customers.index'));

        $this->assertDatabaseHas('restaurant_customers', [
            'id' => $customer->id,
            'name' => 'Amit Regular',
        ]);

        $this->actingAs($user)
            ->delete(route('restaurant.customers.destroy', $walkIn))
            ->assertRedirect(route('restaurant.customers.index'))
            ->assertSessionHas('error', 'Walk-in customer is protected and cannot be deleted.');

        $this->actingAs($user)
            ->delete(route('restaurant.customers.destroy', $customer))
            ->assertRedirect(route('restaurant.customers.index'));

        $this->assertDatabaseMissing('restaurant_customers', [
            'id' => $customer->id,
        ]);
    }

    public function test_customer_only_restaurant_order_can_be_created_without_table(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $customer = RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Counter Guest',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Hot Lemon',
            'qty' => 30,
            'rate' => 80,
            'cost_price' => 35,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.customers.orders.store', $customer), [
                'item_id' => $item->id,
                'qty' => '2',
                'notes' => 'No sugar',
            ])
            ->assertCreated()
            ->assertJsonPath('order.customer_id', $customer->id)
            ->assertJsonPath('order.table_id', null)
            ->assertJsonPath('order.item_name', 'Hot Lemon')
            ->assertJsonPath('customer.id', $customer->id)
            ->assertJsonPath('customer.active_order_count', 1)
            ->assertJsonPath('summary.active_order_count', 1);

        $this->assertDatabaseHas('restaurant_orders', [
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 80,
            'status' => RestaurantOrder::STATUS_PENDING,
            'notes' => 'No sugar',
        ]);
    }

    public function test_customer_only_orders_can_be_billed_without_affecting_table_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Americano',
            'qty' => 50,
            'rate' => 140,
            'cost_price' => 70,
        ]);

        $customer = RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Takeaway Guest',
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table Live',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $tableOrder = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 140,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $customerOrder = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 140,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.customers.bill.store', $customer), [
                'party_id' => $cashParty->id,
                'payments' => [],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 280)
            ->assertJsonPath('customer.id', $customer->id)
            ->assertJsonPath('customer.active_order_count', 0)
            ->assertJsonPath('summary.open_table_count', 1)
            ->assertJsonPath('summary.active_order_count', 1)
            ->assertJsonPath('cleared_order_ids.0', $customerOrder->id);

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $customerOrder->id,
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $tableOrder->id,
            'restaurant_table_id' => $table->id,
            'status' => RestaurantOrder::STATUS_PENDING,
            'sale_id' => null,
        ]);

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);
    }

    public function test_customer_checkout_allows_unserved_active_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Latte',
            'qty' => 25,
            'rate' => 160,
            'cost_price' => 90,
        ]);

        $customer = RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Waiting Guest',
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 160,
            'status' => RestaurantOrder::STATUS_READY,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.customers.bill.store', $customer), [
                'party_id' => $cashParty->id,
                'payments' => [],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 160)
            ->assertJsonPath('customer.active_order_count', 0)
            ->assertJsonPath('cleared_order_ids.0', $order->id);

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);
    }

    public function test_restaurant_and_dashboard_pages_render_customer_ordering_ui(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Walk-in',
            'is_default' => true,
        ]);

        RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 1',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.index'))
            ->assertOk()
            ->assertSeeInOrder(['Customers', 'Tables'])
            ->assertSee('data-restaurant-context-trigger="customers"', false)
            ->assertSee('data-restaurant-context-trigger="tables"', false)
            ->assertSee('data-customer-trigger', false)
            ->assertSee('restaurant-customer-panel', false)
            ->assertSee('data-open-bill-modal="customer:', false)
            ->assertSee('Subtotal')
            ->assertSee('Tip')
            ->assertSee('Grand Total')
            ->assertDontSee('restaurant-service-layout--focused', false);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Quick Customer Order')
            ->assertSee('data-dashboard-restaurant-order-modal', false)
            ->assertSee('data-open-quick-restaurant-order', false)
            ->assertSee('data-open-quick-restaurant-customer', false);
    }

    public function test_restaurant_send_to_bill_is_enabled_for_any_active_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Thukpa',
            'qty' => 30,
            'rate' => 180,
            'cost_price' => 100,
        ]);

        $customer = RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Served Guest',
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Pending Table',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 180,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 180,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $customerHtml = $this->actingAs($user)
            ->get(route('restaurant.index', ['context' => 'customers', 'focus_customer' => $customer->id]))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, preg_match('/<button[^>]*data-bill-action="customer:'.$customer->id.'"[^>]*>/s', $customerHtml, $customerButton));
        $this->assertStringNotContainsString('disabled', $customerButton[0]);

        $tableHtml = $this->actingAs($user)
            ->get(route('restaurant.index', ['context' => 'tables', 'focus_table' => $table->id]))
            ->assertOk()
            ->assertDontSee('Billing is available only after all items are marked as Served.')
            ->getContent();

        $this->assertSame(1, preg_match('/<button[^>]*data-bill-action="'.$table->id.'"[^>]*>/s', $tableHtml, $tableButton));
        $this->assertStringNotContainsString('disabled', $tableButton[0]);
    }

    public function test_kitchen_displays_customer_context_for_customer_only_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $customer = RestaurantCustomer::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Kitchen Guest',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Soup',
            'qty' => 25,
            'rate' => 120,
            'cost_price' => 60,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_customer_id' => $customer->id,
            'restaurant_table_id' => null,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 120,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.kitchen'))
            ->assertOk()
            ->assertSee('Customer')
            ->assertSee('Kitchen Guest')
            ->assertDontSee('Deleted Table');
    }

    public function test_dashboard_quick_access_uses_grouped_sales_and_purchase_shortcuts(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales', 'purchases']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Add Sale')
            ->assertSee('Sales List')
            ->assertSee('Add Purchase')
            ->assertSee('Purchase List')
            ->assertSee('Restaurant')
            ->assertSee('Kitchen')
            ->assertDontSee('Create and track bills')
            ->assertDontSee('Vendor purchase entries');
    }

    public function test_manage_tables_page_shows_restaurant_table_management_and_settings_hides_it(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 0]);
        $this->enableModules($user, ['restaurant', 'sales']);

        RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 9',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.tables.index'))
            ->assertOk()
            ->assertSee('Manage Tables')
            ->assertSee('Restaurant Tables')
            ->assertSee('Table 9')
            ->assertSee('Add Table');

        $this->actingAs($user)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertDontSee('Restaurant Tables')
            ->assertDontSee('Add Table');

        $this->actingAs($user)
            ->get(route('restaurant.index'))
            ->assertOk()
            ->assertDontSee('Add Table')
            ->assertDontSee('Customer / Party')
            ->assertSee('Quick Add Item')
            ->assertSee('Send to Bill')
            ->assertDontSee('>Action<', false)
            ->assertSee('Customers')
            ->assertSee('Tables')
            ->assertSee('data-customer-trigger="', false)
            ->assertSee('data-table-trigger="', false)
            ->assertSee('data-restaurant-context-panel="tables"', false)
            ->assertSee('restaurant-mobile-tabs', false)
            ->assertSee('id="restaurant-bill-modal"', false)
            ->assertSee('class="restaurant-bill-modal"', false)
            ->assertSee('Payment Methods')
            ->assertSee('data-bill-add-payment', false)
            ->assertSee('data-bill-payments', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('hidden', false)
            ->assertSee('cashPartyId', false)
            ->assertSee('defaultCashAccountId', false)
            ->assertSee('id="quick-item-entry-modal"', false)
            ->assertSee('data-item-select-id="restaurant-customer-item-select-', false);

        $this->actingAs($user)
            ->get(route('restaurant.index', ['context' => 'tables']))
            ->assertOk()
            ->assertSee('data-table-trigger="', false)
            ->assertSee('data-customer-trigger="', false)
            ->assertSee('data-restaurant-context-panel="customers"', false)
            ->assertSee('data-item-select-id="restaurant-item-select-', false);
    }

    public function test_restaurant_dashboard_table_context_shows_only_selected_table_workspace(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $firstTable = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 1',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $secondTable = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 2',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.index', ['context' => 'tables']))
            ->assertOk()
            ->assertSee('class="restaurant-table-link is-active"', false)
            ->assertSee('class="restaurant-table-tab is-active"', false)
            ->assertSee("id=\"restaurant-table-{$firstTable->id}\" class=\"restaurant-table-panel is-selected\"", false)
            ->assertSee("id=\"restaurant-table-{$secondTable->id}\" class=\"restaurant-table-panel is-hidden\"", false)
            ->assertSee('function setActiveContext', false)
            ->assertSee('event.preventDefault();', false);
    }

    public function test_restaurant_pages_bootstrap_interactions_after_dom_is_ready(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $this->actingAs($user)
            ->get(route('restaurant.index'))
            ->assertOk()
            ->assertSee("document.addEventListener('DOMContentLoaded', bootstrapRestaurantDashboard", false);

        $this->actingAs($user)
            ->get(route('restaurant.kitchen'))
            ->assertOk()
            ->assertSee("document.addEventListener('DOMContentLoaded', bootstrapRestaurantKitchen", false);
    }

    public function test_cash_party_service_is_idempotent_for_a_tenant(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $first = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $second = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Party::query()->where('tenant_id', $user->tenant_id)->where('is_cash', true)->count());
    }

    public function test_cash_party_cannot_be_deleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 0]);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $this->actingAs($user)
            ->delete(route('parties.destroy', $cashParty))
            ->assertRedirect(route('parties.index'))
            ->assertSessionHas('error', 'CashParty is a protected system party and cannot be deleted.');

        $this->assertDatabaseHas('parties', [
            'id' => $cashParty->id,
            'is_cash' => true,
        ]);
    }

    public function test_non_admin_user_can_create_table_from_manage_tables_page_and_add_restaurant_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 1]);
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Momo',
            'qty' => 50,
            'rate' => 180,
            'cost_price' => 120,
        ]);

        $this->actingAs($user)
            ->post(route('restaurant.tables.store'), [
                'name' => 'Table 1',
                'code' => 'T1',
            ])
            ->assertRedirect(route('restaurant.tables.index'));

        $table = RestaurantTable::query()->where('name', 'Table 1')->firstOrFail();

        $this->actingAs($user)
            ->post(route('restaurant.orders.store', $table), [
                'item_id' => $item->id,
                'qty' => '2',
                'notes' => 'Less spicy',
            ])
            ->assertRedirect(route('restaurant.index', ['context' => 'tables', 'focus_table' => $table->id]));

        $this->assertDatabaseHas('restaurant_orders', [
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 180,
            'status' => RestaurantOrder::STATUS_PENDING,
            'notes' => 'Less spicy',
        ]);

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);
    }

    public function test_non_admin_restaurant_user_can_update_table_from_manage_tables_page(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 1]);
        $this->enableModules($user, ['restaurant']);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table A',
            'code' => 'A1',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.tables.index'))
            ->assertOk()
            ->assertSee('Manage Tables')
            ->assertSee('Table A');

        $this->actingAs($user)
            ->patch(route('restaurant.tables.update', $table), [
                'name' => 'Table Alpha',
                'code' => 'TA',
            ])
            ->assertRedirect(route('restaurant.tables.index'));

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'name' => 'Table Alpha',
            'code' => 'TA',
        ]);
    }

    public function test_sales_create_can_pull_open_orders_from_restaurant_table_without_processing_them(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Burger',
            'qty' => 25,
            'rate' => 250,
            'cost_price' => 180,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 5',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 250,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->get(route('sales.create', ['restaurant_table_id' => $table->id]))
            ->assertOk()
            ->assertSee('Pull from Table')
            ->assertSee('Burger')
            ->assertSee((string) $order->id);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PENDING,
            'sale_id' => null,
        ]);
    }

    public function test_kitchen_can_update_order_status(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Fried Rice',
            'qty' => 50,
            'rate' => 220,
            'cost_price' => 150,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 2',
            'code' => 'T2',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 220,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->patch(route('restaurant.orders.status.update', $order), [
                'status' => RestaurantOrder::STATUS_READY,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_READY,
        ]);

        $this->actingAs($user)
            ->get(route('restaurant.kitchen'))
            ->assertOk()
            ->assertSee('Fried Rice')
            ->assertSee('Ready')
            ->assertDontSee('>Action<', false);
    }

    public function test_restaurant_dashboard_ajax_order_create_returns_json_payload(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Sekuwa',
            'qty' => 25,
            'rate' => 320,
            'cost_price' => 210,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 7',
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.orders.store', $table), [
                'item_id' => $item->id,
                'qty' => '2',
                'notes' => 'No onion',
            ])
            ->assertCreated()
            ->assertJsonPath('order.item_name', 'Sekuwa')
            ->assertJsonPath('order.status', RestaurantOrder::STATUS_PENDING)
            ->assertJsonPath('table.id', $table->id)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_OCCUPIED)
            ->assertJsonPath('table.active_order_count', 1)
            ->assertJsonPath('summary.open_table_count', 1)
            ->assertJsonPath('summary.active_order_count', 1);
    }

    public function test_restaurant_status_update_returns_json_payload(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Thukpa',
            'qty' => 20,
            'rate' => 190,
            'cost_price' => 120,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 8',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 190,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->patchJson(route('restaurant.orders.status.update', $order), [
                'status' => RestaurantOrder::STATUS_CANCELLED,
            ])
            ->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.status', RestaurantOrder::STATUS_CANCELLED)
            ->assertJsonPath('order.is_active', false)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE)
            ->assertJsonPath('table.active_order_count', 0)
            ->assertJsonPath('summary.active_order_count', 0);
    }

    public function test_restaurant_status_update_accepts_post_json_payload(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Post Status Tea',
            'qty' => 20,
            'rate' => 90,
            'cost_price' => 45,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table Post Status',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 90,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.orders.status.update', $order), [
                'status' => RestaurantOrder::STATUS_READY,
            ])
            ->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.status', RestaurantOrder::STATUS_READY)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_OCCUPIED);
    }

    public function test_restaurant_ajax_checkout_without_payment_processes_orders_and_clears_the_table(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Chicken Chili',
            'qty' => 30,
            'rate' => 280,
            'cost_price' => 190,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 10',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $firstOrder = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 280,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $secondOrder = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 280,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payments' => [],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 840)
            ->assertJsonPath('table.id', $table->id)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE)
            ->assertJsonPath('table.active_order_count', 0)
            ->assertJsonPath('summary.active_order_count', 0)
            ->assertJsonPath('cleared_order_ids.0', $firstOrder->id)
            ->assertJsonPath('cleared_order_ids.1', $secondOrder->id);

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'party_id' => $cashParty->id,
            'total' => 840,
        ]);

        $this->assertDatabaseCount('payments', 0);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $firstOrder->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $secondOrder->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);
    }

    public function test_restaurant_ajax_checkout_allows_unserved_table_orders(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Momo',
            'qty' => 30,
            'rate' => 180,
            'cost_price' => 95,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 15',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 180,
            'status' => RestaurantOrder::STATUS_PREPARING,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payments' => [],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 180)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE)
            ->assertJsonPath('cleared_order_ids.0', $order->id);

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);
    }

    public function test_restaurant_ajax_checkout_with_split_payments_creates_multiple_linked_payments(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Counter Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);
        $bankAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'NIC Asia',
            'type' => 'bank',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Pizza Slice',
            'qty' => 40,
            'rate' => 150,
            'cost_price' => 90,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 11',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 150,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payments' => [
                    [
                        'account_id' => $cashAccount->id,
                        'amount' => '120',
                        'cheque_number' => '',
                    ],
                    [
                        'account_id' => $bankAccount->id,
                        'amount' => '180',
                        'cheque_number' => 'TXN-180',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 300)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE);

        $sale = Sale::query()->firstOrFail();
        $payments = Payment::query()->orderBy('id')->get();

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'party_id' => $cashParty->id,
            'account_id' => $cashAccount->id,
            'type' => 'received',
            'amount' => 120,
            'cheque_number' => null,
        ]);

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'party_id' => $cashParty->id,
            'account_id' => $bankAccount->id,
            'type' => 'received',
            'amount' => 180,
            'cheque_number' => 'TXN-180',
        ]);

        $this->assertCount(2, $payments);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);
    }

    public function test_restaurant_ajax_checkout_with_tip_allows_payment_up_to_grand_total(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Tip Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Family Set',
            'qty' => 10,
            'rate' => 1000,
            'cost_price' => 650,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table Tip',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 1000,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'tip_amount' => '100',
                'payments' => [
                    [
                        'account_id' => $cashAccount->id,
                        'amount' => '1100',
                        'cheque_number' => '',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.subtotal', 1000)
            ->assertJsonPath('sale.tip_amount', 100)
            ->assertJsonPath('sale.total', 1100)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE);

        $sale = Sale::query()->with(['items', 'payments'])->firstOrFail();

        $this->assertSame(100.0, (float) $sale->tip_amount);
        $this->assertSame(1000.0, (float) $sale->items->sum('total'));
        $this->assertSame(1100.0, (float) $sale->total);
        $this->assertSame(1100.0, (float) $sale->payments->sum('amount'));

        $this->actingAs($user)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Subtotal')
            ->assertSee('1,000.00')
            ->assertSee('Tip')
            ->assertSee('100.00')
            ->assertSee('Grand Total')
            ->assertSee('1,100.00');
    }

    public function test_restaurant_tip_does_not_increase_collectible_due_when_unpaid(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Partial Tip Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Dinner Set',
            'qty' => 10,
            'rate' => 1000,
            'cost_price' => 650,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table Unpaid Tip',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 1000,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'tip_amount' => '100',
                'payments' => [
                    [
                        'account_id' => $cashAccount->id,
                        'amount' => '900',
                        'cheque_number' => '',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.subtotal', 1000)
            ->assertJsonPath('sale.tip_amount', 100)
            ->assertJsonPath('sale.total', 1000);

        $sale = Sale::query()->with(['items', 'payments'])->firstOrFail();
        app(SaleBalanceService::class)->attachToSale($sale);

        $this->assertSame(100.0, (float) $sale->tip_amount);
        $this->assertSame(1000.0, (float) $sale->total);
        $this->assertSame(900.0, (float) $sale->received_amount);
        $this->assertSame(100.0, (float) $sale->remaining_amount);
        $this->assertSame(100.0, (float) DB::table('ledger')->where('party_id', $cashParty->id)->sum(DB::raw('dr_amount - cr_amount')));

        $this->actingAs($user)
            ->get(route('sales.show', $sale))
            ->assertOk()
            ->assertSee('Grand Total')
            ->assertSee('1,100.00')
            ->assertSee('Due 100.00');

        $this->actingAs($user)
            ->get(route('sales.index', ['party_id' => $cashParty->id]))
            ->assertOk()
            ->assertSee('1,100.00');
    }

    public function test_restaurant_ajax_checkout_with_partial_split_payment_is_allowed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Front Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);
        $bankAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Mobile Bank',
            'type' => 'bank',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Burger Combo',
            'qty' => 20,
            'rate' => 200,
            'cost_price' => 120,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 12',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 200,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payments' => [
                    [
                        'account_id' => $cashAccount->id,
                        'amount' => '120',
                        'cheque_number' => '',
                    ],
                    [
                        'account_id' => $bankAccount->id,
                        'amount' => '80',
                        'cheque_number' => 'BANK-80',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 400)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE);

        $sale = Sale::query()->with('payments')->firstOrFail();

        $this->assertSame(400.0, (float) $sale->total);
        $this->assertSame(200.0, (float) $sale->payments->sum('amount'));
        $this->assertCount(2, $sale->payments);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);
    }

    public function test_restaurant_ajax_checkout_treats_payment_above_subtotal_as_tip(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Counter Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);
        $bankAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Global IME',
            'type' => 'bank',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Pasta',
            'qty' => 15,
            'rate' => 150,
            'cost_price' => 80,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 14',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 150,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payments' => [
                    [
                        'account_id' => $cashAccount->id,
                        'amount' => '200',
                        'cheque_number' => '',
                    ],
                    [
                        'account_id' => $bankAccount->id,
                        'amount' => '150',
                        'cheque_number' => 'BANK-150',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.subtotal', 300)
            ->assertJsonPath('sale.tip_amount', 50)
            ->assertJsonPath('sale.total', 350)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE);

        $sale = Sale::query()->with('payments')->firstOrFail();

        $this->assertSame(50.0, (float) $sale->tip_amount);
        $this->assertSame(350.0, (float) $sale->total);
        $this->assertSame(350.0, (float) $sale->payments->sum('amount'));

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);
    }

    public function test_restaurant_ajax_checkout_with_legacy_single_payment_payload_still_works(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $cashParty = app(CashPartyService::class)->ensureTenantCashParty($user->tenant_id);
        $cashAccount = Account::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Legacy Cash',
            'type' => 'cash',
            'opening_balance' => 0,
            'opening_balance_side' => 'dr',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Milk Tea',
            'qty' => 40,
            'rate' => 100,
            'cost_price' => 60,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 13',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 100,
            'status' => RestaurantOrder::STATUS_SERVED,
        ]);

        $this->actingAs($user)
            ->postJson(route('restaurant.tables.bill.store', $table), [
                'party_id' => $cashParty->id,
                'payment' => [
                    'account_id' => $cashAccount->id,
                    'amount' => '150',
                    'cheque_number' => 'LEGACY-1',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('sale.total', 200)
            ->assertJsonPath('table.status', RestaurantTable::STATUS_AVAILABLE);

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('payments', [
            'sale_id' => $sale->id,
            'party_id' => $cashParty->id,
            'account_id' => $cashAccount->id,
            'type' => 'received',
            'amount' => 150,
            'cheque_number' => 'LEGACY-1',
        ]);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $order->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);
    }

    public function test_saving_sale_with_pulled_table_orders_marks_them_processed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $party = Party::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Walk In Customer',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Chowmein',
            'qty' => 40,
            'rate' => 200,
            'cost_price' => 130,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 3',
            'code' => 'T3',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $processedCandidate = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 2,
            'rate' => 200,
            'status' => RestaurantOrder::STATUS_READY,
        ]);

        $cancelledOrder = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 200,
            'status' => RestaurantOrder::STATUS_CANCELLED,
        ]);

        $this->actingAs($user)
            ->post(route('sales.store'), [
                'party_id' => $party->id,
                'date_bs' => DateHelper::getCurrentBS(),
                'restaurant_table_id' => $table->id,
                'restaurant_order_ids' => [$processedCandidate->id],
                'items' => [
                    [
                        'line_type' => 'item',
                        'item_id' => $item->id,
                        'qty' => 2,
                        'rate' => 200,
                    ],
                ],
                'payments' => [],
            ])
            ->assertRedirect(route('sales.create'))
            ->assertSessionHas('success');

        $sale = Sale::query()->firstOrFail();

        $this->assertDatabaseHas('sales', [
            'id' => $sale->id,
            'party_id' => $party->id,
            'total' => 400,
        ]);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $processedCandidate->id,
            'status' => RestaurantOrder::STATUS_PROCESSED,
            'sale_id' => $sale->id,
        ]);

        $this->assertDatabaseHas('restaurant_orders', [
            'id' => $cancelledOrder->id,
            'status' => RestaurantOrder::STATUS_CANCELLED,
            'sale_id' => null,
        ]);

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
            'status' => RestaurantTable::STATUS_AVAILABLE,
        ]);
    }

    public function test_sale_save_fails_if_pulled_restaurant_orders_were_already_processed(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->enableModules($user, ['restaurant', 'sales']);

        $party = Party::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Restaurant Customer',
        ]);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Pasta',
            'qty' => 15,
            'rate' => 300,
            'cost_price' => 200,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 6',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        $order = RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 300,
            'status' => RestaurantOrder::STATUS_PROCESSED,
        ]);

        $this->actingAs($user)
            ->from(route('sales.create', ['restaurant_table_id' => $table->id]))
            ->post(route('sales.store'), [
                'party_id' => $party->id,
                'date_bs' => DateHelper::getCurrentBS(),
                'restaurant_table_id' => $table->id,
                'restaurant_order_ids' => [$order->id],
                'items' => [
                    [
                        'line_type' => 'item',
                        'item_id' => $item->id,
                        'qty' => 1,
                        'rate' => 300,
                    ],
                ],
                'payments' => [],
            ])
            ->assertRedirect(route('sales.create', ['restaurant_table_id' => $table->id]))
            ->assertSessionHasErrors('restaurant_order_ids');

        $this->assertDatabaseCount('sales', 0);
    }

    public function test_table_with_active_orders_cannot_be_deleted(): void
    {
        /** @var User $user */
        $user = User::factory()->create(['role' => 1]);
        $this->enableModules($user, ['restaurant']);

        $item = Item::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Pizza',
            'qty' => 30,
            'rate' => 500,
            'cost_price' => 350,
        ]);

        $table = RestaurantTable::query()->create([
            'tenant_id' => $user->tenant_id,
            'name' => 'Table 4',
            'status' => RestaurantTable::STATUS_OCCUPIED,
        ]);

        RestaurantOrder::query()->create([
            'tenant_id' => $user->tenant_id,
            'restaurant_table_id' => $table->id,
            'item_id' => $item->id,
            'qty' => 1,
            'rate' => 500,
            'status' => RestaurantOrder::STATUS_PENDING,
        ]);

        $this->actingAs($user)
            ->delete(route('restaurant.tables.destroy', $table))
            ->assertRedirect(route('restaurant.tables.index'))
            ->assertSessionHas('error', 'This table has active restaurant orders and cannot be deleted.');

        $this->assertDatabaseHas('restaurant_tables', [
            'id' => $table->id,
        ]);
    }

    private function enableModules(User $user, array $modules): void
    {
        DB::table('tenant_modules')->insert(
            collect($modules)
                ->unique()
                ->map(fn (string $module) => [
                    'tenant_id' => $user->tenant_id,
                    'module_key' => $module,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
                ->all()
        );
    }
}
