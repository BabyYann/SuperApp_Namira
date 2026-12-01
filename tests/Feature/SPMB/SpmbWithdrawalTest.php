<?php

use App\Models\User;
use App\Modules\SPMB\Models\SpmbApplicant;
use App\Modules\SPMB\Models\SpmbSetting;
use App\Modules\Yayasan\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    createRole('super_admin_yayasan');
    createRole('panitia_spmb');
    createRole('orang_tua');

    $this->sdKraksaan = Unit::firstOrCreate(
        ['code' => 'SD'],
        ['name' => 'SD Namira', 'level' => 'SD', 'category' => 'formal']
    );

    SpmbSetting::updateOrCreate(
        ['unit_id' => $this->sdKraksaan->id],
        [
            'name' => 'SPMB SD Namira Kraksaan',
            'academic_year' => '2027/2028',
            'quota' => 80,
            'registration_fee' => 250000,
            'admission_fee_total' => 8500000,
            'min_down_payment_percentage' => 60,
            'selection_date' => '2026-12-05',
            'announcement_released' => false,
            'is_active' => true,
        ]
    );

    $this->admin = User::factory()->create();
    $this->admin->assignRole('super_admin_yayasan');
});

it('allows panitia to mark a paid in-process SD applicant as withdrawn, frees active quota, preserves payment archive, and supports restore', function () {
    $parent = User::factory()->create();
    $parent->assignRole('orang_tua');

    $verifiedAt = now()->subDays(3);

    $applicant = SpmbApplicant::create([
        'registration_number' => 'IND-SDN-26901',
        'unit_id' => $this->sdKraksaan->id,
        'user_id' => $parent->id,
        'academic_year' => '2027/2028',
        'category' => 'eksternal_umum',
        'is_inden' => true,
        'status' => 'scheduled',
        'registration_payment_proof' => 'spmb/sd-namira/IND-SDN-26901/BUKTI_BAYAR.jpg',
        'registration_payment_verified_at' => $verifiedAt,
        'observation_date' => '2026-12-05',
        'full_name' => 'Calon Siswa Mundur',
        'gender' => 'L',
        'parent_phone' => '081234560901',
    ]);

    SpmbApplicant::create([
        'registration_number' => 'IND-SDN-26902',
        'unit_id' => $this->sdKraksaan->id,
        'academic_year' => '2027/2028',
        'category' => 'internal_tk',
        'is_inden' => true,
        'status' => 'scheduled',
        'full_name' => 'Calon Siswa Aktif',
        'gender' => 'P',
        'parent_phone' => '081234560902',
    ]);

    // Mark as withdrawn
    $this->actingAs($this->admin)
        ->post(route('spmb.admin.withdraw', $applicant->id), [
            'withdrawal_reason' => 'Diterima di sekolah lain',
            'withdrawal_notes' => 'Orang tua konfirmasi via WA.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $applicant->refresh();

    expect($applicant->status)->toBe('withdrawn')
        ->and($applicant->status_before_withdrawal)->toBe('scheduled')
        ->and($applicant->status_label)->toBe('Mengundurkan Diri')
        ->and($applicant->withdrawal_reason)->toBe('Diterima di sekolah lain')
        ->and($applicant->withdrawal_notes)->toBe('Orang tua konfirmasi via WA.')
        ->and($applicant->withdrawn_at)->not->toBeNull()
        ->and($applicant->withdrawn_by)->toBe($this->admin->id)
        // Payment archive remains intact (non-refundable)
        ->and($applicant->registration_payment_proof)->toBe('spmb/sd-namira/IND-SDN-26901/BUKTI_BAYAR.jpg')
        ->and($applicant->registration_payment_verified_at)->not->toBeNull();

    // Admin index stats: active total = 1 (quota freed!), withdrawn = 1, remaining_quota = 79
    $this->actingAs($this->admin)
        ->get(route('spmb.admin.index', ['unit_id' => $this->sdKraksaan->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total', 1)
            ->where('stats.withdrawn', 1)
            ->where('stats.remaining_quota', 79)
        );

    // Public SD registration page counts only active applicants
    $this->get(route('spmb.register.sd'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('totalApplicants', 1)
        );

    // Parent portal hides fee guide & internal notes, blocks card PDF & profile edits
    $this->actingAs($parent)
        ->get(route('spmb.applicant.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applicant.status', 'withdrawn')
            ->where('applicant.withdrawal_reason', 'Diterima di sekolah lain')
            ->missing('applicant.withdrawal_notes')
            ->where('sdKraksaanFeeGuide', null)
        );

    $this->actingAs($parent)
        ->get(route('spmb.applicant.print-card', $applicant->id))
        ->assertForbidden();

    $this->actingAs($parent)
        ->get(route('spmb.applicant.print-fee-guide', $applicant->id))
        ->assertForbidden();

    // Workflow mutations are guarded while withdrawn
    $this->actingAs($this->admin)
        ->post(route('spmb.admin.save-evaluation', $applicant->id), [
            'evaluation_result' => 'accepted',
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($applicant->fresh()->status)->toBe('withdrawn');

    // Restore back to previous status ('scheduled')
    $this->actingAs($this->admin)
        ->post(route('spmb.admin.restore', $applicant->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    $applicant->refresh();

    expect($applicant->status)->toBe('scheduled')
        ->and($applicant->withdrawn_at)->toBeNull()
        ->and($applicant->withdrawal_reason)->toBeNull()
        ->and($applicant->restored_at)->not->toBeNull()
        ->and($applicant->restored_by)->toBe($this->admin->id);

    // Quota occupied again after restore (active total = 2)
    $this->actingAs($this->admin)
        ->get(route('spmb.admin.index', ['unit_id' => $this->sdKraksaan->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stats.total', 2)
            ->where('stats.withdrawn', 0)
            ->where('stats.remaining_quota', 78)
        );
});

it('forbids withdrawing an applicant who is already enrolled as an active student', function () {
    $applicant = SpmbApplicant::create([
        'registration_number' => 'IND-SDN-26903',
        'unit_id' => $this->sdKraksaan->id,
        'academic_year' => '2027/2028',
        'category' => 'internal_tk',
        'status' => 'enrolled',
        'full_name' => 'Siswa Sudah Resmi',
        'gender' => 'L',
        'parent_phone' => '081234560903',
    ]);

    $this->actingAs($this->admin)
        ->post(route('spmb.admin.withdraw', $applicant->id), [
            'withdrawal_reason' => 'Diterima di sekolah lain',
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($applicant->fresh()->status)->toBe('enrolled');
});

it('forbids parents from accessing admin withdraw endpoint', function () {
    $parent = User::factory()->create();
    $parent->assignRole('orang_tua');

    $applicant = SpmbApplicant::create([
        'registration_number' => 'IND-SDN-26904',
        'unit_id' => $this->sdKraksaan->id,
        'user_id' => $parent->id,
        'academic_year' => '2027/2028',
        'category' => 'eksternal_umum',
        'status' => 'scheduled',
        'full_name' => 'Pendaftar Ortu',
        'gender' => 'P',
        'parent_phone' => '081234560904',
    ]);

    $this->actingAs($parent)
        ->post(route('spmb.admin.withdraw', $applicant->id), [
            'withdrawal_reason' => 'Diterima di sekolah lain',
        ])
        ->assertForbidden();

    expect($applicant->fresh()->status)->toBe('scheduled');
});
