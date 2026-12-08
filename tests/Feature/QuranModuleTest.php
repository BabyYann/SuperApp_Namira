<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Academic\Models\Classroom;
use App\Modules\Academic\Models\Student;
use App\Modules\Quran\Models\QuranAssessment;
use App\Modules\Quran\Models\QuranEnrollment;
use App\Modules\Quran\Models\QuranGroup;
use App\Modules\Quran\Models\QuranLevel;
use App\Modules\Quran\Models\QuranLevelHistory;
use App\Modules\Quran\Models\QuranRubricItem;
use App\Modules\Quran\Models\QuranSession;
use App\Modules\Quran\Models\QuranSetting;
use App\Modules\Quran\Services\QuranSetupService;
use App\Modules\Yayasan\Models\AcademicYear;
use App\Modules\Yayasan\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QuranModuleTest extends TestCase
{
    use RefreshDatabase;

    private Unit $sdUnit;
    private Unit $daycareUnit;
    private Unit $pavlovUnit;
    private AcademicYear $activeYear;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['super_admin_yayasan', 'admin_unit', 'kepala_sekolah', 'teacher', 'guru_alquran', 'koordinator_alquran', 'siswa'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        $this->activeYear = AcademicYear::create([
            'name' => '2026/2027',
            'semester' => 'ganjil',
            'is_active' => true,
        ]);

        $this->sdUnit = Unit::create([
            'name' => 'SD Namira',
            'code' => 'SD',
            'category' => 'SD',
            'level' => 'Nasional',
            'unit_type' => 'formal_school',
        ]);

        $this->daycareUnit = Unit::create([
            'name' => 'Day Care Kraksaan',
            'code' => 'DAY-KRA',
            'category' => 'Daycare',
            'level' => 'Nasional',
            'unit_type' => 'daycare',
        ]);

        $this->pavlovUnit = Unit::create([
            'name' => 'PAVLOV',
            'code' => 'PVO',
            'category' => 'Lainnya',
            'level' => 'Nasional',
            'unit_type' => 'formal_school',
        ]);

        (new QuranSetupService())->ensureUnitDefaults($this->sdUnit);
    }

    private function makeUserWithRoles(array $roles, ?int $unitId = null): User
    {
        $user = User::factory()->create();
        setPermissionsTeamId($unitId);
        foreach ($roles as $roleName) {
            $user->assignRole($roleName);
        }

        return $user;
    }

    public function test_default_curriculum_seeded_with_11_ordered_levels_and_sd_grade_rubrics(): void
    {
        $levels = QuranLevel::where('unit_id', $this->sdUnit->id)->orderBy('sort_order')->pluck('name')->toArray();

        $this->assertEquals([
            'Jilid 1', 'Jilid 2', 'Jilid 3', 'Jilid 4', 'Jilid 5', 'Jilid 6',
            'Al-Qur\'an', 'Tajwid', 'Ghorib', 'Munaqosyah', 'Tahfidz',
        ], $levels);

        $jilid1 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 1')->firstOrFail();
        $this->assertGreaterThan(0, QuranRubricItem::where('level_id', $jilid1->id)->where('scope', 'level')->where('category', 'materi')->count());
        $this->assertGreaterThan(0, QuranRubricItem::where('level_id', $jilid1->id)->where('scope', 'level')->where('category', 'surah_pendek')->count());

        // SD uses grade-scoped Hadist, Doa Harian (Kelas 1-3), Niat Sholat (Kelas 4-5), Bacaan Sholat (Kelas 6)
        $this->assertEquals(6, QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '1')->where('category', 'hadist')->count());
        $this->assertEquals(8, QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '2')->where('category', 'doa_harian')->count());
        $this->assertTrue(QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '2')->where('title', 'Doa Masuk Kelas')->exists());
        $this->assertEquals(9, QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '4')->where('category', 'niat_sholat')->count());
        $this->assertEquals(6, QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '5')->where('category', 'niat_sholat')->count());
        $this->assertEquals(9, QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '6')->where('category', 'bacaan_sholat')->count());
    }

    public function test_daycare_and_pavlov_units_are_blocked_from_quran_module(): void
    {
        $this->assertTrue($this->sdUnit->hasFeature('quran'));
        $this->assertFalse($this->daycareUnit->hasFeature('quran'));
        $this->assertFalse($this->pavlovUnit->hasFeature('quran'));

        $daycareTeacher = $this->makeUserWithRoles(['guru_alquran'], $this->daycareUnit->id);
        $this->actingAs($daycareTeacher)
            ->withSession(['active_unit_id' => $this->daycareUnit->id])
            ->get(route('quran.index'))
            ->assertStatus(403);

        $pavlovTeacher = $this->makeUserWithRoles(['guru_alquran'], $this->pavlovUnit->id);
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.index'))
            ->assertStatus(403);
    }

    public function test_multi_session_multi_group_cross_classroom_enrollment_and_double_promotion_in_one_semester(): void
    {
        $coordinator = $this->makeUserWithRoles(['koordinator_alquran'], $this->sdUnit->id);
        $guruA = $this->makeUserWithRoles(['guru_alquran'], $this->sdUnit->id);
        $guruB = $this->makeUserWithRoles(['teacher', 'guru_alquran'], $this->sdUnit->id);

        // Create 2 sessions (Pagi & Siang)
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.sessions.store'), [
                'name' => 'Sesi 1 (Pagi)',
                'start_time' => '07:30',
                'end_time' => '08:30',
                'target_note' => 'Kelas 1 & 2',
            ])->assertRedirect();

        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.sessions.store'), [
                'name' => 'Sesi 3 (Siang)',
                'start_time' => '12:30',
                'end_time' => '13:30',
                'target_note' => 'Kelas 5 & 6',
            ])->assertRedirect();

        $sesiPagi = QuranSession::where('name', 'Sesi 1 (Pagi)')->firstOrFail();
        $sesiSiang = QuranSession::where('name', 'Sesi 3 (Siang)')->firstOrFail();

        $jilid2 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 2')->firstOrFail();
        $jilid3 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 3')->firstOrFail();
        $jilid4 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 4')->firstOrFail();

        // Same teacher (guruA) handles 2 different sessions / levels; Jilid 3 has 2 groups with different teachers
        $gJilid2 = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid2->id,
            'session_id' => $sesiPagi->id,
            'name' => 'Jilid 2 Pagi',
            'teacher_id' => $guruA->id,
        ]);

        $gJilid3A = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid3->id,
            'session_id' => $sesiSiang->id,
            'name' => 'Jilid 3 A',
            'teacher_id' => $guruA->id,
        ]);

        $gJilid3B = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid3->id,
            'session_id' => $sesiSiang->id,
            'name' => 'Jilid 3 B',
            'teacher_id' => $guruB->id,
        ]);

        $gJilid4 = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid4->id,
            'session_id' => $sesiSiang->id,
            'name' => 'Jilid 4 Siang',
            'teacher_id' => $guruB->id,
        ]);

        // Cross-classroom students: Kelas 2 & Kelas 6 placed in the same Jilid 2 group
        $kls2 = Classroom::create(['unit_id' => $this->sdUnit->id, 'academic_year_id' => $this->activeYear->id, 'name' => '2A', 'level' => '2']);
        $kls6 = Classroom::create(['unit_id' => $this->sdUnit->id, 'academic_year_id' => $this->activeYear->id, 'name' => '6A', 'level' => '6']);

        $student1 = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls2->id,
            'nis' => 'SD001',
            'nisn' => '0012345678',
            'full_name' => 'Ahmad Zaki',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $student2 = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls6->id,
            'nis' => 'SD002',
            'nisn' => '0012345679',
            'full_name' => 'Budi Santoso',
            'gender' => 'L',
            'status' => 'active',
        ]);

        // Bulk enroll both into Jilid 2
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.groups.enroll', $gJilid2->id), [
                'student_ids' => [$student1->id, $student2->id],
                'started_at' => '2026-07-15',
            ])->assertRedirect();

        $this->assertEquals(2, $gJilid2->activeEnrollments()->count());

        // Promote student1 TWICE within Semester Ganjil: Jilid 2 -> Jilid 3 B (guruB) -> Jilid 4 (guruB)
        $this->actingAs($guruA)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.students.promote', $student1->id), [
                'target_group_id' => $gJilid3B->id,
                'change_type' => 'promoted',
                'changed_at' => '2026-09-10',
                'exam_score' => 'A (93)',
                'notes' => 'Lulus naik jilid 3',
            ])->assertRedirect();

        $this->actingAs($guruB)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.students.promote', $student1->id), [
                'target_group_id' => $gJilid4->id,
                'change_type' => 'promoted',
                'changed_at' => '2026-11-05',
                'exam_score' => 'A (95)',
                'notes' => 'Lulus cepat naik jilid 4',
            ])->assertRedirect();

        // Only 1 active enrollment for student1 at Jilid 4
        $activeEnrollments = QuranEnrollment::where('student_id', $student1->id)
            ->where('status', 'active')
            ->get();
        $this->assertCount(1, $activeEnrollments);
        $this->assertEquals($jilid4->id, $activeEnrollments->first()->level_id);
        $this->assertEquals($gJilid4->id, $activeEnrollments->first()->group_id);

        // 3 chronological history records (initial + 2 promotions)
        $histories = QuranLevelHistory::where('student_id', $student1->id)->orderBy('id')->get();
        $this->assertCount(3, $histories);
        $this->assertEquals('initial', $histories[0]->change_type);
        $this->assertEquals('promoted', $histories[1]->change_type);
        $this->assertEquals($jilid2->id, $histories[1]->from_level_id);
        $this->assertEquals($jilid3->id, $histories[1]->to_level_id);
        $this->assertEquals($guruB->id, $histories[1]->to_teacher_id);
        $this->assertEquals('promoted', $histories[2]->change_type);
        $this->assertEquals($jilid3->id, $histories[2]->from_level_id);
        $this->assertEquals($jilid4->id, $histories[2]->to_level_id);

        // Verify history JSON endpoint
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->getJson(route('quran.students.history', $student1->id))
            ->assertOk()
            ->assertJsonCount(3, 'histories');
    }

    public function test_assessment_saving_period_locking_and_f4_report_snapshot(): void
    {
        $coordinator = $this->makeUserWithRoles(['koordinator_alquran'], $this->sdUnit->id);
        $guru = $this->makeUserWithRoles(['guru_alquran'], $this->sdUnit->id);

        $jilid4 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 4')->firstOrFail();
        $jilid5 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 5')->firstOrFail();

        $group4 = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid4->id,
            'name' => 'Jilid 4 A',
            'teacher_id' => $guru->id,
        ]);

        $group5 = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid5->id,
            'name' => 'Jilid 5 A',
            'teacher_id' => $guru->id,
        ]);

        $kls = Classroom::create(['unit_id' => $this->sdUnit->id, 'academic_year_id' => $this->activeYear->id, 'name' => '4A', 'level' => '4']);
        $student = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls->id,
            'nis' => 'SD010',
            'nisn' => '0099887766',
            'full_name' => 'Siti Aisyah',
            'gender' => 'P',
            'status' => 'active',
        ]);

        QuranEnrollment::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'student_id' => $student->id,
            'group_id' => $group4->id,
            'level_id' => $jilid4->id,
            'status' => 'active',
            'started_at' => '2026-07-15',
        ]);

        $materiItem = QuranRubricItem::where('level_id', $jilid4->id)->where('scope', 'level')->where('category', 'materi')->firstOrFail();
        $surahItem = QuranRubricItem::where('level_id', $jilid4->id)->where('scope', 'level')->where('category', 'surah_pendek')->firstOrFail();
        $hadistKls4 = QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '4')->where('category', 'hadist')->firstOrFail();
        $niatKls4 = QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '4')->where('category', 'niat_sholat')->firstOrFail();

        // Guru saves Semester Ganjil scores (combining Jilid 4 + Kelas 4 rubrics)
        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.assessments.store'), [
                'group_id' => $group4->id,
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'entries' => [
                    [
                        'student_id' => $student->id,
                        'grades' => [
                            (string) $materiItem->id => 'A',
                            (string) $surahItem->id => 'B',
                            (string) $hadistKls4->id => 'A',
                            (string) $niatKls4->id => 'A',
                        ],
                        'teacher_note' => 'Alhamdulillah sangat semangat dan tartil.',
                    ],
                ],
            ])->assertRedirect();

        $assessment = QuranAssessment::where('student_id', $student->id)->firstOrFail();
        $this->assertEquals($jilid4->id, $assessment->level_id);
        $this->assertEquals('A', $assessment->scores[(string) $materiItem->id]['grade']);
        $this->assertEquals('A', $assessment->scores[(string) $niatKls4->id]['grade']);

        // Promote student to Jilid 5 AFTER Semester Ganjil grading — Semester Ganjil report must still display Jilid 4 + Kelas 4!
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.students.promote', $student->id), [
                'target_group_id' => $group5->id,
                'change_type' => 'promoted',
                'changed_at' => '2026-12-20',
            ])->assertRedirect();

        // Print view renders Jilid 4 snapshot, Kelas 4 Niat Sholat & teacher note
        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.reports.print', [
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'student_ids' => $student->id,
            ]))
            ->assertOk()
            ->assertSee('Siti Aisyah')
            ->assertSee('Materi Pelajaran Jilid 4')
            ->assertSee('Niat Sholat &amp; Bersuci (Kelas 4)', false)
            ->assertSee('Alhamdulillah sangat semangat dan tartil.');

        // Lock input nilai & cetak rapor -> guru gets 403, coordinator still passes
        QuranSetting::where('unit_id', $this->sdUnit->id)->update([
            'lock_input_nilai' => true,
            'lock_cetak_rapor' => true,
        ]);

        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.assessments.store'), [
                'group_id' => $group5->id,
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'entries' => [['student_id' => $student->id, 'grades' => []]],
            ])->assertStatus(403);

        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.reports.print', ['student_ids' => $student->id]))
            ->assertStatus(403);

        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.reports.print', ['student_ids' => $student->id]))
            ->assertOk();
    }

    public function test_teacher_controller_supports_standalone_quran_teacher_and_dual_role(): void
    {
        $admin = $this->makeUserWithRoles(['admin_unit'], $this->sdUnit->id);

        // 1. Standalone Guru Al-Qur'an Khusus (no 'teacher' role)
        $this->actingAs($admin)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('yayasan.teachers.store'), [
                'full_name' => 'Ustadzah Fatimah',
                'email' => 'fatimah.ummi@namira.test',
                'gender' => 'P',
                'is_regular_teacher' => false,
                'is_quran_teacher' => true,
                'is_quran_coordinator' => false,
            ])->assertRedirect();

        $fatimah = User::where('email', 'fatimah.ummi@namira.test')->firstOrFail();
        $fatimahRoles = \DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $fatimah->id)
            ->pluck('roles.name')
            ->toArray();

        $this->assertContains('guru_alquran', $fatimahRoles);
        $this->assertNotContains('teacher', $fatimahRoles);

        // 2. Dual-role Teacher + Guru Al-Qur'an
        $this->actingAs($admin)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('yayasan.teachers.store'), [
                'full_name' => 'Ustadz Ahmad',
                'email' => 'ahmad.dual@namira.test',
                'gender' => 'L',
                'is_regular_teacher' => true,
                'is_quran_teacher' => true,
                'is_quran_coordinator' => false,
            ])->assertRedirect();

        $ahmad = User::where('email', 'ahmad.dual@namira.test')->firstOrFail();
        $ahmadRoles = \DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $ahmad->id)
            ->pluck('roles.name')
            ->toArray();

        $this->assertContains('teacher', $ahmadRoles);
        $this->assertContains('guru_alquran', $ahmadRoles);
    }

    public function test_all_quran_pages_render_ok_for_super_admin_coordinator_and_guru(): void
    {
        $superAdmin = $this->makeUserWithRoles(['super_admin_yayasan'], null);
        $guru = $this->makeUserWithRoles(['guru_alquran'], $this->sdUnit->id);

        foreach (['quran.index', 'quran.students.index', 'quran.assessments.index', 'quran.reports.index', 'quran.rubrics.index', 'quran.settings.index'] as $routeName) {
            $this->actingAs($superAdmin)
                ->withSession(['active_unit_id' => $this->sdUnit->id])
                ->get(route($routeName))
                ->assertOk();
        }

        foreach (['quran.index', 'quran.students.index', 'quran.assessments.index', 'quran.reports.index'] as $routeName) {
            $this->actingAs($guru)
                ->withSession(['active_unit_id' => $this->sdUnit->id])
                ->get(route($routeName))
                ->assertOk();
        }
    }

    public function test_student_360_profile_and_parent_portal_show_quran_with_role_privacy(): void
    {
        (new QuranSetupService())->ensureUnitDefaults($this->sdUnit);

        $admin = $this->makeUserWithRoles(['admin_unit'], $this->sdUnit->id);
        $guruQuran = $this->makeUserWithRoles(['guru_alquran'], $this->sdUnit->id);
        $studentUser = $this->makeUserWithRoles(['siswa'], $this->sdUnit->id);

        $kls = Classroom::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'name' => '3A',
            'level' => '3',
        ]);

        $student = Student::create([
            'user_id' => $studentUser->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls->id,
            'nis' => 'SD301',
            'full_name' => 'Muhammad Zaid',
            'gender' => 'L',
            'va_number' => '880011223344',
        ]);

        $jilid3 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 3')->firstOrFail();
        $group3 = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid3->id,
            'name' => 'Jilid 3 - Ustz. Halimah',
            'teacher_id' => $guruQuran->id,
        ]);

        QuranEnrollment::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'student_id' => $student->id,
            'group_id' => $group3->id,
            'level_id' => $jilid3->id,
            'status' => 'active',
            'started_at' => '2026-08-01',
        ]);

        QuranLevelHistory::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'student_id' => $student->id,
            'to_level_id' => $jilid3->id,
            'to_group_id' => $group3->id,
            'change_type' => 'promoted',
            'changed_at' => '2026-09-15',
            'exam_score' => 'A',
            'notes' => 'Lancar',
            'recorded_by' => $guruQuran->id,
        ]);

        QuranAssessment::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'semester' => 'ganjil',
            'student_id' => $student->id,
            'group_id' => $group3->id,
            'level_id' => $jilid3->id,
            'scores' => [
                '1' => ['title' => 'Mad Thobii', 'category' => 'materi', 'grade' => 'A'],
            ],
            'teacher_note' => 'Sangat baik.',
            'graded_by' => $guruQuran->id,
        ]);

        // 1. Admin Unit sees full 360 profile including finance & Quran
        $this->actingAs($admin)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('yayasan.students.show', $student->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Academic/Students/Show')
                ->where('permissions.can_view_finance', true)
                ->where('permissions.can_view_counseling_notes', true)
                ->where('quranProfile.enabled', true)
                ->where('quranProfile.current.level_name', 'Jilid 3')
                ->has('quranProfile.histories', 1)
                ->has('quranProfile.assessments', 1)
                ->where('finance.va_number', '880011223344')
            );

        // 2. Guru Al-Qur'an sees Quran 360 data, but Finance & private BK notes are strictly hidden
        $this->actingAs($guruQuran)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('yayasan.students.show', $student->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Academic/Students/Show')
                ->where('permissions.can_view_finance', false)
                ->where('permissions.can_view_counseling_notes', false)
                ->where('finance', null)
                ->where('student.va_number', null)
                ->where('quranProfile.current.level_name', 'Jilid 3')
            );

        // 3. Student / Parent Portal sees Quran status, history & published grades (when unlocked)
        $this->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('quranProfile.enabled', true)
                ->where('quranProfile.current.level_name', 'Jilid 3')
                ->where('quranProfile.assessments.0.is_locked_for_parent', false)
                ->where('quranProfile.assessments.0.teacher_note', 'Sangat baik.')
            );

        // 4. When lock_cetak_rapor is enabled, Parent Portal still sees Jilid & timeline, but draft grades are hidden
        QuranSetting::where('unit_id', $this->sdUnit->id)->update(['lock_cetak_rapor' => true]);

        $this->actingAs($studentUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('quranProfile.current.level_name', 'Jilid 3')
                ->where('quranProfile.assessments.0.is_locked_for_parent', true)
                ->where('quranProfile.assessments.0.teacher_note', null)
            );
    }

    public function test_inclusive_multi_jilid_group_with_cross_unit_pavlov_teacher_end_to_end(): void
    {
        $coordinator = $this->makeUserWithRoles(['koordinator_alquran'], $this->sdUnit->id);
        $regularUstadzah = $this->makeUserWithRoles(['guru_alquran'], $this->sdUnit->id);

        // Register a Pavlov teacher whose employment unit is PVO (unit_type=daycare / Pavlov)
        $pavlovTeacher = $this->makeUserWithRoles(['teacher'], $this->pavlovUnit->id);
        $pavlovTeacher->update(['name' => 'Ustadzah Nabila Pavlov']);
        \DB::table('teachers')->insert([
            'user_id' => $pavlovTeacher->id,
            'unit_id' => $this->pavlovUnit->id,
            'full_name' => 'Ustadzah Nabila Pavlov',
            'gender' => 'P',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Unassigned Pavlov teacher MUST still be blocked (403)
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.index'))
            ->assertStatus(403);

        // 2. SD Coordinator sees Pavlov teacher in eligible teachers dropdown marked as cross-unit
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('teachers', function ($teachers) use ($pavlovTeacher) {
                    $found = collect($teachers)->firstWhere('id', $pavlovTeacher->id);

                    return $found !== null
                        && ($found['is_cross_unit'] ?? false) === true
                        && ($found['origin_unit_code'] ?? null) === 'PVO';
                })
            );

        // 3. SD Coordinator creates an Inclusive Multi-Jilid group assigned to the Pavlov teacher
        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.groups.store'), [
                'is_inclusive' => true,
                'level_id' => null,
                'name' => 'Kelompok Pendampingan - Ustz. Nabila',
                'teacher_id' => $pavlovTeacher->id,
                'room_name' => 'Ruang Sumber',
            ])
            ->assertRedirect();

        $inclusiveGroup = QuranGroup::where('unit_id', $this->sdUnit->id)
            ->where('is_inclusive', true)
            ->firstOrFail();

        $this->assertNull($inclusiveGroup->level_id);
        $this->assertTrue($inclusiveGroup->is_inclusive);
        $this->assertEquals($pavlovTeacher->id, $inclusiveGroup->teacher_id);

        // Create a regular group owned by regularUstadzah (for anti-steal verification)
        $jilid1 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 1')->firstOrFail();
        $jilid2 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 2')->firstOrFail();
        $jilid3 = QuranLevel::where('unit_id', $this->sdUnit->id)->where('name', 'Jilid 3')->firstOrFail();

        $regularGroup = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => $jilid1->id,
            'is_inclusive' => false,
            'name' => 'Jilid 1 Reguler',
            'teacher_id' => $regularUstadzah->id,
        ]);

        // 4. Assigned Pavlov teacher (still logged in with active_unit_id = PVO) now gains access strictly to SD Namira & their own group
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('session.has_quran_assignment', true)
                ->where('unit.id', $this->sdUnit->id)
                ->where('canManage', false)
                ->has('groups', 1)
                ->where('groups.0.id', $inclusiveGroup->id)
                ->where('groups.0.is_inclusive', true)
                ->where('groups.0.teacher.is_cross_unit', true)
                ->where('groups.0.can_plot', true)
            );

        // Create 3 SD students across different grades
        $kls1 = Classroom::create(['unit_id' => $this->sdUnit->id, 'academic_year_id' => $this->activeYear->id, 'name' => '1A', 'level' => '1']);
        $kls3 = Classroom::create(['unit_id' => $this->sdUnit->id, 'academic_year_id' => $this->activeYear->id, 'name' => '3B', 'level' => '3']);

        $studentAUser = $this->makeUserWithRoles(['siswa'], $this->sdUnit->id);
        $studentA = Student::create([
            'user_id' => $studentAUser->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls1->id,
            'nis' => 'SD901',
            'full_name' => 'Rayyan Pratama',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $studentB = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls3->id,
            'nis' => 'SD902',
            'full_name' => 'Zahra Aulia',
            'gender' => 'P',
            'status' => 'active',
        ]);

        $studentLocked = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls1->id,
            'nis' => 'SD903',
            'full_name' => 'Farhan Reguler',
            'gender' => 'L',
            'status' => 'active',
        ]);

        QuranEnrollment::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'student_id' => $studentLocked->id,
            'group_id' => $regularGroup->id,
            'level_id' => $jilid1->id,
            'status' => 'active',
            'started_at' => '2026-07-15',
        ]);

        // 5. Pavlov teacher self-plots studentA (Jilid 1) & studentB (Jilid 3) into the SAME Inclusive group;
        //    studentLocked (already in regularUstadzah's group) MUST be skipped by anti-steal guardrail!
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->post(route('quran.groups.enroll', $inclusiveGroup->id), [
                'student_ids' => [$studentA->id, $studentB->id, $studentLocked->id],
                'level_id' => $jilid1->id,
                'student_levels' => [
                    $studentA->id => $jilid1->id,
                    $studentB->id => $jilid3->id,
                    $studentLocked->id => $jilid1->id,
                ],
                'started_at' => '2026-07-20',
            ])
            ->assertRedirect();

        $this->assertEquals(2, $inclusiveGroup->activeEnrollments()->count());
        $enrA = QuranEnrollment::where('student_id', $studentA->id)->where('status', 'active')->firstOrFail();
        $enrB = QuranEnrollment::where('student_id', $studentB->id)->where('status', 'active')->firstOrFail();
        $this->assertEquals($jilid1->id, $enrA->level_id);
        $this->assertEquals($jilid3->id, $enrB->level_id);
        // studentLocked stays in regularGroup
        $this->assertEquals($regularGroup->id, QuranEnrollment::where('student_id', $studentLocked->id)->where('status', 'active')->value('group_id'));

        // 6. Same-group promotion: promote studentA from Jilid 1 -> Jilid 2 staying in the SAME Inclusive group
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->post(route('quran.students.promote', $studentA->id), [
                'target_group_id' => $inclusiveGroup->id,
                'target_level_id' => $jilid2->id,
                'change_type' => 'promoted',
                'changed_at' => '2026-09-15',
                'exam_score' => 'A',
                'notes' => 'Lulus Jilid 1 lanjut Jilid 2 di kelompok yang sama',
            ])
            ->assertRedirect();

        $enrAAfter = QuranEnrollment::where('student_id', $studentA->id)->where('status', 'active')->firstOrFail();
        $this->assertEquals($inclusiveGroup->id, $enrAAfter->group_id);
        $this->assertEquals($jilid2->id, $enrAAfter->level_id);
        $this->assertEquals(2, QuranLevelHistory::where('student_id', $studentA->id)->count());

        // Also test inline Jilid adjustment endpoint (Jilid 3 -> Jilid 2 -> back to Jilid 3)
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->patch(route('quran.enrollments.update-level', $enrB->id), [
                'level_id' => $jilid2->id,
            ])
            ->assertRedirect();
        $this->assertEquals($jilid2->id, $enrB->fresh()->level_id);

        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->patch(route('quran.enrollments.update-level', $enrB->id), [
                'level_id' => $jilid3->id,
            ])
            ->assertRedirect();
        $this->assertEquals($jilid3->id, $enrB->fresh()->level_id);

        // 7. Multi-Jilid Assessment page loads levelRubricsByLevel for BOTH Jilid 2 & Jilid 3
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.assessments.index', ['group_id' => $inclusiveGroup->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('selectedGroup.is_inclusive', true)
                ->has('levelRubricsByLevel.' . $jilid2->id)
                ->has('levelRubricsByLevel.' . $jilid3->id)
                ->has('students', 2)
            );

        $materiJ2 = QuranRubricItem::where('level_id', $jilid2->id)->where('scope', 'level')->where('category', 'materi')->firstOrFail();
        $materiJ3 = QuranRubricItem::where('level_id', $jilid3->id)->where('scope', 'level')->where('category', 'materi')->firstOrFail();
        $hadistKls1 = QuranRubricItem::where('unit_id', $this->sdUnit->id)->where('scope', 'grade')->where('grade_level', '1')->where('category', 'hadist')->firstOrFail();

        // Save scores for both students in one bulk submit — each receives their own Jilid's rubrics
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->post(route('quran.assessments.store'), [
                'group_id' => $inclusiveGroup->id,
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'entries' => [
                    [
                        'student_id' => $studentA->id,
                        'grades' => [
                            (string) $materiJ2->id => 'A',
                            (string) $hadistKls1->id => 'B',
                        ],
                        'teacher_note' => 'Rayyan semakin lancar membaca Jilid 2.',
                    ],
                    [
                        'student_id' => $studentB->id,
                        'grades' => [
                            (string) $materiJ3->id => 'A',
                        ],
                        'teacher_note' => 'Zahra sangat baik pada Jilid 3.',
                    ],
                ],
            ])
            ->assertRedirect();

        $assessA = QuranAssessment::where('student_id', $studentA->id)->firstOrFail();
        $assessB = QuranAssessment::where('student_id', $studentB->id)->firstOrFail();
        $this->assertEquals($jilid2->id, $assessA->level_id);
        $this->assertEquals($jilid3->id, $assessB->level_id);
        $this->assertEquals('A', $assessA->scores[(string) $materiJ2->id]['grade']);
        $this->assertEquals('A', $assessB->scores[(string) $materiJ3->id]['grade']);

        // 8. Printed F4 report is 100% identical to regular students — NO "ABK", "Inklusi", or "Khusus" labels!
        $this->actingAs($pavlovTeacher)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.reports.print', [
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'student_ids' => $studentA->id . ',' . $studentB->id,
            ]))
            ->assertOk()
            ->assertSee('Rayyan Pratama')
            ->assertSee('Materi Pelajaran Jilid 2')
            ->assertSee('Zahra Aulia')
            ->assertSee('Materi Pelajaran Jilid 3')
            ->assertSee('Ustadzah Nabila Pavlov')
            ->assertDontSee('ABK')
            ->assertDontSee('Inklusi')
            ->assertDontSee('Berkebutuhan Khusus');

        // 9. Parent / Student portal shows studentA's exact Jilid 2 cleanly even though group.level_id is null
        $this->actingAs($studentAUser)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('quranProfile.enabled', true)
                ->where('quranProfile.current.level_name', 'Jilid 2')
                ->where('quranProfile.current.teacher_name', 'Ustadzah Nabila Pavlov')
            );
    }

    public function test_pavlov_unit_manager_assigned_to_sd_quran_group_does_not_inherit_sd_manager_permissions(): void
    {
        $pavlovKepsek = $this->makeUserWithRoles(['kepala_sekolah'], $this->pavlovUnit->id);

        $inclusiveGroup = QuranGroup::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'level_id' => null,
            'is_inclusive' => true,
            'name' => 'Kelompok Inklusi SD',
            'teacher_id' => $pavlovKepsek->id,
        ]);

        // Can open Quran index for SD strictly as a teacher (canManage = false)
        $this->actingAs($pavlovKepsek)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('unit.id', $this->sdUnit->id)
                ->where('canManage', false)
                ->has('groups', 1)
                ->where('groups.0.id', $inclusiveGroup->id)
            );

        // Cannot open SD Quran Settings or create new groups in SD
        $this->actingAs($pavlovKepsek)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->get(route('quran.settings.index'))
            ->assertStatus(403);

        $this->actingAs($pavlovKepsek)
            ->withSession(['active_unit_id' => $this->pavlovUnit->id])
            ->post(route('quran.groups.store'), [
                'is_inclusive' => true,
                'name' => 'Kelompok Unauthorized',
                'teacher_id' => $pavlovKepsek->id,
            ])
            ->assertStatus(403);
    }

    public function test_report_print_uses_transparent_official_unit_logo_and_suppresses_browser_print_metadata(): void
    {
        $coordinator = $this->makeUserWithRoles(['koordinator_alquran'], $this->sdUnit->id);

        // Even if the unit has an uploaded JPEG logo (which turns transparent shield corners black),
        // the Ummi report must prefer the official transparent PNG unit logo.
        $this->sdUnit->update(['logo' => 'unit-logos/sd-black-bg.jpg']);

        $resolvedLogo = (new QuranSetupService())->resolveUnitLogoUrl($this->sdUnit->fresh());
        $this->assertStringContainsString('images/landing/logo-sd.png', $resolvedLogo);
        $this->assertStringNotContainsString('sd-black-bg.jpg', $resolvedLogo);

        $kls = Classroom::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'name' => '3A',
            'level' => '3',
        ]);
        $student = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls->id,
            'nis' => 'SD991',
            'full_name' => 'A. Rayyan Reyndra Alfarezqi',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.reports.print', [
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'student_ids' => $student->id,
            ]))
            ->assertOk()
            ->assertSee('margin: 0;', false)
            ->assertSee('class="print-shell"', false)
            ->assertSee('images/landing/logo-sd.png', false)
            ->assertSee('images/logo-ummi.png', false)
            ->assertDontSee('sd-black-bg.jpg', false);
    }

    public function test_signature_size_and_position_settings_support_wide_range_without_height_cap(): void
    {
        $coordinator = $this->makeUserWithRoles(['koordinator_alquran'], $this->sdUnit->id);

        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->post(route('quran.settings.update'), [
                'school_name' => 'SD Namira',
                'ttd_tpq_width' => 280,
                'ttd_tpq_offset_x' => -15,
                'ttd_tpq_offset_y' => 12,
                'ttd_kepsek_width' => 300,
                'ttd_kepsek_offset_x' => 10,
                'ttd_kepsek_offset_y' => -18,
            ])
            ->assertRedirect();

        $setting = QuranSetting::where('unit_id', $this->sdUnit->id)->firstOrFail();
        $this->assertEquals(280, $setting->ttd_config['tpq_width']);
        $this->assertEquals(300, $setting->ttd_config['kepsek_width']);

        $setting->update([
            'ttd_kepala_tpq' => 'quran/signatures/sample-tpq.png',
            'ttd_kepala_sekolah' => 'quran/signatures/sample-kepsek.png',
        ]);

        $kls = Classroom::create([
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'name' => '3A',
            'level' => '3',
        ]);
        $student = Student::create([
            'user_id' => User::factory()->create()->id,
            'unit_id' => $this->sdUnit->id,
            'academic_year_id' => $this->activeYear->id,
            'classroom_id' => $kls->id,
            'nis' => 'SD992',
            'full_name' => 'Ahmad Farhan',
            'gender' => 'L',
            'status' => 'active',
        ]);

        $this->actingAs($coordinator)
            ->withSession(['active_unit_id' => $this->sdUnit->id])
            ->get(route('quran.reports.print', [
                'academic_year_id' => $this->activeYear->id,
                'semester' => 'ganjil',
                'student_ids' => $student->id,
            ]))
            ->assertOk()
            ->assertSee('width: 280px; height: auto; max-width: none;', false)
            ->assertSee('width: 300px; height: auto; max-width: none;', false)
            ->assertDontSee('max-height: 66px', false);
    }
}
