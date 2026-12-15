<?php

use App\Models\User;
use App\Modules\Academic\Models\Classroom;
use App\Modules\Academic\Models\Student;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('filters classrooms by active unit scope', function () {
    $unitSD = createUnit(['name' => 'SD Namira', 'code' => 'SDN']);
    $unitSMP = createUnit(['name' => 'SMP Namira', 'code' => 'SMP']);

    $user = createUserWithRole('admin_unit', $unitSD->id);

    Classroom::create(['unit_id' => $unitSD->id, 'name' => 'Kelas 1A', 'level' => '1']);
    Classroom::create(['unit_id' => $unitSMP->id, 'name' => 'Kelas 7A', 'level' => '7']);

    $response = $this->actingAs($user)
        ->get(route('yayasan.classrooms.index'));

    $response->assertOk();
    $response->assertSee('Kelas 1A');
    $response->assertDontSee('Kelas 7A');
});

it('filters students by active unit scope', function () {
    $unitSD = createUnit(['name' => 'SD Namira', 'code' => 'SDN']);
    $unitSMP = createUnit(['name' => 'SMP Namira', 'code' => 'SMP']);

    $user = createUserWithRole('admin_unit', $unitSD->id);

    $classroomSD = Classroom::create(['unit_id' => $unitSD->id, 'name' => 'Kelas 1A', 'level' => '1']);
    $classroomSMP = Classroom::create(['unit_id' => $unitSMP->id, 'name' => 'Kelas 7A', 'level' => '7']);

    $studentUser1 = User::create(['name' => 'Ahmad SD', 'email' => 'ahmad_sd_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create(['user_id' => $studentUser1->id, 'unit_id' => $unitSD->id, 'classroom_id' => $classroomSD->id, 'full_name' => 'Ahmad SD', 'gender' => 'L']);

    $studentUser2 = User::create(['name' => 'Budi SMP', 'email' => 'budi_smp_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create(['user_id' => $studentUser2->id, 'unit_id' => $unitSMP->id, 'classroom_id' => $classroomSMP->id, 'full_name' => 'Budi SMP', 'gender' => 'L']);

    $response = $this->actingAs($user)
        ->get(route('yayasan.students.index'));

    $response->assertOk();
    $response->assertSee('Ahmad SD');
    $response->assertDontSee('Budi SMP');
});

it('switches unit scope correctly', function () {
    $unit1 = createUnit(['name' => 'SD Namira', 'code' => 'SDN']);
    $unit2 = createUnit(['name' => 'SMP Namira', 'code' => 'SMP']);

    $user = createUserWithRole('super_admin_yayasan');

    Classroom::create(['unit_id' => $unit1->id, 'name' => 'Kelas 1A', 'level' => '1']);
    Classroom::create(['unit_id' => $unit2->id, 'name' => 'Kelas 7A', 'level' => '7']);

    session(['active_unit_id' => $unit1->id]);

    $response = $this->actingAs($user)
        ->post(route('yayasan.switch-unit'), ['unit_id' => $unit2->id]);

    $response->assertRedirect();
    $this->assertEquals($unit2->id, session('active_unit_id'));
});

it('does not leak data between units', function () {
    $unitA = createUnit(['name' => 'Unit A', 'code' => 'UA']);
    $unitB = createUnit(['name' => 'Unit B', 'code' => 'UB']);

    $user = createUserWithRole('admin_unit', $unitA->id);

    $classroomA = Classroom::create(['unit_id' => $unitA->id, 'name' => 'Kelas A', 'level' => '1']);
    $classroomB = Classroom::create(['unit_id' => $unitB->id, 'name' => 'Kelas B', 'level' => '1']);

    $userA = User::create(['name' => 'Siswa A', 'email' => 'siswa_a_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create(['user_id' => $userA->id, 'unit_id' => $unitA->id, 'classroom_id' => $classroomA->id, 'full_name' => 'Siswa A', 'gender' => 'L']);

    $userB = User::create(['name' => 'Siswa B', 'email' => 'siswa_b_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create(['user_id' => $userB->id, 'unit_id' => $unitB->id, 'classroom_id' => $classroomB->id, 'full_name' => 'Siswa B', 'gender' => 'L']);

    $response = $this->actingAs($user)
        ->get(route('yayasan.students.index'));

    $response->assertOk();
    $response->assertSee('Siswa A');
    $response->assertDontSee('Siswa B');
});

it('allows global admin to assign multi-unit roles without altering primary administrative profile', function () {
    $tkDringu = createUnit(['name' => 'TK Namira Dringu', 'code' => 'TK-DRI']);
    $kbDringu = createUnit(['name' => 'KB Namira Dringu', 'code' => 'KB-DRI']);
    $pavlov = createUnit(['name' => 'PAVLOV', 'code' => 'PVO', 'unit_type' => 'daycare']);

    createRole('kepala_sekolah');
    createRole('admin_unit');

    $superAdmin = createUserWithRole('super_admin_yayasan');
    $principal = createUserWithRole('kepala_sekolah', $tkDringu->id);

    $response = $this->actingAs($superAdmin)
        ->put(route('yayasan.users.update', $principal->id), [
            'name' => $principal->name,
            'email' => $principal->email,
            'unit_id' => $tkDringu->id,
            'roles' => ['kepala_sekolah'],
            'additional_unit_roles' => [
                ['unit_id' => $kbDringu->id, 'roles' => ['kepala_sekolah']],
                ['unit_id' => $pavlov->id, 'roles' => ['admin_unit']],
            ],
        ]);

    $response->assertRedirect(route('yayasan.users.index'));
    $response->assertSessionHas('success');

    expect($principal->fresh()->canAccessUnit($tkDringu->id))->toBeTrue();
    expect($principal->fresh()->canAccessUnit($kbDringu->id))->toBeTrue();
    expect($principal->fresh()->canAccessUnit($pavlov->id))->toBeTrue();

    $teamRolePairs = \Illuminate\Support\Facades\DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('model_id', $principal->id)
        ->get(['team_id', 'roles.name'])
        ->map(fn ($r) => "{$r->team_id}:{$r->name}")
        ->all();

    expect($teamRolePairs)->toContain("{$tkDringu->id}:kepala_sekolah");
    expect($teamRolePairs)->toContain("{$kbDringu->id}:kepala_sekolah");
    expect($teamRolePairs)->toContain("{$pavlov->id}:admin_unit");
});

it('allows multi-unit principal to switch between authorized units and blocks unauthorized unit', function () {
    $tkDringu = createUnit(['name' => 'TK Namira Dringu', 'code' => 'TK-DRI']);
    $kbDringu = createUnit(['name' => 'KB Namira Dringu', 'code' => 'KB-DRI']);
    $sdNamira = createUnit(['name' => 'SD Namira', 'code' => 'SD']);

    createRole('kepala_sekolah');
    createRole('admin_unit');

    $principal = createUserWithRole('kepala_sekolah', $tkDringu->id);
    $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($kbDringu->id);
    $principal->assignRole('admin_unit');
    $registrar->setPermissionsTeamId(null);
    $registrar->forgetCachedPermissions();

    session(['active_unit_id' => $tkDringu->id]);

    // Switch to authorized additional unit -> succeeds
    $this->actingAs($principal)
        ->post(route('yayasan.switch-unit'), ['unit_id' => $kbDringu->id])
        ->assertRedirect();
    expect((int) session('active_unit_id'))->toBe($kbDringu->id);

    // Switch to unauthorized unit -> 403 Forbidden
    $this->actingAs($principal)
        ->post(route('yayasan.switch-unit'), ['unit_id' => $sdNamira->id])
        ->assertForbidden();
});

it('preserves other unit roles when a unit admin edits a multi-unit user', function () {
    $tkDringu = createUnit(['name' => 'TK Namira Dringu', 'code' => 'TK-DRI']);
    $kbDringu = createUnit(['name' => 'KB Namira Dringu', 'code' => 'KB-DRI']);

    createRole('kepala_sekolah');
    createRole('admin_unit');

    $tkUnitAdmin = createUserWithRole('admin_unit', $tkDringu->id);
    $principal = createUserWithRole('kepala_sekolah', $tkDringu->id);

    $registrar = app(\Spatie\Permission\PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($kbDringu->id);
    $principal->assignRole('admin_unit');
    $registrar->setPermissionsTeamId(null);
    $registrar->forgetCachedPermissions();

    session(['active_unit_id' => $tkDringu->id]);

    $this->actingAs($tkUnitAdmin)
        ->put(route('yayasan.users.update', $principal->id), [
            'name' => 'Kepala TK Updated',
            'email' => $principal->email,
            'unit_id' => $tkDringu->id,
            'roles' => ['kepala_sekolah'],
        ])
        ->assertRedirect(route('yayasan.users.index'));

    // KB Dringu role must still exist intact
    $kbRoleExists = \Illuminate\Support\Facades\DB::table('model_has_roles')
        ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
        ->where('model_id', $principal->id)
        ->where('team_id', $kbDringu->id)
        ->where('roles.name', 'admin_unit')
        ->exists();

    expect($kbRoleExists)->toBeTrue();
});
