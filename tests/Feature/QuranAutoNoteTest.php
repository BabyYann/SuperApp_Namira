<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Academic\Models\Classroom;
use App\Modules\Academic\Models\Student;
use App\Modules\Quran\Models\QuranAssessment;
use App\Modules\Quran\Models\QuranEnrollment;
use App\Modules\Quran\Models\QuranGroup;
use App\Modules\Quran\Models\QuranLevel;
use App\Modules\Quran\Models\QuranRubricItem;
use App\Modules\Quran\Services\QuranAutoNoteService;
use App\Modules\Quran\Services\QuranSetupService;
use App\Modules\Yayasan\Models\AcademicYear;
use App\Modules\Yayasan\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class QuranAutoNoteTest extends TestCase
{
    use RefreshDatabase;

    private QuranAutoNoteService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new QuranAutoNoteService();
    }

    public function test_empty_or_dash_only_scores_return_empty_note(): void
    {
        $res = $this->service->analyzeAndGenerate([
            ['title' => 'Huruf tunggal Hijaiyah', 'category' => 'materi', 'grade' => '-'],
            ['title' => 'An - Naas', 'category' => 'surah_pendek', 'grade' => ''],
        ], ['student_id' => 1, 'level_id' => 1, 'level_name' => 'Jilid 1']);

        $this->assertSame('', $res['note']);
        $this->assertSame('EMPTY', $res['profile']);
        $this->assertSame(0, $res['stats']['total']);
    }

    public function test_all_26_grade_combination_profiles_are_reachable_clean_and_within_limit(): void
    {
        $scenarios = [
            'SINGLE_A' => [['A']],
            'SINGLE_B' => [['B']],
            'SINGLE_C' => [['C']],
            'SINGLE_D' => [['D']],
            'ALL_A' => [['A', 'A', 'A', 'A']],
            'ALL_B' => [['B', 'B', 'B', 'B']],
            'ALL_C' => [['C', 'C', 'C', 'C']],
            'ALL_D' => [['D', 'D', 'D', 'D']],
            'AB_DOM_A' => [['A', 'A', 'A', 'B']],
            'AB_BALANCED' => [['A', 'A', 'B', 'B']],
            'AB_DOM_B' => [['A', 'B', 'B', 'B']],
            'AC_DOM_A' => [['A', 'A', 'A', 'C']],
            'AC_DOM_C' => [['A', 'C', 'C', 'C']],
            'AD_POLARIZED' => [['A', 'A', 'D', 'D']],
            'BC_DOM_B' => [['B', 'B', 'B', 'C']],
            'BC_DOM_C' => [['B', 'C', 'C', 'C']],
            'BD_MIX' => [['B', 'B', 'D', 'D']],
            'CD_DOM_C' => [['C', 'C', 'C', 'D']],
            'CD_DOM_D' => [['C', 'D', 'D', 'D']],
            'ABC_HIGH' => [['A', 'A', 'B', 'C']],
            'ABC_MID' => [['A', 'B', 'C', 'C']],
            'ABD_MIX' => [['A', 'B', 'B', 'D']],
            'ACD_MIX' => [['A', 'C', 'C', 'D']],
            'BCD_MID' => [['B', 'B', 'C', 'D']],
            'BCD_LOW' => [['B', 'C', 'D', 'D']],
            'ABCD_HIGH' => [['A', 'A', 'B', 'C', 'D']],
            'ABCD_LOW' => [['A', 'B', 'C', 'D', 'D']],
        ];

        $sampleRubrics = [
            ['title' => 'Bacaan ghunnah/dengung', 'category' => 'materi'],
            ['title' => 'Al - Zalzalah', 'category' => 'surah_pendek'],
            ['title' => 'Hadist Kebersihan', 'category' => 'hadist'],
            ['title' => 'Doa Masuk Masjid', 'category' => 'doa_harian'],
            ['title' => 'Niat Sholat Dhuha', 'category' => 'niat_sholat'],
        ];

        foreach ($scenarios as $expectedProfile => [$gradeList]) {
            $items = [];
            foreach ($gradeList as $idx => $g) {
                $rub = $sampleRubrics[$idx % count($sampleRubrics)];
                $items[] = [
                    'title' => $rub['title'],
                    'category' => $rub['category'],
                    'grade' => $g,
                ];
            }

            for ($variant = 0; $variant < 4; $variant++) {
                $res = $this->service->analyzeAndGenerate($items, [
                    'student_id' => 42,
                    'level_id' => 5,
                    'level_name' => 'Jilid 5',
                    'semester' => 'ganjil',
                    'variant' => $variant,
                ]);

                $this->assertSame($expectedProfile, $res['profile'], "Failed profile for {$expectedProfile}");
                $this->assertNotEmpty($res['note'], "Empty note for {$expectedProfile}");
                $this->assertLessThanOrEqual(
                    QuranAutoNoteService::MAX_AUTO_LENGTH,
                    mb_strlen($res['note']),
                    "Note exceeded max length for {$expectedProfile} v{$variant}: {$res['note']}"
                );
                $this->assertMatchesRegularExpression(
                    '/\.$/',
                    $res['note'],
                    "Note must end cleanly on a sentence boundary for {$expectedProfile}"
                );
            }
        }
    }

    public function test_spotlights_specific_bottleneck_item_and_handles_long_titles_gracefully(): void
    {
        $items = [
            ['title' => 'Fashohah', 'category' => 'materi', 'grade' => 'A'],
            ['title' => 'Tartil', 'category' => 'materi', 'grade' => 'A'],
            ['title' => 'At - Tin', 'category' => 'surah_pendek', 'grade' => 'A'],
            ['title' => 'Al - Insyirah', 'category' => 'surah_pendek', 'grade' => 'B'],
        ];

        $res = $this->service->analyzeAndGenerate($items, [
            'student_id' => 10,
            'level_id' => 7,
            'level_name' => "Al-Qur'an",
            'semester' => 'ganjil',
        ]);

        $this->assertSame('AB_DOM_A', $res['profile']);
        $this->assertSame('alquran', $res['stage']);
        $this->assertStringContainsString('Surah Al-Insyirah', $res['note']);

        // Very long title (> 36 chars) falls back gracefully to category label
        $longTitleItems = [
            ['title' => 'Huruf tunggal Hijaiyah', 'category' => 'materi', 'grade' => 'A'],
            ['title' => 'An - Naas', 'category' => 'surah_pendek', 'grade' => 'A'],
            ['title' => 'Hadist Larangan Makan dan Minum Sambil Berdiri', 'category' => 'hadist', 'grade' => 'C'],
        ];

        $longRes = $this->service->analyzeAndGenerate($longTitleItems, [
            'student_id' => 11,
            'level_id' => 1,
            'level_name' => 'Jilid 1',
            'semester' => 'ganjil',
        ]);

        $this->assertSame('AC_DOM_A', $longRes['profile']);
        $this->assertStringContainsString('Hafalan Hadits', $longRes['note']);
        $this->assertLessThanOrEqual(QuranAutoNoteService::MAX_AUTO_LENGTH, mb_strlen($longRes['note']));
    }

    public function test_stage_awareness_and_variant_diversity(): void
    {
        $items = [
            ['title' => 'Fashohah', 'category' => 'materi', 'grade' => 'A'],
            ['title' => 'Juz 30', 'category' => 'surah_pendek', 'grade' => 'A'],
        ];

        $jilid1 = $this->service->analyzeAndGenerate($items, ['student_id' => 1, 'level_id' => 1, 'level_name' => 'Jilid 1']);
        $tahfidz = $this->service->analyzeAndGenerate($items, ['student_id' => 1, 'level_id' => 11, 'level_name' => 'Tahfidz']);
        $munaqosyah = $this->service->analyzeAndGenerate($items, ['student_id' => 1, 'level_id' => 10, 'level_name' => 'Munaqosyah']);

        $this->assertSame('dasar', $jilid1['stage']);
        $this->assertSame('tahfidz', $tahfidz['stage']);
        $this->assertSame('munaqosyah', $munaqosyah['stage']);
        $this->assertStringContainsString('Jilid 1', $jilid1['note']);
        $this->assertStringContainsString('Tahfidz', $tahfidz['note']);
        $this->assertStringContainsString('Munaqosyah', $munaqosyah['note']);

        // Cycling variants produces distinct wording
        $uniqueVariants = [];
        for ($v = 0; $v < 4; $v++) {
            $uniqueVariants[] = $this->service->generate($items, [
                'student_id' => 7,
                'level_id' => 1,
                'level_name' => 'Jilid 1',
                'semester' => 'ganjil',
                'variant' => $v,
            ]);
        }
        $this->assertCount(4, array_unique($uniqueVariants));
    }

    public function test_controller_store_auto_generates_note_when_blank_and_respects_manual_mode(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['guru_alquran', 'koordinator_alquran', 'siswa'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }

        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'ganjil', 'is_active' => true]);
        $unit = Unit::create([
            'name' => 'SD Namira',
            'code' => 'SD',
            'category' => 'SD',
            'level' => 'Nasional',
            'unit_type' => 'formal_school',
        ]);
        (new QuranSetupService())->ensureUnitDefaults($unit);

        $guru = User::factory()->create();
        setPermissionsTeamId($unit->id);
        $guru->assignRole('guru_alquran');

        $jilid3 = QuranLevel::where('unit_id', $unit->id)->where('name', 'Jilid 3')->firstOrFail();
        $group = QuranGroup::create([
            'unit_id' => $unit->id,
            'academic_year_id' => $year->id,
            'level_id' => $jilid3->id,
            'name' => 'Jilid 3 A',
            'teacher_id' => $guru->id,
        ]);

        $kls = Classroom::create(['unit_id' => $unit->id, 'academic_year_id' => $year->id, 'name' => '3A', 'level' => '3']);

        $makeStudent = function (string $nis, string $name) use ($unit, $year, $kls, $group, $jilid3): Student {
            $st = Student::create([
                'user_id' => User::factory()->create()->id,
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'classroom_id' => $kls->id,
                'nis' => $nis,
                'full_name' => $name,
                'gender' => 'L',
                'status' => 'active',
            ]);
            QuranEnrollment::create([
                'unit_id' => $unit->id,
                'academic_year_id' => $year->id,
                'student_id' => $st->id,
                'group_id' => $group->id,
                'level_id' => $jilid3->id,
                'status' => 'active',
                'started_at' => '2026-07-15',
            ]);

            return $st;
        };

        $studentAuto = $makeStudent('Q101', 'Ahmad Auto');
        $studentManualEmpty = $makeStudent('Q102', 'Budi Manual Kosong');
        $studentManualCustom = $makeStudent('Q103', 'Citra Manual Kustom');

        $materiItems = QuranRubricItem::where('level_id', $jilid3->id)->where('scope', 'level')->where('category', 'materi')->get();
        $surahItems = QuranRubricItem::where('level_id', $jilid3->id)->where('scope', 'level')->where('category', 'surah_pendek')->get();

        $m1 = $materiItems[0];
        $s1 = $surahItems[0];
        $s2 = $surahItems[1];

        $customLongNote = str_repeat('Ananda sangat rajin belajar dan selalu membawa buku prestasi Ummi setiap hari. ', 5); // ~395 chars (<500)

        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $unit->id])
            ->post(route('quran.assessments.store'), [
                'group_id' => $group->id,
                'academic_year_id' => $year->id,
                'semester' => 'ganjil',
                'entries' => [
                    [
                        'student_id' => $studentAuto->id,
                        'grades' => [
                            (string) $m1->id => 'A',
                            (string) $s1->id => 'A',
                            (string) $s2->id => 'B',
                        ],
                        'teacher_note' => '',
                        'note_mode' => 'auto',
                    ],
                    [
                        'student_id' => $studentManualEmpty->id,
                        'grades' => [
                            (string) $m1->id => 'A',
                        ],
                        'teacher_note' => '',
                        'note_mode' => 'manual',
                    ],
                    [
                        'student_id' => $studentManualCustom->id,
                        'grades' => [
                            (string) $m1->id => 'C',
                        ],
                        'teacher_note' => $customLongNote,
                        'note_mode' => 'manual',
                    ],
                ],
            ])->assertRedirect();

        $assessAuto = QuranAssessment::where('student_id', $studentAuto->id)->firstOrFail();
        $assessManualEmpty = QuranAssessment::where('student_id', $studentManualEmpty->id)->firstOrFail();
        $assessManualCustom = QuranAssessment::where('student_id', $studentManualCustom->id)->firstOrFail();

        // 1. Blank auto-mode student automatically received rich generated note referencing Jilid 3 & lagging Surah
        $this->assertNotEmpty($assessAuto->teacher_note);
        $this->assertStringContainsString('Jilid 3', $assessAuto->teacher_note);

        // 2. Intentional manual empty is respected as null
        $this->assertNull($assessManualEmpty->teacher_note);

        // 3. Long custom manual note (up to 500 chars) is preserved verbatim
        $this->assertSame(trim($customLongNote), $assessManualCustom->teacher_note);

        // 4. Auto-generated note renders cleanly on F4 printed report card
        $this->actingAs($guru)
            ->withSession(['active_unit_id' => $unit->id])
            ->get(route('quran.reports.print', [
                'academic_year_id' => $year->id,
                'semester' => 'ganjil',
                'student_ids' => $studentAuto->id,
            ]))
            ->assertOk()
            ->assertSee($assessAuto->teacher_note, false);
    }
}
