<?php

namespace App\Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Academic\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class StudentController extends Controller
{
    private const GLOBAL_OVERSIGHT_ROLES = [
        'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
    ];

    private const GLOBAL_WRITE_ROLES = [
        'super_admin_yayasan', 'admin_yayasan',
    ];

    private const MANAGEMENT_ROLES = [
        'super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'staff_unit', 'kepala_sekolah',
    ];

    private const FINANCE_VIEW_ROLES = [
        'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
        'admin_unit', 'kepala_sekolah', 'finance', 'staff_admin_keuangan',
    ];

    private const VA_EDIT_ROLES = [
        'super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'finance', 'staff_admin_keuangan',
    ];

    private const VIEW_ALLOWED_ROLES = [
        'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
        'admin_unit', 'staff_yayasan', 'staff_unit', 'kepala_sekolah',
        'teacher', 'guru', 'guru_alquran', 'koordinator_alquran', 'wali_kelas',
        'koordinator_kurikulum', 'koordinator_kesiswaan', 'bk', 'counseling',
        'finance', 'staff_admin_keuangan',
    ];

    private function authorizeStudentViewing(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(self::VIEW_ALLOWED_ROLES)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk melihat database siswa.');
        }
    }

    private function authorizeStudentManagement(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(self::MANAGEMENT_ROLES)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk menambah, mengubah, atau menghapus data siswa.');
        }
    }

    private function authorizeVaManagement(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(self::VA_EDIT_ROLES)) {
            abort(403, 'Akses Ditolak: Hanya Admin/Keuangan yang memiliki wewenang memperbarui Nomor Virtual Account (VA).');
        }
    }

    private function resolveAuthorizedUnitId(?int $requestedUnitId = null, bool $allowGlobalOversight = false): int
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Akses Ditolak.');
        }

        $isGlobal = $user->hasAnyRole($allowGlobalOversight ? self::GLOBAL_OVERSIGHT_ROLES : self::GLOBAL_WRITE_ROLES);
        if ($isGlobal) {
            $unitId = $requestedUnitId ?: (session('active_unit_id') ? (int) session('active_unit_id') : null);
            if (!$unitId) {
                $unitId = \App\Modules\Yayasan\Models\Unit::first()?->id;
            }
            if (!$unitId) {
                abort(422, 'Unit sekolah aktif belum tersedia.');
            }
            return (int) $unitId;
        }

        $teacherProfile = $user->teacher_profile ?? \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first();
        $unitId = $teacherProfile?->unit_id ?: (session('active_unit_id') ? (int) session('active_unit_id') : null);

        if (!$unitId) {
            abort(403, 'Akses Ditolak: Unit sekolah Anda belum ditentukan.');
        }

        if (method_exists($user, 'canAccessUnit') && !$user->canAccessUnit((int) $unitId)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki akses ke unit tersebut.');
        }

        return (int) $unitId;
    }

    private function userCanAccessStudent(User $user, Student $student, bool $allowGlobalOversight = true): bool
    {
        if ($user->hasAnyRole($allowGlobalOversight ? self::GLOBAL_OVERSIGHT_ROLES : self::GLOBAL_WRITE_ROLES)) {
            return true;
        }

        $teacherProfile = $user->teacher_profile ?? \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first();
        $userUnitId = $teacherProfile?->unit_id ?: (session('active_unit_id') ? (int) session('active_unit_id') : null);

        if (!$userUnitId) {
            return false;
        }

        return (int) $student->unit_id === (int) $userUnitId;
    }

    private function userIsExclusiveToStudent(?User $user, int $studentId): bool
    {
        if (!$user) {
            return false;
        }

        if (Student::where('user_id', $user->id)->where('id', '!=', $studentId)->exists()) {
            return false;
        }
        if (\App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->exists()) {
            return false;
        }
        if (\App\Modules\Employee\Models\Staff::where('user_id', $user->id)->exists()) {
            return false;
        }
        if (Schema::hasTable('spmb_applicants') && DB::table('spmb_applicants')->where('user_id', $user->id)->exists()) {
            return false;
        }

        $nonStudentRoleExists = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', get_class($user))
            ->whereNotIn('roles.name', ['siswa', 'student'])
            ->exists();

        return !$nonStudentRoleExists;
    }

    private function stripBom(?string $value): string
    {
        if ($value === null) {
            return '';
        }
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }

    private function detectCsvDelimiter(string $sampleLine): string
    {
        $sampleLine = $this->stripBom($sampleLine);
        $counts = [
            ',' => substr_count($sampleLine, ','),
            ';' => substr_count($sampleLine, ';'),
            "\t" => substr_count($sampleLine, "\t"),
        ];
        arsort($counts);
        $best = array_key_first($counts);
        return ($counts[$best] ?? 0) > 0 ? $best : ',';
    }

    private function normalizeNullable($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private function mapStudentHeaderColumns(array $header, bool $hasNisnDefault = true): array
    {
        $normalized = array_map(function ($col) {
            return strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $this->stripBom((string) $col)), '_'));
        }, $header);

        $find = function (array $candidates) use ($normalized): ?int {
            foreach ($normalized as $idx => $name) {
                if (in_array($name, $candidates, true)) {
                    return $idx;
                }
            }
            foreach ($normalized as $idx => $name) {
                foreach ($candidates as $cand) {
                    if ($cand !== '' && str_contains($name, $cand)) {
                        return $idx;
                    }
                }
            }
            return null;
        };

        $nameIdx = $find(['nama', 'nama_lengkap', 'full_name', 'name', 'nama_siswa']);
        $emailIdx = $find(['email', 'e_mail', 'akun_email']);
        $nisIdx = $find(['nis', 'no_induk', 'nomor_induk']);
        $nisnIdx = $find(['nisn']);
        $genderIdx = $find(['gender', 'jenis_kelamin', 'jk', 'l_p', 'lp', 'kelamin']);

        return [
            'name' => $nameIdx ?? 0,
            'email' => $emailIdx ?? 1,
            'nis' => $nisIdx ?? 2,
            'nisn' => $nisnIdx ?? ($hasNisnDefault ? 3 : null),
            'gender' => $genderIdx ?? ($hasNisnDefault ? 4 : 3),
        ];
    }

    private function neutralizeSpreadsheetCell($value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    private function applyStudentSorting($query, ?string $sort): string
    {
        $allowed = ['name_asc', 'name_desc', 'newest', 'nis_asc'];
        $resolved = in_array($sort, $allowed, true) ? $sort : 'name_asc';

        return match ($resolved) {
            'name_desc' => tap($resolved, fn () => $query->orderBy('full_name', 'desc')),
            'newest' => tap($resolved, fn () => $query->latest('id')),
            'nis_asc' => tap($resolved, fn () => $query->orderByRaw('CASE WHEN nis IS NULL OR nis = "" THEN 1 ELSE 0 END')->orderBy('nis')->orderBy('full_name')),
            default => tap('name_asc', fn () => $query->orderBy('full_name', 'asc')),
        };
    }

    private function buildFilteredStudentsQuery(int $unitId, bool $canViewFinance, ?\App\Modules\Academic\Models\Classroom $homeroomClass, string $activeScope)
    {
        $requestedClassroomId = request('classroom_id');

        $query = Student::with([
            'user:id,name,email',
            'classroom:id,unit_id,name,level,homeroom_teacher_id',
            'classroom.homeroomTeacher:id,user_id,full_name',
            'classroom.homeroomTeacher.user:id,name',
            'academicYear:id,name,is_active',
        ])
            ->where('unit_id', $unitId)
            ->when(request('search'), function ($q, $search) use ($canViewFinance) {
                $escaped = addcslashes(trim((string) $search), '%_\\');
                if ($escaped === '') {
                    return;
                }
                $q->where(function ($sub) use ($escaped, $canViewFinance) {
                    $sub->where('full_name', 'like', "%{$escaped}%")
                        ->orWhere('nis', 'like', "%{$escaped}%")
                        ->orWhere('nisn', 'like', "%{$escaped}%")
                        ->orWhere('parent_name', 'like', "%{$escaped}%")
                        ->orWhere('parent_phone', 'like', "%{$escaped}%")
                        ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$escaped}%"));
                    if ($canViewFinance) {
                        $sub->orWhere('va_number', 'like', "%{$escaped}%");
                    }
                });
            })
            ->when(request('gender'), fn ($q, $gender) => $q->where('gender', $gender))
            ->when(request('academic_year_id'), fn ($q, $yearId) => $q->where('academic_year_id', $yearId));

        if ($activeScope === 'homeroom' && $homeroomClass) {
            $query->where('classroom_id', $homeroomClass->id);
        } elseif ($requestedClassroomId) {
            $query->where('classroom_id', $requestedClassroomId);
        }

        return $query;
    }

    public function index()
    {
        $this->authorizeStudentViewing();

        $user = auth()->user();
        $isGlobalAdmin = $user && $user->hasAnyRole(self::GLOBAL_OVERSIGHT_ROLES);
        $canManage = (bool) ($user && $user->hasAnyRole(self::MANAGEMENT_ROLES));
        $canViewFinance = (bool) ($user && $user->hasAnyRole(self::FINANCE_VIEW_ROLES));
        $canEditVa = (bool) ($user && $user->hasAnyRole(self::VA_EDIT_ROLES));

        // Teacher Profile
        $teacherProfile = $user ? ($user->teacher_profile ?? \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first()) : null;

        // Strict Unit Scoping
        $requestedUnitId = request('unit_id') ? (int) request('unit_id') : null;
        $unitId = $this->resolveAuthorizedUnitId($requestedUnitId, true);

        $activeUnit = \App\Modules\Yayasan\Models\Unit::find($unitId);
        $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();

        // Check if user is homeroom teacher (Walas) in this unit
        $homeroomClass = null;
        if ($teacherProfile) {
            $homeroomClass = \App\Modules\Academic\Models\Classroom::where('homeroom_teacher_id', $teacherProfile->id)
                ->where('unit_id', $unitId)
                ->first();
        }

        // Determine active scope:
        // Default for Walas is 'homeroom' (prioritizing their own class)
        $requestedScope = request('scope');
        $requestedClassroomId = request('classroom_id');

        if ($homeroomClass) {
            if (!$requestedScope && !$requestedClassroomId && !request()->has('search')) {
                $activeScope = 'homeroom';
            } elseif ($requestedScope === 'all') {
                $activeScope = 'all';
            } elseif ($requestedClassroomId) {
                $activeScope = ($requestedClassroomId == $homeroomClass->id) ? 'homeroom' : 'all';
            } else {
                $activeScope = $requestedScope ?: 'homeroom';
            }
        } else {
            $activeScope = 'all';
        }

        $studentsQuery = $this->buildFilteredStudentsQuery($unitId, $canViewFinance, $homeroomClass, $activeScope);
        $resolvedSort = $this->applyStudentSorting($studentsQuery, request('sort'));

        $includeSensitiveBiodata = $canManage || $isGlobalAdmin;

        $students = $studentsQuery
            ->paginate(30)
            ->withQueryString()
            ->through(function (Student $s) use ($canViewFinance, $includeSensitiveBiodata) {
                $row = [
                    'id' => $s->id,
                    'unit_id' => $s->unit_id,
                    'classroom_id' => $s->classroom_id,
                    'academic_year_id' => $s->academic_year_id,
                    'full_name' => $s->full_name,
                    'nis' => $s->nis,
                    'nisn' => $s->nisn,
                    'gender' => $s->gender,
                    'photo' => $s->photo,
                    'parent_name' => $s->parent_name,
                    'parent_phone' => $s->parent_phone,
                    'user' => $s->user ? [
                        'id' => $s->user->id,
                        'name' => $s->user->name,
                        'email' => $s->user->email,
                    ] : null,
                    'classroom' => $s->classroom ? [
                        'id' => $s->classroom->id,
                        'name' => $s->classroom->name,
                        'level' => $s->classroom->level,
                        'homeroom_teacher' => $s->classroom->homeroomTeacher ? [
                            'id' => $s->classroom->homeroomTeacher->id,
                            'full_name' => $s->classroom->homeroomTeacher->full_name,
                            'user' => $s->classroom->homeroomTeacher->user ? [
                                'name' => $s->classroom->homeroomTeacher->user->name,
                            ] : null,
                        ] : null,
                    ] : null,
                    'academic_year' => $s->academicYear ? [
                        'id' => $s->academicYear->id,
                        'name' => $s->academicYear->name,
                    ] : null,
                ];

                if ($canViewFinance) {
                    $row['va_number'] = $s->va_number;
                }

                if ($includeSensitiveBiodata) {
                    $row['pob'] = $s->pob;
                    $row['dob'] = $s->dob ? $s->dob->format('Y-m-d') : null;
                    $row['address'] = $s->address;
                    $row['guardian_name'] = $s->guardian_name;
                    $row['guardian_phone'] = $s->guardian_phone;
                }

                return $row;
            });

        // Classrooms in this unit
        $classrooms = \App\Modules\Academic\Models\Classroom::with('homeroomTeacher')
             ->where('unit_id', $unitId)
             ->orderBy('level')
             ->orderBy('name')
             ->get();
        
        $academicYears = \App\Modules\Yayasan\Models\AcademicYear::orderBy('id', 'desc')->get();

        $homeroomStudentsCount = $homeroomClass ? Student::where('classroom_id', $homeroomClass->id)->count() : 0;
        $totalUnitStudentsCount = Student::where('unit_id', $unitId)->count();

        return Inertia::render('Academic/Students/Index', [
            'students' => $students,
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'activeYear' => $activeYear,
            'canManage' => $canManage,
            'canViewFinance' => $canViewFinance,
            'canEditVa' => $canEditVa,
            'isTeacher' => (bool)$teacherProfile,
            'isHomeroom' => (bool)$homeroomClass,
            'homeroomClass' => $homeroomClass ? [
                'id' => $homeroomClass->id,
                'name' => $homeroomClass->name,
                'level' => $homeroomClass->level,
                'student_count' => $homeroomStudentsCount,
            ] : null,
            'activeScope' => $activeScope,
            'activeUnit' => $activeUnit ? [
                'id' => $activeUnit->id,
                'name' => $activeUnit->name,
                'code' => $activeUnit->code,
            ] : null,
            'totalUnitStudents' => $totalUnitStudentsCount,
            'filters' => [
                'search' => request('search', ''),
                'gender' => request('gender', ''),
                'classroom_id' => $activeScope === 'homeroom' ? ($homeroomClass?->id ?? '') : ($requestedClassroomId ?: ''),
                'academic_year_id' => request('academic_year_id', ''),
                'scope' => $activeScope,
                'sort' => $resolvedSort,
            ],
        ]);
    }

    /**
     * Export filtered student list as Excel (.xlsx) or CSV (.csv) with formula-injection protection.
     */
    public function export(Request $request)
    {
        $this->authorizeStudentViewing();

        $user = auth()->user();
        $isGlobalAdmin = $user && $user->hasAnyRole(self::GLOBAL_OVERSIGHT_ROLES);
        $canManage = (bool) ($user && $user->hasAnyRole(self::MANAGEMENT_ROLES));
        $canViewFinance = (bool) ($user && $user->hasAnyRole(self::FINANCE_VIEW_ROLES));
        $includeSensitiveBiodata = $canManage || $isGlobalAdmin;

        $teacherProfile = $user ? ($user->teacher_profile ?? \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first()) : null;
        $requestedUnitId = $request->query('unit_id') ? (int) $request->query('unit_id') : null;
        $unitId = $this->resolveAuthorizedUnitId($requestedUnitId, true);
        $activeUnit = \App\Modules\Yayasan\Models\Unit::find($unitId);

        $homeroomClass = $teacherProfile
            ? \App\Modules\Academic\Models\Classroom::where('homeroom_teacher_id', $teacherProfile->id)->where('unit_id', $unitId)->first()
            : null;
        $activeScope = ($homeroomClass && $request->query('scope') === 'homeroom') ? 'homeroom' : 'all';

        $query = $this->buildFilteredStudentsQuery($unitId, $canViewFinance, $homeroomClass, $activeScope);
        $this->applyStudentSorting($query, $request->query('sort'));
        $rows = $query->get();

        $headers = [
            'No', 'Nama Lengkap', 'Email', 'NIS', 'NISN', 'L/P',
            'Kelas', 'Wali Kelas', 'Tahun Ajaran', 'Nama Orang Tua', 'No. HP Orang Tua',
        ];
        if ($canViewFinance) {
            $headers[] = 'Nomor VA';
        }
        if ($includeSensitiveBiodata) {
            $headers = array_merge($headers, ['Tempat Lahir', 'Tanggal Lahir', 'Alamat', 'Nama Wali', 'No. HP Wali']);
        }

        $unitSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', strtolower($activeUnit?->code ?: $activeUnit?->name ?: 'unit'));
        $dateTag = now()->format('Ymd_His');
        $format = strtolower((string) $request->query('format', 'xlsx'));

        $buildRow = function (Student $s, int $idx) use ($canViewFinance, $includeSensitiveBiodata): array {
            $walas = $s->classroom?->homeroomTeacher?->full_name
                ?? $s->classroom?->homeroomTeacher?->user?->name
                ?? '-';
            $data = [
                (string) ($idx + 1),
                $this->neutralizeSpreadsheetCell($s->full_name),
                $this->neutralizeSpreadsheetCell($s->user?->email ?? ''),
                $this->neutralizeSpreadsheetCell($s->nis ?? ''),
                $this->neutralizeSpreadsheetCell($s->nisn ?? ''),
                $s->gender === 'P' ? 'P' : 'L',
                $this->neutralizeSpreadsheetCell($s->classroom?->name ?? ''),
                $this->neutralizeSpreadsheetCell($walas),
                $this->neutralizeSpreadsheetCell($s->academicYear?->name ?? ''),
                $this->neutralizeSpreadsheetCell($s->parent_name ?? ''),
                $this->neutralizeSpreadsheetCell($s->parent_phone ?? ''),
            ];
            if ($canViewFinance) {
                $data[] = $this->neutralizeSpreadsheetCell($s->va_number ?? '');
            }
            if ($includeSensitiveBiodata) {
                $data[] = $this->neutralizeSpreadsheetCell($s->pob ?? '');
                $data[] = $s->dob ? $s->dob->format('Y-m-d') : '';
                $data[] = $this->neutralizeSpreadsheetCell($s->address ?? '');
                $data[] = $this->neutralizeSpreadsheetCell($s->guardian_name ?? '');
                $data[] = $this->neutralizeSpreadsheetCell($s->guardian_phone ?? '');
            }
            return $data;
        };

        if ($format === 'csv') {
            $filename = "data_siswa_{$unitSlug}_{$dateTag}.csv";
            return response()->streamDownload(function () use ($headers, $rows, $buildRow) {
                $out = fopen('php://output', 'w');
                // UTF-8 BOM for Indonesian Excel compatibility
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers);
                foreach ($rows as $idx => $student) {
                    fputcsv($out, $buildRow($student, $idx));
                }
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Siswa');

        foreach ($headers as $colIdx => $title) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue("{$colLetter}1", $title);
        }

        $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '00796B'],
            ],
        ]);

        foreach ($rows as $idx => $student) {
            $rowNum = $idx + 2;
            $values = $buildRow($student, $idx);
            foreach ($values as $colIdx => $val) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
                $sheet->setCellValueExplicit(
                    "{$colLetter}{$rowNum}",
                    $val,
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }
        }

        for ($c = 1; $c <= count($headers); $c++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        $filename = "data_siswa_{$unitSlug}_{$dateTag}.xlsx";
        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Download clean import templates (Excel / CSV / Update VA).
     */
    public function downloadTemplate(Request $request)
    {
        $type = strtolower((string) $request->query('type', 'excel'));

        if ($type === 'va') {
            $this->authorizeVaManagement();
            return response()->streamDownload(function () {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['NIS', 'VA_NUMBER']);
                fputcsv($out, ['0418', '988001000418']);
                fputcsv($out, ['0419', '988001000419']);
                fclose($out);
            }, 'template_update_va_siswa.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $this->authorizeStudentManagement();

        if ($type === 'csv') {
            return response()->streamDownload(function () {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Nama', 'Email', 'NIS', 'NISN', 'Gender']);
                fputcsv($out, ['Ahmad Fauzan', 'fauzan@namira.school', '0420', '0151234567', 'L']);
                fputcsv($out, ['Aisyah Putri', 'aisyah@namira.school', '0421', '0151234568', 'P']);
                fclose($out);
            }, 'template_import_siswa.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Template Import Siswa');

        $headers = ['Nama', 'Email', 'NIS', 'NISN', 'Gender'];
        $samples = [
            ['Ahmad Fauzan', 'fauzan@namira.school', '0420', '0151234567', 'L'],
            ['Aisyah Putri', 'aisyah@namira.school', '0421', '0151234568', 'P'],
        ];

        foreach ($headers as $idx => $h) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $h);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getStyle('A1:E1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '00796B'],
            ],
        ]);

        foreach ($samples as $rIdx => $row) {
            $rowNum = $rIdx + 2;
            foreach ($row as $cIdx => $val) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit("{$col}{$rowNum}", $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'template_import_siswa.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function import(Request $request)
    {
        $this->authorizeStudentManagement();

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ], [
            'file.required' => 'Pilih file CSV terlebih dahulu.',
            'file.mimes' => 'Format file harus berupa CSV (.csv atau .txt).',
            'file.max' => 'Ukuran file CSV maksimal 2MB.',
        ]);

        $unitId = $this->resolveAuthorizedUnitId();
        $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();
        $file = $request->file('file');
        $handle = fopen($file->getPathname(), 'r');
        if ($handle === false) {
            return redirect()->back()->withErrors(['file' => 'Gagal membuka file CSV.']);
        }

        $count = 0;
        $skipped = 0;
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false || trim($this->stripBom($firstLine)) === '') {
                return redirect()->back()->withErrors(['file' => 'File CSV kosong.']);
            }

            $delimiter = $this->detectCsvDelimiter($firstLine);
            rewind($handle);

            $header = fgetcsv($handle, 0, $delimiter);
            if (!$header) {
                return redirect()->back()->withErrors(['file' => 'File CSV kosong.']);
            }

            $headerText = strtolower(implode(' ', array_map(fn ($v) => $this->stripBom((string) $v), $header)));
            if (!str_contains($headerText, 'nama') && !str_contains($headerText, 'name') && !str_contains($headerText, 'nis')) {
                return redirect()->back()->withErrors(['file' => 'Format header CSV tidak valid. Pastikan baris pertama berisi kolom Nama, Email, NIS, Gender.']);
            }

            $cols = $this->mapStudentHeaderColumns($header, str_contains($headerText, 'nisn'));

            DB::transaction(function () use ($handle, $delimiter, $cols, $unitId, $activeYear, &$count, &$skipped) {
                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    $name = trim($this->stripBom((string) ($row[$cols['name']] ?? '')));
                    $email = strtolower(trim($this->stripBom((string) ($row[$cols['email']] ?? ''))));
                    $nis = $this->normalizeNullable($row[$cols['nis']] ?? null);
                    $nisn = $cols['nisn'] !== null ? $this->normalizeNullable($row[$cols['nisn']] ?? null) : null;
                    $genderRaw = strtoupper(trim((string) ($row[$cols['gender']] ?? 'L')));
                    $gender = in_array($genderRaw, ['L', 'P'], true) ? $genderRaw : (str_starts_with($genderRaw, 'P') ? 'P' : 'L');

                    if ($name === '' && $email === '') {
                        continue;
                    }

                    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists()) {
                        $skipped++;
                        continue;
                    }

                    $nisClean = $nis ? mb_substr($nis, 0, 20) : null;
                    if ($nisClean !== null && Student::where('unit_id', $unitId)->where('nis', $nisClean)->exists()) {
                        $skipped++;
                        continue;
                    }

                    $password = $nisClean ?: 'siswa123';
                    $user = User::create([
                        'name' => mb_substr($name, 0, 255),
                        'email' => $email,
                        'password' => Hash::make($password),
                    ]);
                    $user->forceFill(['email_verified_at' => now()])->save();

                    setPermissionsTeamId($unitId);
                    $user->assignRole('siswa');

                    Student::create([
                        'user_id' => $user->id,
                        'unit_id' => $unitId,
                        'academic_year_id' => $activeYear?->id,
                        'full_name' => mb_substr($name, 0, 255),
                        'nis' => $nisClean,
                        'nisn' => $nisn ? mb_substr($nisn, 0, 20) : null,
                        'gender' => $gender,
                    ]);

                    $count++;
                }
            });
        } finally {
            setPermissionsTeamId($previousTeamId);
            fclose($handle);
        }

        $msg = "$count siswa berhasil diimport dari CSV.";
        if ($skipped > 0) {
            $msg .= " ($skipped baris dilewati karena email/NIS duplikat atau tidak valid.)";
        }

        return redirect()->back()->with('success', $msg);
    }

    public function importVa(Request $request)
    {
        $this->authorizeVaManagement();

        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:2048',
        ], [
            'file.required' => 'Pilih file CSV VA terlebih dahulu.',
            'file.mimes' => 'Format file harus berupa CSV (.csv atau .txt).',
            'file.max' => 'Ukuran file CSV maksimal 2MB.',
        ]);

        $unitId = $this->resolveAuthorizedUnitId();
        $file = $request->file('file');
        $handle = fopen($file->getPathname(), 'r');
        if ($handle === false) {
            return redirect()->back()->withErrors(['file' => 'Gagal membuka file CSV VA.']);
        }

        $count = 0;
        $failed = 0;
        $invalidFormat = 0;
        $duplicateVa = 0;

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false || trim($this->stripBom($firstLine)) === '') {
                return redirect()->back()->withErrors(['file' => 'File CSV VA kosong.']);
            }

            $delimiter = $this->detectCsvDelimiter($firstLine);
            rewind($handle);

            $firstRow = fgetcsv($handle, 0, $delimiter);
            $firstCell = strtolower(trim($this->stripBom((string) ($firstRow[0] ?? ''))));
            $secondCell = strtolower(trim($this->stripBom((string) ($firstRow[1] ?? ''))));
            $isHeader = str_contains($firstCell, 'nis') || str_contains($secondCell, 'va') || str_contains($secondCell, 'virtual');
            if (!$isHeader) {
                rewind($handle);
            }

            DB::transaction(function () use ($handle, $delimiter, $unitId, &$count, &$failed, &$invalidFormat, &$duplicateVa) {
                while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                    if (count($row) < 2) {
                        continue;
                    }

                    $nis = trim($this->stripBom((string) ($row[0] ?? '')));
                    $vaNumber = trim($this->stripBom((string) ($row[1] ?? '')));

                    if ($nis === '' && $vaNumber === '') {
                        continue;
                    }

                    // Reject Excel scientific notation (e.g., 9.88E+15) or non-numeric VA
                    if (preg_match('/[eE]\+/', $vaNumber) || !preg_match('/^\d{6,30}$/', $vaNumber)) {
                        $invalidFormat++;
                        continue;
                    }

                    $matches = Student::where('unit_id', $unitId)
                        ->where('nis', $nis)
                        ->get();

                    // Unambiguous leading-zero fallback (e.g., CSV "418" matching DB "0418")
                    if ($matches->isEmpty() && ctype_digit($nis)) {
                        $strippedNis = ltrim($nis, '0');
                        $matches = Student::where('unit_id', $unitId)
                            ->whereNotNull('nis')
                            ->get()
                            ->filter(fn ($s) => ctype_digit((string) $s->nis) && ltrim((string) $s->nis, '0') === $strippedNis)
                            ->values();
                    }

                    if ($matches->count() !== 1) {
                        $failed++;
                        continue;
                    }

                    $student = $matches->first();

                    // Prevent duplicate VA assigned to a different student
                    if (Student::where('va_number', $vaNumber)->where('id', '!=', $student->id)->exists()) {
                        $duplicateVa++;
                        continue;
                    }

                    $student->update(['va_number' => $vaNumber]);
                    $count++;
                }
            });
        } finally {
            fclose($handle);
        }

        $notes = [];
        if ($failed > 0) $notes[] = "$failed NIS tidak ditemukan/ganda";
        if ($invalidFormat > 0) $notes[] = "$invalidFormat format VA tidak valid";
        if ($duplicateVa > 0) $notes[] = "$duplicateVa VA sudah dipakai siswa lain";

        $message = "$count data VA Siswa berhasil diperbarui.";
        if (!empty($notes)) {
            $message .= ' (' . implode(', ', $notes) . '.)';
        }

        return redirect()->back()->with($count > 0 ? 'success' : 'warning', $message);
    }

    public function show(Student $student)
    {
        $this->authorizeStudentViewing();

        $user = auth()->user();
        $isGlobalAdmin = $user && $user->hasAnyRole(self::GLOBAL_OVERSIGHT_ROLES);
        $teacherProfile = $user ? ($user->teacher_profile ?? \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first()) : null;

        // Fail-closed cross-unit authorization check
        if (!$user || !$this->userCanAccessStudent($user, $student, true)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki akses untuk data siswa di unit lain.');
        }

        // Gather all user roles (global + student's unit) reliably without Spatie team cache mismatch
        $roleNames = $user ? \Illuminate\Support\Facades\DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', get_class($user))
            ->where(function ($q) use ($student) {
                $q->whereNull('model_has_roles.team_id')
                    ->orWhere('model_has_roles.team_id', $student->unit_id);
            })
            ->pluck('roles.name')
            ->unique()
            ->values()
            ->all() : [];

        $hasAnyRole = fn (array $allowed): bool => !empty(array_intersect($roleNames, $allowed));

        $canViewFinance = $hasAnyRole([
            'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
            'admin_unit', 'kepala_sekolah', 'finance', 'staff_admin_keuangan',
        ]);

        $student->load(['user', 'classroom.homeroomTeacher', 'academicYear', 'unit']);

        $isHomeroomOfStudent = $teacherProfile && $student->classroom
            && (int) $student->classroom->homeroom_teacher_id === (int) $teacherProfile->id;

        $canViewCounselingNotes = $isHomeroomOfStudent || $hasAnyRole([
            'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
            'admin_unit', 'kepala_sekolah', 'bk', 'counseling', 'koordinator_kesiswaan',
        ]);

        $canManageQuran = $hasAnyRole([
            'super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan',
            'admin_unit', 'kepala_sekolah', 'koordinator_kurikulum', 'koordinator_alquran',
        ]);

        $canAccessQuran = $canManageQuran || $hasAnyRole(['guru_alquran', 'teacher', 'wali_kelas']);

        // 1. Finance (strictly gated so unauthorized roles never receive financial payload)
        $financeData = null;
        if ($canViewFinance) {
            $unpaidBills = $student->bills()
                ->with('financeType')
                ->whereIn('status', ['unpaid', 'partial'])
                ->orderBy('due_date')
                ->get();

            $recentTransactions = $student->transactions()
                ->latest('transaction_date')
                ->take(10)
                ->get();

            $totalArrears = $unpaidBills->sum(fn ($bill) => max(0, $bill->final_amount - $bill->paid_amount));
            $totalPaid = $student->transactions()->sum('amount');

            $financeData = [
                'va_number' => $student->va_number,
                'total_arrears' => $totalArrears,
                'total_paid' => $totalPaid,
                'bills' => $unpaidBills,
                'transactions' => $recentTransactions,
            ];
        } else {
            // Mask VA number when user cannot view finance
            $student->va_number = null;
        }

        // 2. Program Al-Qur'an (Ummi) 360 summary
        $quranProfile = app(\App\Modules\Quran\Services\QuranStudentProfileService::class)->forStudent($student, false);
        $isStudentQuranTeacher = false;
        if (!$canManageQuran && ($quranProfile['current']['group_id'] ?? null) && $user && Schema::hasTable('quran_groups')) {
            $isStudentQuranTeacher = DB::table('quran_groups')
                ->where('id', $quranProfile['current']['group_id'])
                ->where(function ($q) use ($user) {
                    $q->where('teacher_id', $user->id)
                        ->orWhere('assistant_teacher_id', $user->id);
                })
                ->exists();
        }
        $canPrintQuranReport = (bool) (
            ($quranProfile['enabled'] ?? false)
            && ($canManageQuran || ($isStudentQuranTeacher && !($quranProfile['is_report_locked'] ?? false)))
        );

        // 3. Attendance & Recent Gate Check-ins
        $attendanceStats = \App\Models\StudentAttendance::where('student_id', $student->id)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $attendanceSummary = [
            'present' => (int) ($attendanceStats['H'] ?? 0),
            'sick' => (int) ($attendanceStats['S'] ?? 0),
            'permission' => (int) ($attendanceStats['I'] ?? 0),
            'alpha' => (int) ($attendanceStats['A'] ?? 0),
        ];

        $recentCheckins = \App\Modules\Academic\Models\StudentCheckin::where('student_id', $student->id)
            ->latest('checkin_date')
            ->take(5)
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'date' => \Carbon\Carbon::parse($c->checkin_date)->format('d M Y'),
                'time' => $c->checkin_time ? substr($c->checkin_time, 0, 5) : '-',
                'status' => $c->status,
            ])
            ->values();

        // 4. Class Promotion History
        $classPromotions = \App\Modules\Academic\Models\ClassPromotion::with([
            'fromClassroom', 'toClassroom', 'fromAcademicYear', 'toAcademicYear',
        ])
            ->where('student_id', $student->id)
            ->where(function ($q) {
                $q->whereNull('is_rolled_back')->orWhere('is_rolled_back', false);
            })
            ->orderByDesc('promoted_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'status' => $p->status,
                'status_label' => $p->status_label,
                'from_classroom' => $p->fromClassroom?->name ?? '-',
                'to_classroom' => $p->toClassroom?->name,
                'from_year' => $p->fromAcademicYear?->name ?? '-',
                'to_year' => $p->toAcademicYear?->name ?? '-',
                'promoted_at' => $p->promoted_at?->format('d M Y') ?? '-',
                'notes' => $p->notes,
            ])
            ->values();

        // 5. Extracurriculars (match exact grade per extracurricular_id + academic_year_id to avoid grade cross-leak)
        $exGradesByExId = \App\Modules\Extracurricular\Models\ExtracurricularGrade::where('student_id', $student->id)
            ->orderByDesc('academic_year_id')
            ->orderByDesc('id')
            ->get()
            ->groupBy('extracurricular_id');

        $extracurriculars = \App\Modules\Extracurricular\Models\ExtracurricularMember::where('student_id', $student->id)
            ->where('status', 'active')
            ->with(['extracurricular.room', 'extracurricular.instructors.user'])
            ->get()
            ->map(function ($m) use ($exGradesByExId) {
                $candidates = $exGradesByExId->get($m->extracurricular_id, collect());
                $grade = $candidates->first(function ($g) use ($m) {
                    $yearMatch = !$m->academic_year_id || (int) $g->academic_year_id === (int) $m->academic_year_id;
                    $semMatch = !$m->semester || $g->semester === $m->semester;
                    return $yearMatch && $semMatch;
                }) ?? $candidates->first();

                return [
                    'id' => $m->extracurricular?->id,
                    'name' => $m->extracurricular?->name ?? '-',
                    'category' => $m->extracurricular?->category_label ?? '-',
                    'schedule' => $m->extracurricular?->formatted_schedule ?? '-',
                    'location' => $m->extracurricular?->room?->name ?: ($m->extracurricular?->location_name ?: '-'),
                    'coach' => $m->extracurricular?->instructors->pluck('user.name')->filter()->join(', ') ?: '-',
                    'grade' => $grade?->predicate,
                    'grade_description' => $grade?->description,
                ];
            })
            ->values();

        // 6. Counseling: Achievements, Violations & Role-Gated Private Sessions
        $violations = \App\Modules\Counseling\Models\Violation::where('student_id', $student->id)
            ->with('category')
            ->latest('date')
            ->take(10)
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'date' => $v->date ? \Carbon\Carbon::parse($v->date)->format('d M Y') : '-',
                'category' => $v->category?->name ?? 'Pelanggaran',
                'points' => (int) $v->points,
                'description' => $v->description,
            ])
            ->values();

        $totalViolationPoints = (int) \App\Modules\Counseling\Models\Violation::where('student_id', $student->id)->sum('points');
        $counselingLevel = $totalViolationPoints > 50 ? 'BAHAYA' : ($totalViolationPoints > 20 ? 'WASPADA' : 'AMAN');

        $achievements = \App\Modules\Counseling\Models\Achievement::where('student_id', $student->id)
            ->latest('date')
            ->take(10)
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'date' => $a->date ? \Carbon\Carbon::parse($a->date)->format('d M Y') : '-',
                'title' => $a->title,
                'level' => $a->level,
                'description' => $a->description,
            ])
            ->values();

        $counselingSessions = [];
        if ($canViewCounselingNotes) {
            $counselingSessions = \App\Modules\Counseling\Models\CounselingSession::withoutGlobalScope('unit')
                ->where('student_id', $student->id)
                ->with('counselor')
                ->latest('date')
                ->take(10)
                ->get()
                ->map(fn ($cs) => [
                    'id' => $cs->id,
                    'date' => $cs->date?->format('d M Y') ?? '-',
                    'method' => $cs->method,
                    'status' => $cs->status,
                    'counselor' => $cs->counselor?->name ?? '-',
                    'notes' => $cs->notes,
                    'follow_up_action' => $cs->follow_up_action,
                ])
                ->values();
        }

        $canManageStudent = $hasAnyRole(self::MANAGEMENT_ROLES);

        return Inertia::render('Academic/Students/Show', [
            'student' => $student,
            'permissions' => [
                'can_manage' => $canManageStudent,
                'can_view_finance' => $canViewFinance,
                'can_view_counseling_notes' => $canViewCounselingNotes,
                'can_print_quran_report' => $canPrintQuranReport,
                'is_global_admin' => $isGlobalAdmin,
            ],
            'quranProfile' => $quranProfile,
            'attendanceSummary' => $attendanceSummary,
            'recentCheckins' => $recentCheckins,
            'classPromotions' => $classPromotions,
            'extracurriculars' => $extracurriculars,
            'counselingSummary' => [
                'total_points' => $totalViolationPoints,
                'status' => $counselingLevel,
                'violations' => $violations,
                'achievements' => $achievements,
                'sessions' => $counselingSessions,
            ],
            'finance' => $financeData,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeStudentManagement();

        $user = auth()->user();
        $unitId = $this->resolveAuthorizedUnitId();
        $canEditVa = (bool) ($user && $user->hasAnyRole(self::VA_EDIT_ROLES));

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'nis' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nis')->where('unit_id', $unitId)],
            'nisn' => 'nullable|string|max:20',
            'va_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9]+$/', Rule::unique('students', 'va_number')],
            'gender' => 'required|in:L,P',
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('unit_id', $unitId)],
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'pob' => 'nullable|string|max:100',
            'dob' => 'nullable|date',
            'address' => 'nullable|string',
            'parent_name' => 'nullable|string|max:255',
            'parent_phone' => 'nullable|string|max:20',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'nullable|string|max:20',
        ], [
            'classroom_id.exists' => 'Kelas yang dipilih tidak termasuk dalam unit sekolah aktif.',
            'nis.unique' => 'NIS sudah digunakan oleh siswa lain di unit ini.',
            'va_number.regex' => 'Nomor VA hanya boleh berisi angka.',
            'va_number.unique' => 'Nomor VA sudah digunakan oleh siswa lain.',
            'photo.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $nis = $this->normalizeNullable($validated['nis'] ?? null);
        $nisn = $this->normalizeNullable($validated['nisn'] ?? null);
        $vaNumber = $canEditVa ? $this->normalizeNullable($validated['va_number'] ?? null) : null;
        $email = strtolower(trim($validated['email']));
        $photoPath = null;
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            if ($request->hasFile('photo')) {
                $photoPath = $request->file('photo')->store('students', 'public');
            }

            DB::transaction(function () use ($validated, $unitId, $email, $nis, $nisn, $vaNumber, $photoPath) {
                $studentUser = User::where('email', $email)->first();

                if (!$studentUser) {
                    $password = $nis ?: 'siswa123';
                    $studentUser = User::create([
                        'name' => $validated['full_name'],
                        'email' => $email,
                        'password' => Hash::make($password),
                    ]);
                    $studentUser->forceFill(['email_verified_at' => now()])->save();
                }

                setPermissionsTeamId($unitId);
                if (!$studentUser->hasRole('siswa')) {
                    $studentUser->assignRole('siswa');
                }

                $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();

                Student::create([
                    'user_id' => $studentUser->id,
                    'unit_id' => $unitId,
                    'classroom_id' => $validated['classroom_id'] ?? null,
                    'academic_year_id' => $activeYear?->id,
                    'full_name' => $validated['full_name'],
                    'nis' => $nis,
                    'nisn' => $nisn,
                    'va_number' => $vaNumber,
                    'gender' => $validated['gender'],
                    'pob' => $this->normalizeNullable($validated['pob'] ?? null),
                    'dob' => $validated['dob'] ?? null,
                    'address' => $this->normalizeNullable($validated['address'] ?? null),
                    'parent_name' => $this->normalizeNullable($validated['parent_name'] ?? null),
                    'parent_phone' => $this->normalizeNullable($validated['parent_phone'] ?? null),
                    'guardian_name' => $this->normalizeNullable($validated['guardian_name'] ?? null),
                    'guardian_phone' => $this->normalizeNullable($validated['guardian_phone'] ?? null),
                    'photo' => $photoPath,
                ]);
            });

            // Automated WhatsApp Welcome Notification to parents
            try {
                $unit = \App\Modules\Yayasan\Models\Unit::find($unitId);
                $unitName = $unit->name ?? 'Namira School';
                $parentPhone = $this->normalizeNullable($validated['parent_phone'] ?? null);

                if (!empty($parentPhone)) {
                    $password = $nis ?: 'siswa123';
                    $message = "📝 *Pemberitahuan Pendaftaran Akun Siswa*\n\n"
                        . "Yth. Orang Tua/Wali dari *{$validated['full_name']}*.\n\n"
                        . "Selamat, ananda telah terdaftar sebagai siswa di *{$unitName}*.\n"
                        . "Kami juga telah membuatkan akun portal akademik untuk memantau kehadiran, nilai, dan tagihan ananda.\n\n"
                        . "• *Website Portal*: " . url('/login') . "\n"
                        . "• *Username (Email)*: {$email}\n"
                        . "• *Password*: {$password}\n\n"
                        . "Silakan simpan informasi login ini dengan baik dan ubah password setelah login pertama kali.\n\n"
                        . "Terima kasih.\n-- *{$unitName}*";

                    \App\Helpers\WhatsAppHelper::send($parentPhone, $message);
                }
            } catch (\Exception $e) {
                Log::error('Failed to send automated WA student registration welcome: ' . $e->getMessage());
            }

            return redirect()->back()->with('success', 'Siswa berhasil ditambahkan.');
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            Log::error('Failed to store student: ' . $e->getMessage(), ['exception' => $e]);
            return redirect()->back()->with('error', 'Gagal menambahkan siswa. Silakan periksa kembali data dan coba lagi.');
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    public function update(Request $request, Student $student)
    {
        $this->authorizeStudentManagement();

        $user = auth()->user();
        if (!$user || !$this->userCanAccessStudent($user, $student, false)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk mengedit siswa di unit lain.');
        }

        $canEditVa = $user->hasAnyRole(self::VA_EDIT_ROLES);

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'nis' => ['nullable', 'string', 'max:20', Rule::unique('students', 'nis')->where('unit_id', $student->unit_id)->ignore($student->id)],
            'nisn' => 'nullable|string|max:20',
            'va_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9]+$/', Rule::unique('students', 'va_number')->ignore($student->id)],
            'gender' => 'required|in:L,P',
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('unit_id', $student->unit_id)],
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'pob' => 'nullable|string|max:100',
            'dob' => 'nullable|date',
            'address' => 'nullable|string',
            'parent_name' => 'nullable|string|max:255',
            'parent_phone' => 'nullable|string|max:20',
            'guardian_name' => 'nullable|string|max:255',
            'guardian_phone' => 'nullable|string|max:20',
        ], [
            'classroom_id.exists' => 'Kelas yang dipilih tidak termasuk dalam unit siswa ini.',
            'nis.unique' => 'NIS sudah digunakan oleh siswa lain di unit ini.',
            'va_number.regex' => 'Nomor VA hanya boleh berisi angka.',
            'va_number.unique' => 'Nomor VA sudah digunakan oleh siswa lain.',
            'photo.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'photo.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $newPhotoPath = null;
        $oldPhotoPath = $student->photo;

        try {
            if ($request->hasFile('photo')) {
                $newPhotoPath = $request->file('photo')->store('students', 'public');
            }

            DB::transaction(function () use ($student, $validated, $canEditVa, $newPhotoPath, $oldPhotoPath) {
                $student->full_name = $validated['full_name'];
                $student->nis = $this->normalizeNullable($validated['nis'] ?? null);
                $student->nisn = $this->normalizeNullable($validated['nisn'] ?? null);
                if ($canEditVa && array_key_exists('va_number', $validated)) {
                    $student->va_number = $this->normalizeNullable($validated['va_number']);
                }
                $student->gender = $validated['gender'];
                $student->classroom_id = $validated['classroom_id'] ?? null;
                $student->pob = $this->normalizeNullable($validated['pob'] ?? null);
                $student->dob = $validated['dob'] ?? null;
                $student->address = $this->normalizeNullable($validated['address'] ?? null);
                $student->parent_name = $this->normalizeNullable($validated['parent_name'] ?? null);
                $student->parent_phone = $this->normalizeNullable($validated['parent_phone'] ?? null);
                $student->guardian_name = $this->normalizeNullable($validated['guardian_name'] ?? null);
                $student->guardian_phone = $this->normalizeNullable($validated['guardian_phone'] ?? null);

                if ($newPhotoPath) {
                    $student->photo = $newPhotoPath;
                }

                if (!$student->academic_year_id) {
                    $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();
                    $student->academic_year_id = $activeYear?->id;
                }

                $student->save();

                // Sync linked User name ONLY when account is exclusively owned by this student
                if ($student->user && $this->userIsExclusiveToStudent($student->user, $student->id)) {
                    $student->user->update(['name' => $validated['full_name']]);
                }

                if ($newPhotoPath && $oldPhotoPath) {
                    DB::afterCommit(function () use ($oldPhotoPath) {
                        Storage::disk('public')->delete($oldPhotoPath);
                    });
                }
            });

            return redirect()->back()->with('success', 'Data siswa berhasil diperbarui.');
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }
            Log::error('Failed to update student: ' . $e->getMessage(), ['student_id' => $student->id, 'exception' => $e]);
            return redirect()->back()->with('error', 'Gagal memperbarui data siswa. Silakan coba lagi.');
        }
    }

    public function destroy(Student $student)
    {
        $this->authorizeStudentManagement();

        $user = auth()->user();
        if (!$user || !$this->userCanAccessStudent($user, $student, false)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk menghapus siswa di unit lain.');
        }

        // Prevent wiping financial audit trail if student has paid bills or transactions
        $hasFinancialHistory = $student->transactions()->exists()
            || $student->bills()->where('paid_amount', '>', 0)->exists();

        if ($hasFinancialHistory) {
            return redirect()->back()->with('error', 'Siswa tidak dapat dihapus permanen karena sudah memiliki riwayat pembayaran/transaksi keuangan. Gunakan fitur mutasi/kelulusan agar arsip keuangan tetap aman.');
        }

        $photoToDelete = $student->photo;

        DB::transaction(function () use ($student, $photoToDelete) {
            $linkedUser = $student->user;
            $shouldDeleteUser = $this->userIsExclusiveToStudent($linkedUser, $student->id);

            $student->delete();

            if ($shouldDeleteUser && $linkedUser) {
                $linkedUser->delete();
            }

            if ($photoToDelete) {
                DB::afterCommit(function () use ($photoToDelete) {
                    Storage::disk('public')->delete($photoToDelete);
                });
            }
        });

        return redirect()->back()->with('success', 'Data siswa berhasil dihapus.');
    }

    /**
     * Bulk update academic year for multiple students
     */
    public function bulkUpdateYear(Request $request)
    {
        $this->authorizeStudentManagement();

        $unitId = $this->resolveAuthorizedUnitId();

        $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->where('unit_id', $unitId)],
            'academic_year_id' => 'required|exists:academic_years,id',
        ]);

        $count = Student::whereIn('id', $request->student_ids)
            ->where('unit_id', $unitId)
            ->update(['academic_year_id' => $request->academic_year_id]);

        return redirect()->back()->with('success', "$count siswa berhasil diupdate tahun ajarannya.");
    }

    /**
     * Bulk assign / move classroom for multiple students within the authorized unit
     */
    public function bulkMoveClassroom(Request $request)
    {
        $this->authorizeStudentManagement();

        $unitId = $this->resolveAuthorizedUnitId();

        $validated = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->where('unit_id', $unitId)],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('unit_id', $unitId)],
        ], [
            'classroom_id.exists' => 'Kelas tujuan tidak termasuk dalam unit sekolah aktif.',
        ]);

        $targetClassroomId = $validated['classroom_id'] ?: null;
        $count = Student::whereIn('id', $validated['student_ids'])
            ->where('unit_id', $unitId)
            ->update(['classroom_id' => $targetClassroomId]);

        if ($targetClassroomId) {
            $classroomName = \App\Modules\Academic\Models\Classroom::find($targetClassroomId)?->name ?? 'kelas tujuan';
            return redirect()->back()->with('success', "$count siswa berhasil dipindahkan ke kelas {$classroomName}.");
        }

        return redirect()->back()->with('success', "$count siswa berhasil dikeluarkan dari kelas.");
    }

    /**
     * Import from Excel (XLSX)
     */
    public function importExcel(Request $request)
    {
        $this->authorizeStudentManagement();

        $unitId = $this->resolveAuthorizedUnitId();

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:5120',
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('unit_id', $unitId)],
        ], [
            'file.required' => 'Pilih file Excel terlebih dahulu.',
            'file.mimes' => 'Format file harus berupa Excel (.xlsx atau .xls).',
            'file.max' => 'Ukuran file Excel maksimal 5MB.',
            'classroom_id.exists' => 'Kelas yang dipilih tidak termasuk dalam unit sekolah aktif.',
        ]);

        $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();

        if (!$activeYear) {
            return redirect()->back()->withErrors(['file' => 'Tidak ada tahun ajaran aktif.']);
        }

        $file = $request->file('file');

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file->getPathname());
            if (method_exists($reader, 'setReadDataOnly')) {
                $reader->setReadDataOnly(true);
            }
            $spreadsheet = $reader->load($file->getPathname());
            $worksheet = $spreadsheet->getActiveSheet();
            // Disable formula evaluation & number formatting distortion
            $rows = $worksheet->toArray(null, false, false, false);
        } catch (\Throwable $e) {
            Log::warning('Excel import read failure: ' . $e->getMessage());
            return redirect()->back()->withErrors(['file' => 'File Excel tidak dapat dibaca atau rusak. Pastikan file berformat .xlsx/.xls yang valid.']);
        }

        $header = array_shift($rows);
        if (!$header) {
            return redirect()->back()->withErrors(['file' => 'File Excel kosong.']);
        }

        $headerText = strtolower(implode(' ', array_filter(array_map(fn ($v) => (string) $v, $header))));
        if (!str_contains($headerText, 'nama') && !str_contains($headerText, 'name') && !str_contains($headerText, 'nis')) {
            return redirect()->back()->withErrors(['file' => 'Format header Excel tidak valid. Pastikan baris pertama adalah judul kolom seperti Nama, Email, NIS, NISN, Gender.']);
        }

        $cols = $this->mapStudentHeaderColumns($header, true);
        $count = 0;
        $errors = [];
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            DB::transaction(function () use ($rows, $cols, $unitId, $activeYear, $request, &$count, &$errors) {
                foreach ($rows as $index => $row) {
                    $name = trim((string) ($row[$cols['name']] ?? ''));
                    $email = strtolower(trim((string) ($row[$cols['email']] ?? '')));
                    if ($name === '' && $email === '') {
                        continue;
                    }

                    $rowNum = $index + 2;
                    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "Baris {$rowNum}: Nama atau email tidak valid.";
                        continue;
                    }

                    $nis = $this->normalizeNullable($row[$cols['nis']] ?? null);
                    $nisn = $cols['nisn'] !== null ? $this->normalizeNullable($row[$cols['nisn']] ?? null) : null;
                    $genderRaw = strtoupper(trim((string) ($row[$cols['gender']] ?? 'L')));
                    $gender = in_array($genderRaw, ['L', 'P'], true) ? $genderRaw : (str_starts_with($genderRaw, 'P') ? 'P' : 'L');

                    if (User::where('email', $email)->exists()) {
                        $errors[] = "Baris {$rowNum}: Email {$email} sudah terdaftar.";
                        continue;
                    }

                    $nisClean = $nis ? mb_substr($nis, 0, 20) : null;
                    if ($nisClean !== null && Student::where('unit_id', $unitId)->where('nis', $nisClean)->exists()) {
                        $errors[] = "Baris {$rowNum}: NIS {$nisClean} sudah digunakan di unit ini.";
                        continue;
                    }

                    $password = $nisClean ?: 'siswa123';
                    $user = User::create([
                        'name' => mb_substr($name, 0, 255),
                        'email' => $email,
                        'password' => Hash::make($password),
                    ]);
                    $user->forceFill(['email_verified_at' => now()])->save();

                    setPermissionsTeamId($unitId);
                    $user->assignRole('siswa');

                    Student::create([
                        'user_id' => $user->id,
                        'unit_id' => $unitId,
                        'academic_year_id' => $activeYear->id,
                        'classroom_id' => $request->classroom_id ?: null,
                        'full_name' => mb_substr($name, 0, 255),
                        'nis' => $nisClean,
                        'nisn' => $nisn ? mb_substr($nisn, 0, 20) : null,
                        'gender' => $gender,
                    ]);

                    $count++;
                }
            });
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        $message = "$count siswa berhasil diimport.";
        if (count($errors) > 0) {
            $preview = implode(' ', array_slice($errors, 0, 3));
            $more = count($errors) > 3 ? ' (+' . (count($errors) - 3) . ' lainnya)' : '';
            $message .= ' ' . count($errors) . " baris dilewati: {$preview}{$more}";
        }

        return redirect()->back()->with($count > 0 ? 'success' : 'warning', $message);
    }
}

