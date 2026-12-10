<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Order;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class ReportDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_periods_resolve_to_inclusive_dates_and_ignore_rider(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2028-03-03 12:00'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_super_admin' => true]));
        foreach ([
            [['period' => 'day', 'day' => '2028-02-29'], '2028-02-29', '2028-02-29'],
            [['period' => 'month', 'month' => '2028-02'], '2028-02-01', '2028-02-29'],
            [[], '2028-02-26', '2028-03-03'],
            [['period' => 'custom', 'date_from' => '2027-12-31', 'date_to' => '2028-01-02'], '2027-12-31', '2028-01-02'],
        ] as [$query, $from, $to]) {
            $this->get(route('admin.reports.show', ['report' => 'daily', 'rider_id' => 98765] + $query))
                ->assertOk()->assertSee('Generate report')->assertDontSee('name="rider_id"', false)
                ->assertViewHas('filters', fn ($filters) => $filters['date_from'] === $from
                    && $filters['date_to'] === $to && $filters['rider_id'] === null);
        }
        $this->get(route('admin.reports.show', ['report' => 'daily', 'period' => 'month', 'month' => '2028-13']))
            ->assertSessionHasErrors('month');
    }

    public function test_rider_activity_and_customer_products_are_reported(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $rider = Rider::create(['user_id' => User::factory()->create(['role' => 'rider'])->id, 'status' => 'active']);
        $base = [
            'customer_name' => 'Repeat customer', 'customer_phone' => '0500123456',
            'pickup_address' => 'Shop', 'destination_address' => 'Home',
            'payment_type' => Order::PAYMENT_COD, 'currency' => 'SAR', 'total' => 100,
            'assigned_rider_id' => $rider->id, 'created_by' => $admin->id,
        ];
        $old = Order::create($base + ['status' => Order::STATUS_COMPLETED, 'completed_at' => now(),
            'created_at' => now()->subMonth()]);
        $old->forceFill(['created_at' => now()->subMonth()])->save();
        $old->items()->create(['name' => 'Perfume', 'quantity' => 2, 'unit_price' => 50, 'line_total' => 100]);
        $current = Order::create($base + ['status' => Order::STATUS_COMPLETED, 'completed_at' => now()]);
        $current->items()->create(['name' => 'Perfume', 'quantity' => 3, 'unit_price' => 30, 'line_total' => 90]);
        Order::create($base + ['status' => Order::STATUS_CANCELLED]);
        $this->actingAs($admin)->get(route('admin.reports.show', ['report' => 'riders', 'rider_id' => $rider->id]))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->first()[4] === 2 && $rows->first()[6] === 1);
        $this->get(route('admin.reports.show', ['report' => 'customers', 'rider_id' => 999999]))
            ->assertOk()->assertDontSee('name="rider_id"', false)
            ->assertViewHas('rows', fn ($rows) => $rows->first()[3] === 2 && $rows->first()[6] === 1 && $rows->first()[9] === 3);
        $this->get(route('admin.reports.show', ['report' => 'orders', 'status' => Order::STATUS_COMPLETED]))
            ->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 1);
        foreach (['customers', 'orders', 'riders'] as $report) {
            $this->get(route('admin.reports.show', ['report' => $report, 'period' => 'month', 'month' => today()->format('Y-m')]))
                ->assertOk()->assertViewHas('filters', fn ($filters) => $filters['date_from'] === today()->startOfMonth()->toDateString());
        }
    }

    public function test_reports_download_valid_pdfs_and_workbooks_with_permission_checks(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $city = City::create(['name' => 'Report test city', 'is_active' => true]);
        $rider = Rider::create(['user_id' => User::factory()->create(['role' => 'rider'])->id, 'status' => 'active']);
        $reportFilters = ['city_id' => $city->id, 'rider_id' => $rider->id];
        $day = today()->toDateString();

        $order = [
            'customer_name' => '=1+1',
            'customer_phone' => '0500123456',
            'pickup_address' => 'Shop',
            'destination_address' => 'Delivery address',
            'payment_type' => Order::PAYMENT_COD,
            'currency' => 'SAR',
            'prepaid_amount' => 40,
            'total' => 100,
            'city_id' => $city->id,
            'assigned_rider_id' => $rider->id,
            'created_by' => $admin->id,
        ];
        Order::create($order + ['status' => Order::STATUS_COMPLETED, 'completed_at' => now()]);
        Order::create($order + ['status' => Order::STATUS_CANCELLED]);

        $this->actingAs($admin)->get(route('admin.reports', $reportFilters))->assertOk()
            ->assertSee('Sales analysis')->assertSee('Customer overview');
        foreach (array_keys(config('admin_reports')) as $report) {
            $this->get(route('admin.reports.show', ['report' => $report] + $reportFilters))
                ->assertOk()->assertSee('Report preview')->assertSee('Download PDF')->assertSee('Download Excel');
            $pdf = $this->get(route('admin.reports.download', ['report' => $report, 'format' => 'pdf'] + $reportFilters))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $excel = $this->get(route('admin.reports.download', ['report' => $report, 'format' => 'xlsx'] + $reportFilters))
                ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringContainsString('.xlsx', $excel->headers->get('Content-Disposition'));

            $path = tempnam(sys_get_temp_dir(), 'almonal-report-');
            try {
                file_put_contents($path, $excel->streamedContent());
                $workbook = (new Xlsx)->load($path);
                $sheet = $workbook->getActiveSheet();
                $this->assertSame(config("admin_reports.{$report}.title"), $sheet->getTitle());
                $this->assertSame(config("admin_reports.{$report}.columns.0"), $sheet->getCell(in_array($report, ['daily', 'customers'], true) ? 'A6' : ($report === 'orders' ? 'A8' : 'A7'))->getValue());
                if ($report === 'daily') {
                    $this->assertSame([$day, 'SAR', 1, 100.0, 40.0, 60.0], array_map(
                        fn ($i, $value) => $i >= 3 ? (float) $value : $value,
                        range(0, 5),
                        $sheet->rangeToArray('A7:F7', null, false, false)[0],
                    ));
                }
                if ($report === 'orders') {
                    $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C9')->getDataType());
                    $this->assertSame('=1+1', $sheet->getCell('C9')->getValue());
                    $this->assertSame('0500123456', $sheet->getCell('D9')->getValue());
                }
                $workbook->disconnectWorksheets();
            } finally {
                unlink($path);
            }
        }

        $operator = User::factory()->create(['role' => 'admin', 'permissions' => ['reports.access', 'reports.orders']]);
        $this->actingAs($operator)->get(route('admin.reports'))->assertOk()
            ->assertSee('Order register')->assertDontSee('Sales analysis');
        $this->get(route('admin.reports.show', 'daily'))->assertForbidden();
        $this->get(route('admin.reports.download', ['daily', 'pdf']))->assertForbidden();
        $this->get(route('admin.reports.download', ['orders', 'csv']))->assertNotFound();
    }
}
