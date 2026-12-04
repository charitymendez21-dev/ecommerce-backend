<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AdminDashboardReportsUsersTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_totals_boundaries_zero_fill_top_products_and_low_stock_are_correct(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 00:00:00', 'Asia/Manila'));
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $category = $this->category();
        $popular = $this->product($category, ['name' => 'Popular', 'stock_quantity' => 1, 'low_stock_threshold' => 2]);
        $other = $this->product($category, ['name' => 'Other']);
        $inactive = $this->product($category, ['status' => 'inactive', 'stock_quantity' => 0]);
        $deleted = $this->product($category, ['stock_quantity' => 0]);
        $deleted->delete();

        $this->order($customer, $popular, 'pending', '2026-03-15 23:59:00', 3, 10);
        $this->order($customer, $other, 'delivered', '2026-03-15 00:00:00', 1, 25);
        $this->order($customer, $other, 'cancelled', '2026-03-15 10:00:00', 20, 900);
        $this->order($customer, $popular, 'processing', '2026-02-01 11:00:00', 2, 20);
        $this->order($customer, $other, 'processing', '2026-03-16 00:00:00', 1, 20);
        $this->actingAs($admin);
        $this->getJson('/api/admin/dashboard?months=3')
            ->assertOk()
            ->assertJsonPath('data.widgets.total_users', 1)
            ->assertJsonPath('data.widgets.total_products', 3)
            ->assertJsonPath('data.widgets.total_orders', 5)
            ->assertJsonPath('data.widgets.sales_today', 35)
            ->assertJsonPath('data.widgets.sales_this_month', 35)
            ->assertJsonPath('data.monthly_sales.0.label', '2026-01')
            ->assertJsonPath('data.monthly_sales.0.total', 0)
            ->assertJsonPath('data.monthly_sales.1.label', '2026-02')
            ->assertJsonPath('data.monthly_sales.1.total', 20)
            ->assertJsonPath('data.monthly_sales.2.label', '2026-03')
            ->assertJsonPath('data.monthly_sales.2.total', 35)
            ->assertJsonPath('data.top_products.0.name', 'Popular')
            ->assertJsonPath('data.top_products.0.quantity', 5)
            ->assertJsonPath('data.low_stock_products.0.id', $popular->id)
            ->assertJsonPath('data.generated_at', '2026-03-15T00:00:00+08:00');
        $lowStockIds = array_column(
            $this->getJson('/api/admin/dashboard?months=3')->json('data.low_stock_products'),
            'id',
        );
        $this->assertNotContains($inactive->id, $lowStockIds);
        $this->assertNotContains($deleted->id, $lowStockIds);
        $this->getJson('/api/admin/products?low_stock=1&per_page=100')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $popular->id);
    }

    public function test_report_summaries_match_sql_rows_and_date_range_validation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 12:00:00', 'Asia/Manila'));
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $category = $this->category();
        $brand = Brand::create(['name' => 'Acme', 'slug' => 'acme']);
        $product = $this->product($category, ['brand_id' => $brand->id, 'stock_quantity' => 3]);
        $inactiveLowStock = $this->product($category, [
            'status' => 'inactive',
            'stock_quantity' => 1,
            'low_stock_threshold' => 3,
        ]);
        $deletedProduct = $this->product($category, ['stock_quantity' => 0]);
        $deletedProduct->delete();
        $this->order($customer, $product, 'delivered', '2026-03-10 09:00:00', 2, 50);
        Review::create(['product_id' => $product->id, 'user_id' => $customer->id, 'rating' => 5, 'comment' => 'Good']);
        InventoryLog::create([
            'product_id' => $product->id,
            'user_id' => $admin->id,
            'change' => -2,
            'quantity_before' => 5,
            'quantity_after' => 3,
            'reason' => 'test',
        ]);
        $this->actingAs($admin);

        $sales = $this->getJson('/api/admin/reports/sales?date_from=2026-03-01&date_to=2026-03-31')
            ->assertOk()->assertJsonPath('summary.order_count', 1)->assertJsonPath('summary.grand_total', 50)->json();
        $this->assertEquals(50, $sales['data'][0]['grand_total']);
        $productReport = $this->getJson('/api/admin/reports/product?category='.$category->id)->assertOk()->json();
        $this->assertSame(2, $productReport['summary']['units_sold']);
        $this->assertEquals(50, $productReport['summary']['revenue']);
        $this->assertSame(2, $productReport['data'][0]['units_sold']);
        $this->assertEquals(5, $productReport['data'][0]['average_rating']);
        $this->assertSame(1, $productReport['data'][0]['reviews_count']);
        $inventory = $this->getJson('/api/admin/reports/inventory')->assertOk()->json();
        $this->assertSame(4, $inventory['summary']['total_units']);
        $this->assertSame(1, $inventory['summary']['low_stock_count']);
        $this->assertFalse($inactiveLowStock->isLowStock());
        $inventoryRows = collect($inventory['data'])->keyBy('id');
        $this->assertSame('OK', $inventoryRows[$inactiveLowStock->id]['status_flag']);
        $this->assertArrayNotHasKey($deletedProduct->id, $inventoryRows->all());
        $customerReport = $this->getJson('/api/admin/reports/customer?date_scope=orders&date_from=2026-03-01&date_to=2026-03-31')
            ->assertOk()->json();
        $this->assertSame(1, $customerReport['summary']['total_customers']);
        $this->assertSame(1, $customerReport['summary']['customers_with_orders']);
        $this->assertEquals(50, $customerReport['summary']['total_revenue']);

        $this->getJson('/api/admin/reports/sales?date_from=2025-01-01&date_to=2026-03-15')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
        $this->getJson('/api/admin/reports/sales?date_from=invalid&date_to=also-invalid')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['date_from', 'date_to']);
        $this->getJson('/api/admin/reports/sales?date_from=2026-03-01%2012%3A00%3A00')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_from');
        $this->getJson('/api/admin/reports/sales?date_from=2026-03-20&date_to=2026-03-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date_to');
    }

    public function test_report_exports_have_file_headers_and_excel_contains_headings_and_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $category = $this->category();
        $product = $this->product($category);
        $this->order($customer, $product, 'delivered', '2026-03-10 09:00:00', 2, 50);
        $this->actingAs($admin);

        $pdf = $this->get('/api/admin/reports/sales/export?format=pdf&date_from=2026-03-01&date_to=2026-03-31');
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertStringContainsString('sales-report_2026-03-01_to_2026-03-31.pdf', $pdf->headers->get('content-disposition'));

        $xlsx = $this->get('/api/admin/reports/sales/export?format=xlsx&date_from=2026-03-01&date_to=2026-03-31');
        $xlsx->assertOk();
        $this->assertStringContainsString(
            'sales-report_2026-03-01_to_2026-03-31.xlsx',
            $xlsx->headers->get('content-disposition'),
        );
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $xlsx->headers->get('content-type'),
        );
        $temporaryFile = tempnam(sys_get_temp_dir(), 'report-export-');
        try {
            file_put_contents($temporaryFile, file_get_contents($xlsx->baseResponse->getFile()->getPathname()));
            $spreadsheet = IOFactory::load($temporaryFile);
            $sheet = $spreadsheet->getSheetByName('Report Data');
            $this->assertNotNull($sheet);
            $this->assertSame('Order Number', $sheet->getCell('A1')->getValue());
            $this->assertStringStartsWith('ORD-TEST-', $sheet->getCell('A2')->getValue());
            $this->assertSame(2, $sheet->getHighestDataRow());
            $this->assertStringContainsString('₱', $sheet->getStyle('F2')->getNumberFormat()->getFormatCode());
            $summarySheet = $spreadsheet->getSheetByName('Summary');
            $this->assertNotNull($summarySheet);
            $this->assertContains('₱ 50.00', collect($summarySheet->toArray())->flatten()->all());
        } finally {
            @unlink($temporaryFile);
        }

        foreach (['product', 'inventory', 'customer'] as $type) {
            foreach (['pdf', 'xlsx'] as $format) {
                $response = $this->get("/api/admin/reports/{$type}/export?format={$format}");
                $response->assertOk();
                $expectedType = $format === 'pdf'
                    ? 'application/pdf'
                    : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
                $this->assertSame($expectedType, $response->headers->get('content-type'));
                $this->assertStringContainsString("{$type}-report_", $response->headers->get('content-disposition'));
                $this->assertStringEndsWith(".{$format}", $response->headers->get('content-disposition'));
            }
        }
    }

    public function test_customers_are_forbidden_from_admin_dashboard_reports_and_users(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/admin/dashboard')->assertForbidden();
        $this->getJson('/api/admin/reports/sales')->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_admin_self_and_last_active_admin_protections_and_blocked_sessions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $this->actingAs($admin);

        $this->putJson("/api/admin/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'admin',
            'is_active' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('user');
        $this->deleteJson("/api/admin/users/{$admin->id}")->assertUnprocessable();
        $this->putJson("/api/admin/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'customer',
            'is_active' => true,
        ])->assertUnprocessable();
        $this->patchJson("/api/admin/users/{$customer->id}/toggle-active", ['is_active' => false])->assertOk();
        $this->actingAs($customer->fresh());
        $this->getJson('/api/user')->assertForbidden();
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/login',
        ])->postJson('/api/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_admin_user_crud_filters_and_profile_never_expose_passwords(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = $this->category();
        $product = $this->product($category);
        $this->actingAs($admin);

        $created = $this->postJson('/api/admin/users', [
            'name' => 'Report Customer',
            'email' => 'report-customer@example.test',
            'role' => 'customer',
            'is_active' => true,
            'password' => 'strong-password',
            'password_confirmation' => 'strong-password',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'customer')
            ->assertJsonMissingPath('data.password')
            ->json('data');
        $customer = User::findOrFail($created['id']);
        $order = $this->order($customer, $product, 'delivered', now()->toDateTimeString(), 1, 25);

        $this->getJson('/api/admin/users?search=report-customer&role=customer&status=active')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.orders_count', 1);
        $this->getJson("/api/admin/users/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Report Customer')
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.id', $order->id)
            ->assertJsonMissingPath('data.password');

        $this->putJson("/api/admin/users/{$customer->id}", [
            'name' => 'Updated Customer',
            'email' => 'report-customer@example.test',
            'role' => 'customer',
            'is_active' => true,
        ])->assertOk()->assertJsonPath('data.name', 'Updated Customer');
        $this->deleteJson("/api/admin/users/{$customer->id}")->assertOk();
        $this->assertSoftDeleted('users', ['id' => $customer->id]);
        $this->patchJson("/api/admin/users/{$customer->id}/restore")->assertOk()
            ->assertJsonPath('data.deleted_at', null);
    }

    private function category(): Category
    {
        return Category::create(['name' => 'Test Category', 'slug' => 'test-category', 'status' => 'active']);
    }

    private function product(Category $category, array $overrides = []): Product
    {
        static $counter = 1;
        $id = $counter++;

        return Product::create([
            'name' => "Test Product {$id}",
            'slug' => "test-product-{$id}",
            'sku' => "TEST-{$id}",
            'category_id' => $category->id,
            'price' => 25,
            'stock_quantity' => 10,
            'low_stock_threshold' => 3,
            'status' => 'active',
            ...$overrides,
        ]);
    }

    private function order(User $customer, Product $product, string $status, string $createdAt, int $quantity, float $grandTotal): Order
    {
        $order = Order::create([
            'order_number' => 'ORD-TEST-'.uniqid(),
            'user_id' => $customer->id,
            'status' => $status,
            'total' => $grandTotal,
            'subtotal' => $grandTotal,
            'shipping_fee' => 0,
            'tax' => 0,
            'grand_total' => $grandTotal,
            'payment_status' => 'paid',
            'payment_method' => 'cod',
        ]);
        DB::table('orders')->where('id', $order->id)->update([
            'created_at' => Carbon::parse($createdAt, 'Asia/Manila')->toDateTimeString(),
            'updated_at' => Carbon::parse($createdAt, 'Asia/Manila')->toDateTimeString(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => $quantity,
            'unit_price' => $grandTotal / $quantity,
            'line_total' => $grandTotal,
        ]);

        return $order;
    }
}
