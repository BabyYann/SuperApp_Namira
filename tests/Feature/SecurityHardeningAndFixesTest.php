<?php

use App\Models\EmployeeAttendance;
use App\Models\User;
use App\Modules\Sarpar\Models\Inventory;
use App\Modules\SPMB\Models\SpmbSetting;
use App\Modules\SPMB\Services\SpmbSdKraksaanFeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('unifies canonical global roles and blocks unauthorized X-Active-Unit API spoofing', function () {
    $unitA = createUnit(['name' => 'SD Namira', 'code' => 'SD']);
    $unitB = createUnit(['name' => 'SMP Namira', 'code' => 'SMP']);

    $unitStaff = createUserWithRole('admin_unit', $unitA->id);
    $pembina = createUserWithRole('pembina_yayasan');

    expect($unitStaff->hasGlobalRole())->toBeFalse()
        ->and($unitStaff->canAccessUnit($unitA->id))->toBeTrue()
        ->and($unitStaff->canAccessUnit($unitB->id))->toBeFalse()
        ->and($pembina->hasGlobalRole())->toBeTrue()
        ->and($pembina->canAccessUnit($unitB->id))->toBeTrue();

    // Unit-scoped user cannot spoof X-Active-Unit header for another unit via Sanctum API
    Sanctum::actingAs($unitStaff);
    $this->withHeader('X-Active-Unit', (string) $unitB->id)
        ->getJson('/api/dashboard')
        ->assertForbidden();

    // Same user can access their own unit via header
    $this->withHeader('X-Active-Unit', (string) $unitA->id)
        ->getJson('/api/dashboard')
        ->assertOk();

    // Pembina Yayasan can switch units on web using unified canAccessUnit()
    $this->actingAs($pembina)
        ->post(route('yayasan.switch-unit'), ['unit_id' => $unitB->id])
        ->assertRedirect();
    expect((int) session('active_unit_id'))->toBe($unitB->id);
});

it('renders real Sarpar inventory totals and today employee attendance on Pembina Dashboard', function () {
    $unitSD = createUnit(['name' => 'SD Namira', 'code' => 'SD']);
    $unitSMP = createUnit(['name' => 'SMP Namira', 'code' => 'SMP']);

    $pembina = createUserWithRole('pembina_yayasan');
    $teacherSD = createUserWithRole('teacher', $unitSD->id);

    Inventory::create([
        'unit_id' => $unitSD->id,
        'code' => 'YYS-SD-001',
        'name' => 'Proyektor SD',
        'quantity' => 2,
        'unit_price' => 3500000,
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);

    // Disposed asset must be excluded from active valuation
    Inventory::create([
        'unit_id' => $unitSD->id,
        'code' => 'YYS-SD-002',
        'name' => 'Printer Rusak',
        'quantity' => 1,
        'unit_price' => 1500000,
        'condition' => 'rusak_berat',
        'status' => 'dihapus',
    ]);

    // Other unit asset must not bleed when unit_id filter is applied
    Inventory::create([
        'unit_id' => $unitSMP->id,
        'code' => 'YYS-SMP-001',
        'name' => 'Laptop Lab SMP',
        'quantity' => 3,
        'unit_price' => 5000000,
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);

    EmployeeAttendance::create([
        'user_id' => $teacherSD->id,
        'date' => now('Asia/Jakarta')->toDateString(),
        'check_in_time' => '07:05:00',
        'status' => 'present',
    ]);

    $response = $this->actingAs($pembina)
        ->get(route('yayasan.pembina.dashboard', ['unit_id' => $unitSD->id]));

    $response->assertOk();
    $kpi = $response->original->getData()['page']['props']['kpi'];

    expect($kpi['totalAssetCount'])->toBe(2)
        ->and((float) $kpi['totalAssetValue'])->toBe(7000000.0)
        ->and($kpi['todayAttendanceCount'])->toBe(1)
        ->and((float) $kpi['attendancePercentage'])->toBeGreaterThan(0);
});

it('schedules journal:send-reminders in Laravel console schedule', function () {
    $commands = collect(Schedule::events())->map(fn ($event) => $event->command)->implode(' ');

    expect($commands)->toContain('attendance:auto-alpha')
        ->and($commands)->toContain('journal:send-reminders');
});

it('initializes SD Namira Kraksaan SPMB default admission fee to official TP 2027/2028 Putra total', function () {
    $unitSD = createUnit(['name' => 'SD Namira', 'code' => 'SD']);
    $superAdmin = createUserWithRole('super_admin_yayasan');

    $this->actingAs($superAdmin)
        ->get(route('spmb.admin.settings', ['unit_id' => $unitSD->id]))
        ->assertOk();

    $setting = SpmbSetting::where('unit_id', $unitSD->id)->first();
    expect($setting)->not->toBeNull()
        ->and((float) $setting->admission_fee_total)->toBe((float) SpmbSdKraksaanFeeService::TOTAL_PUTRA);
});
