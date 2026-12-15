<?php

use App\Models\User;
use App\Modules\Academic\Models\Classroom;
use App\Modules\Academic\Models\Student;
use App\Modules\Academic\Models\Teacher;
use App\Modules\Academic\Models\Subject;
use App\Modules\Finance\Models\FinanceType;
use App\Modules\Finance\Models\StudentBill;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    createRole('siswa');
    $this->unit = createUnit();
    $this->user = createUserWithRole('admin_unit', $this->unit->id);
    $this->academicYear = createAcademicYear();
});

it('can display classroom index page', function () {
    Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);

    $response = $this->actingAs($this->user)
        ->get(route('yayasan.classrooms.index'));

    $response->assertOk();
    $response->assertSee('Kelas 1A');
});

it('can create a classroom', function () {
    $response = $this->actingAs($this->user)
        ->post(route('yayasan.classrooms.store'), [
            'name' => 'Kelas 2B',
            'level' => '2',
            'academic_year_id' => $this->academicYear->id,
        ]);

    $response->assertRedirect();
});

it('can update a classroom', function () {
    $classroom = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);

    $response = $this->actingAs($this->user)
        ->put(route('yayasan.classrooms.update', $classroom->id), [
            'name' => 'Kelas 1A Updated',
            'level' => '1',
        ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('classrooms', [
        'id' => $classroom->id,
        'name' => 'Kelas 1A Updated',
    ]);
});

it('can delete a classroom', function () {
    $classroom = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);

    $response = $this->actingAs($this->user)
        ->delete(route('yayasan.classrooms.destroy', $classroom->id));

    $response->assertRedirect();
    $this->assertDatabaseMissing('classrooms', ['id' => $classroom->id]);
});

it('can display student index page', function () {
    $classroom = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);
    $studentUser = User::create(['name' => 'Ahmad', 'email' => 'ahmad_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create(['user_id' => $studentUser->id, 'unit_id' => $this->unit->id, 'classroom_id' => $classroom->id, 'full_name' => 'Ahmad', 'gender' => 'L']);

    $response = $this->actingAs($this->user)
        ->get(route('yayasan.students.index'));

    $response->assertOk();
    $response->assertSee('Ahmad');
});

it('can create a student', function () {
    $classroom = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);
    $nis = 'NIS' . substr(uniqid(), -8);
    $email = 'budi_' . uniqid() . '@test.com';

    $response = $this->actingAs($this->user)
        ->post(route('yayasan.students.store'), [
            'full_name' => 'Budi Santoso',
            'email' => $email,
            'gender' => 'L',
            'classroom_id' => $classroom->id,
            'nis' => $nis,
            'parent_name' => 'Ayah Budi',
            'parent_phone' => '081234567890',
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $this->assertDatabaseHas('students', [
        'unit_id' => $this->unit->id,
        'classroom_id' => $classroom->id,
        'full_name' => 'Budi Santoso',
        'nis' => $nis,
        'parent_name' => 'Ayah Budi',
    ]);
});

it('can update a student when optional nis and nisn are omitted', function () {
    $classroom = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);
    $studentUser = User::create(['name' => 'Siti', 'email' => 'siti_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    $student = Student::create([
        'user_id' => $studentUser->id,
        'unit_id' => $this->unit->id,
        'classroom_id' => $classroom->id,
        'full_name' => 'Siti Awal',
        'gender' => 'P',
        'nis' => '1001',
    ]);

    $response = $this->actingAs($this->user)
        ->put(route('yayasan.students.update', $student->id), [
            'full_name' => 'Siti Diperbarui',
            'gender' => 'P',
            'classroom_id' => $classroom->id,
            'pob' => 'Probolinggo',
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $this->assertDatabaseHas('students', [
        'id' => $student->id,
        'full_name' => 'Siti Diperbarui',
        'pob' => 'Probolinggo',
    ]);
});

it('blocks cross-unit student show and cross-unit classroom assignment', function () {
    $otherUnit = createUnit();
    $otherClassroom = Classroom::create(['unit_id' => $otherUnit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas Lain', 'level' => '1']);
    $otherUser = User::create(['name' => 'Siswa Lain', 'email' => 'lain_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    $otherStudent = Student::create([
        'user_id' => $otherUser->id,
        'unit_id' => $otherUnit->id,
        'classroom_id' => $otherClassroom->id,
        'full_name' => 'Siswa Unit Lain',
        'gender' => 'L',
    ]);

    $this->actingAs($this->user)
        ->get(route('yayasan.students.show', $otherStudent->id))
        ->assertForbidden();

    $response = $this->actingAs($this->user)
        ->post(route('yayasan.students.store'), [
            'full_name' => 'Siswa Cross Classroom',
            'email' => 'cross_' . uniqid() . '@test.com',
            'gender' => 'L',
            'classroom_id' => $otherClassroom->id,
        ]);

    $response->assertSessionHasErrors('classroom_id');
});

it('masks va_number on student index for non-finance teacher', function () {
    $teacherUser = createUserWithRole('teacher', $this->unit->id);
    $studentUser = User::create(['name' => 'Alya', 'email' => 'alya_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create([
        'user_id' => $studentUser->id,
        'unit_id' => $this->unit->id,
        'full_name' => 'Alya Rahma',
        'gender' => 'P',
        'va_number' => '988123456789',
    ]);

    $response = $this->actingAs($teacherUser)
        ->get(route('yayasan.students.index'));

    $response->assertOk();
    $response->assertDontSee('988123456789');
});

it('exports csv with formula injection neutralized and downloads import templates', function () {
    $studentUser = User::create(['name' => 'Formula Test', 'email' => 'formula_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Student::create([
        'user_id' => $studentUser->id,
        'unit_id' => $this->unit->id,
        'full_name' => '=CMD("calc")',
        'gender' => 'L',
        'nis' => '00418',
    ]);

    $csvResponse = $this->actingAs($this->user)
        ->get(route('yayasan.students.export', ['format' => 'csv']));

    $csvResponse->assertOk();
    $content = $csvResponse->streamedContent();
    expect($content)->toContain("'=CMD");
    expect($content)->toContain('00418');

    $this->actingAs($this->user)
        ->get(route('yayasan.students.import-template', ['type' => 'csv']))
        ->assertOk();

    $this->actingAs($this->user)
        ->get(route('yayasan.students.import-template', ['type' => 'excel']))
        ->assertOk();
});

it('can bulk move students to another classroom within same unit', function () {
    $classA = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1A', 'level' => '1']);
    $classB = Classroom::create(['unit_id' => $this->unit->id, 'academic_year_id' => $this->academicYear->id, 'name' => 'Kelas 1B', 'level' => '1']);
    $u1 = User::create(['name' => 'S1', 'email' => 's1_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    $u2 = User::create(['name' => 'S2', 'email' => 's2_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    $s1 = Student::create(['user_id' => $u1->id, 'unit_id' => $this->unit->id, 'classroom_id' => $classA->id, 'full_name' => 'Siswa Satu', 'gender' => 'L']);
    $s2 = Student::create(['user_id' => $u2->id, 'unit_id' => $this->unit->id, 'classroom_id' => $classA->id, 'full_name' => 'Siswa Dua', 'gender' => 'P']);

    $response = $this->actingAs($this->user)
        ->post(route('yayasan.students.bulk-move-classroom'), [
            'student_ids' => [$s1->id, $s2->id],
            'classroom_id' => $classB->id,
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $this->assertDatabaseHas('students', ['id' => $s1->id, 'classroom_id' => $classB->id]);
    $this->assertDatabaseHas('students', ['id' => $s2->id, 'classroom_id' => $classB->id]);
});

it('blocks deleting a student who already has paid financial bills', function () {
    $studentUser = User::create(['name' => 'Siswa Bayar', 'email' => 'bayar_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    $student = Student::create([
        'user_id' => $studentUser->id,
        'unit_id' => $this->unit->id,
        'full_name' => 'Siswa Sudah Bayar',
        'gender' => 'L',
    ]);
    $financeType = FinanceType::create([
        'unit_id' => $this->unit->id,
        'name' => 'SPP Bulanan',
        'amount' => 300000,
        'billing_cycle' => 'monthly',
        'is_active' => true,
    ]);
    StudentBill::create([
        'student_id' => $student->id,
        'finance_type_id' => $financeType->id,
        'bill_code' => 'INV/TEST/' . uniqid(),
        'description' => 'SPP Bulan Ini',
        'billing_date' => now()->toDateString(),
        'due_date' => now()->addDays(10)->toDateString(),
        'original_amount' => 300000,
        'discount_amount' => 0,
        'final_amount' => 300000,
        'paid_amount' => 300000,
        'status' => 'paid',
    ]);

    $response = $this->actingAs($this->user)
        ->delete(route('yayasan.students.destroy', $student->id));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('students', ['id' => $student->id]);
});

it('can display teacher index page', function () {
    $teacherUser = User::create(['name' => 'Pak Guru', 'email' => 'guru_' . uniqid() . '@test.com', 'password' => bcrypt('password')]);
    Teacher::create(['user_id' => $teacherUser->id, 'unit_id' => $this->unit->id, 'full_name' => 'Pak Guru', 'gender' => 'L']);

    $response = $this->actingAs($this->user)
        ->get(route('yayasan.teachers.index'));

    $response->assertOk();
    $response->assertSee('Pak Guru');
});

it('can create a teacher', function () {
    $response = $this->actingAs($this->user)
        ->post(route('yayasan.teachers.store'), [
            'full_name' => 'Ibu Guru',
            'email' => 'guru_' . uniqid() . '@test.com',
            'gender' => 'P',
            'nip' => 'NIP' . uniqid(),
        ]);

    $response->assertRedirect();
});

it('can display subject index page', function () {
    Subject::create(['unit_id' => $this->unit->id, 'name' => 'Matematika']);

    $response = $this->actingAs($this->user)
        ->get(route('yayasan.subjects.index'));

    $response->assertOk();
    $response->assertSee('Matematika');
});

it('can create a subject', function () {
    $response = $this->actingAs($this->user)
        ->post(route('yayasan.subjects.store'), [
            'name' => 'Bahasa Indonesia',
        ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('subjects', [
        'unit_id' => $this->unit->id,
        'name' => 'Bahasa Indonesia',
    ]);
});
