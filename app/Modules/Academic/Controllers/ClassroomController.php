<?php

namespace App\Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Academic\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ClassroomController extends Controller
{
    private function isGlobalAdmin($user, bool $allowOversight = false): bool
    {
        if (!$user) return false;
        $roles = $allowOversight
            ? ['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan']
            : ['super_admin_yayasan', 'admin_yayasan'];

        if ($user->hasAnyRole($roles)) {
            return true;
        }
        return DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', get_class($user))
            ->whereIn('roles.name', $roles)
            ->exists();
    }

    private function isAdminUser($user): bool
    {
        if (!$user) return false;
        $roles = ['super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'kepala_sekolah', 'staff_yayasan', 'staff_unit'];
        if ($user->hasAnyRole($roles)) {
            return true;
        }
        return DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', get_class($user))
            ->whereIn('roles.name', $roles)
            ->exists();
    }

    private function canAccessClassroomUnit($user, Classroom $classroom, bool $allowOversight = false): bool
    {
        if (!$user) return false;
        if ($this->isGlobalAdmin($user, $allowOversight)) {
            return true;
        }
        $activeUnitId = session('active_unit_id')
            ?: ($user->teacher_profile?->unit_id ?: null);

        if (!$activeUnitId) {
            return false;
        }

        return (int) $classroom->unit_id === (int) $activeUnitId;
    }

    public function index()
    {
        $user = auth()->user();
        $isGlobalAdmin = $user && $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan']);
        $unitId = $isGlobalAdmin ? (request('unit_id') ?: session('active_unit_id')) : session('active_unit_id');
        if (!$unitId && $isGlobalAdmin) {
            $unitId = \App\Modules\Yayasan\Models\Unit::first()?->id;
        }

        // Classrooms are now permanent - no year filtering needed
        $classrooms = Classroom::with(['homeroomTeacher.user'])
            ->where('unit_id', $unitId)
            ->withCount('students')
            ->orderBy('level')
            ->orderBy('name')
            ->get();
            
        $teachers = \App\Modules\Academic\Models\Teacher::with('user')->where('unit_id', $unitId)->get();

        return Inertia::render('Academic/Classrooms/Index', [
            'classrooms' => $classrooms,
            'teachers' => $teachers,
        ]);
    }

    public function create()
    {
        // Handled by Modal in Index
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$this->isAdminUser($user)) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat menambah data kelas.');
        }

        $unitId = session('active_unit_id')
            ?? DB::table('model_has_roles')->where('model_id', auth()->id())->whereNotNull('team_id')->value('team_id');
        if (!$unitId && $this->isGlobalAdmin($user)) {
            $unitId = \App\Modules\Yayasan\Models\Unit::first()?->id;
        }
        if (!$unitId) {
            abort(403, 'Akses Ditolak: Unit sekolah aktif belum ditentukan.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'level' => 'required|string|max:10',
            'homeroom_teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('unit_id', $unitId)],
        ], [
            'homeroom_teacher_id.exists' => 'Wali kelas yang dipilih bukan guru dari unit sekolah ini.',
        ]);

        try {
            $classroom = Classroom::create([
                'unit_id' => $unitId,
                'name' => $validated['name'],
                'level' => $validated['level'],
                'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
            ]);

            if ($classroom->homeroom_teacher_id) {
                $this->syncHomeroomTeacherRole($classroom->homeroom_teacher_id, $unitId);
            }

            return redirect()->back()->with('success', 'Kelas berhasil dibuat.');
        } catch (\Throwable $e) {
            Log::error('Failed to create classroom: ' . $e->getMessage(), ['exception' => $e]);
            return redirect()->back()->with('error', 'Gagal membuat kelas. Silakan coba lagi.');
        }
    }

    public function edit(Classroom $classroom)
    {
        // Handled by Modal in Index
    }

    public function update(Request $request, Classroom $classroom)
    {
        $user = auth()->user();
        if (!$this->canAccessClassroomUnit($user, $classroom, false)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengubah data kelas dari unit lain.');
        }

        // Security: Only Admin or Homeroom Teacher can update
        if (!$this->isAdminUser($user)) {
            $isTeacher = $user->hasRole('teacher') || $user->hasRole('wali_kelas');
            $teacherProfile = $user->teacher_profile;

            if (!$isTeacher || !$teacherProfile || $classroom->homeroom_teacher_id !== $teacherProfile->id) {
                abort(403, 'Hanya Wali Kelas yang dapat mengubah data kelas ini.');
            }
        }

        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'level' => 'required|string|max:10',
            'homeroom_teacher_id' => ['nullable', Rule::exists('teachers', 'id')->where('unit_id', $classroom->unit_id)],
        ], [
            'homeroom_teacher_id.exists' => 'Wali kelas yang dipilih bukan guru dari unit kelas ini.',
        ]);

        $oldTeacherId = $classroom->homeroom_teacher_id;
        $classroom->update([
            'name' => $validated['name'],
            'level' => $validated['level'],
            'homeroom_teacher_id' => $validated['homeroom_teacher_id'] ?? null,
        ]);
        $newTeacherId = $classroom->homeroom_teacher_id;

        if ($oldTeacherId) {
            $this->syncHomeroomTeacherRole($oldTeacherId, $classroom->unit_id);
        }
        if ($newTeacherId) {
            $this->syncHomeroomTeacherRole($newTeacherId, $classroom->unit_id);
        }

        return redirect()->back()->with('success', 'Kelas berhasil diperbarui.');
    }

    public function show(Classroom $classroom)
    {
        $user = auth()->user();
        if (!$this->canAccessClassroomUnit($user, $classroom, true)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengakses kelas dari unit lain.');
        }

        $classroom->load(['homeroomTeacher', 'students' => function ($q) {
            $q->orderBy('full_name');
        }]);

        // Get students in this classroom's Unit who are NOT in any class
        $availableStudents = \App\Modules\Academic\Models\Student::where('unit_id', $classroom->unit_id)
            ->whereNull('classroom_id')
            ->orderBy('full_name')
            ->get();

        return Inertia::render('Academic/Classrooms/Show', [
            'classroom' => $classroom,
            'availableStudents' => $availableStudents,
            'isHomeroomTeacher' => $user->teacher_profile && $user->teacher_profile->id === $classroom->homeroom_teacher_id,
        ]);
    }

    public function addStudent(Request $request, Classroom $classroom)
    {
        $user = auth()->user();
        if (!$this->canAccessClassroomUnit($user, $classroom, false)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengakses kelas dari unit lain.');
        }

        // Security Check
        if (!$this->isAdminUser($user)) {
            $isTeacher = $user->hasRole('teacher') || $user->hasRole('wali_kelas');
            $teacherProfile = $user->teacher_profile;

            if (!$isTeacher || !$teacherProfile || $classroom->homeroom_teacher_id !== $teacherProfile->id) {
                abort(403, 'Hanya Wali Kelas yang dapat menambahkan siswa.');
            }
        }

        $request->validate([
            'student_ids' => 'required|array',
            'student_ids.*' => ['integer', Rule::exists('students', 'id')->where('unit_id', $classroom->unit_id)],
        ]);

        $updated = \App\Modules\Academic\Models\Student::whereIn('id', $request->student_ids)
            ->where('unit_id', $classroom->unit_id)
            ->update(['classroom_id' => $classroom->id]);

        return redirect()->back()->with('success', $updated . ' Siswa berhasil ditambahkan ke kelas.');
    }

    public function removeStudent(Classroom $classroom, \App\Modules\Academic\Models\Student $student)
    {
        $user = auth()->user();
        if (!$this->canAccessClassroomUnit($user, $classroom, false)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengakses kelas dari unit lain.');
        }

        // Security Check
        if (!$this->isAdminUser($user)) {
            $isTeacher = $user->hasRole('teacher') || $user->hasRole('wali_kelas');
            $teacherProfile = $user->teacher_profile;

            if (!$isTeacher || !$teacherProfile || $classroom->homeroom_teacher_id !== $teacherProfile->id) {
                abort(403, 'Hanya Wali Kelas yang dapat mengeluarkan siswa.');
            }
        }

        if ($student->classroom_id !== $classroom->id) {
            return redirect()->back()->with('error', 'Siswa tidak berada di kelas ini.');
        }

        $student->update(['classroom_id' => null]);

        return redirect()->back()->with('success', 'Siswa dikeluarkan dari kelas.');
    }

    public function destroy(Classroom $classroom)
    {
        $user = auth()->user();
        if (!$this->isAdminUser($user)) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat menghapus data kelas.');
        }

        if (!$this->canAccessClassroomUnit($user, $classroom, false)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat menghapus kelas dari unit lain.');
        }

        // Guard against wiping historical schedules, teaching journals, attendance, or active rosters
        $blockers = [];
        if ($classroom->students()->exists()) {
            $blockers[] = 'siswa aktif';
        }
        if (Schema::hasTable('class_schedules') && DB::table('class_schedules')->where('classroom_id', $classroom->id)->exists()) {
            $blockers[] = 'jadwal pelajaran';
        }
        if (Schema::hasTable('teaching_journals') && DB::table('teaching_journals')->where('classroom_id', $classroom->id)->exists()) {
            $blockers[] = 'jurnal mengajar';
        }
        if (Schema::hasTable('student_attendances') && DB::table('student_attendances')->where('classroom_id', $classroom->id)->exists()) {
            $blockers[] = 'riwayat absensi siswa';
        }

        if (!empty($blockers)) {
            return redirect()->back()->with(
                'error',
                'Kelas tidak dapat dihapus karena masih terhubung dengan ' . implode(', ', $blockers) . '. Keluarkan siswa atau arsipkan terlebih dahulu agar data riwayat tidak ikut terhapus.'
            );
        }

        $teacherId = $classroom->homeroom_teacher_id;
        $unitId = $classroom->unit_id;

        $classroom->delete();

        if ($teacherId) {
            $this->syncHomeroomTeacherRole($teacherId, $unitId);
        }

        return redirect()->back()->with('success', 'Kelas berhasil dihapus.');
    }

    /**
     * Helper to automatically assign or revoke 'wali_kelas' role based on homeroom teacher assignments.
     */
    private function syncHomeroomTeacherRole($teacherId, $unitId)
    {
        if (!$teacherId || !$unitId) return;

        $teacher = \App\Modules\Academic\Models\Teacher::find($teacherId);
        if (!$teacher || !$teacher->user_id) return;

        $user = \App\Models\User::find($teacher->user_id);
        if (!$user) return;

        $isHomeroomTeacher = \App\Modules\Academic\Models\Classroom::where('unit_id', $unitId)
            ->where('homeroom_teacher_id', $teacherId)
            ->exists();

        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;
        try {
            setPermissionsTeamId($unitId);

            if ($isHomeroomTeacher) {
                if (!$user->hasRole('wali_kelas')) {
                    $user->assignRole('wali_kelas');
                }
            } else {
                if ($user->hasRole('wali_kelas')) {
                    $user->removeRole('wali_kelas');
                }
            }
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }
}
