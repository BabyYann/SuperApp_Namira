<?php

namespace App\Modules\Yayasan\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Yayasan\Models\AcademicYear;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AcademicYearController extends Controller
{
    public function index()
    {
        $academicYears = AcademicYear::latest()->get();

        return Inertia::render('Yayasan/AcademicYears/Index', [
            'academicYears' => $academicYears,
        ]);
    }

    public function store(Request $request)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            abort(403, 'Akses Ditolak: Hanya pihak Yayasan yang dapat mengelola Tahun Akademik.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'semester' => 'required|in:ganjil,genap',
            'is_active' => 'boolean',
        ]);

        if (!empty($validated['is_active'])) {
            AcademicYear::where('is_active', true)->update(['is_active' => false]);
        }

        AcademicYear::create($validated);

        return redirect()->back()->with('success', 'Tahun Akademik berhasil dibuat.');
    }

    public function update(Request $request, AcademicYear $academicYear)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            abort(403, 'Akses Ditolak: Hanya pihak Yayasan yang dapat mengelola Tahun Akademik.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'semester' => 'required|in:ganjil,genap',
            'is_active' => 'boolean',
        ]);

        if (!empty($validated['is_active'])) {
            AcademicYear::where('id', '!=', $academicYear->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        $academicYear->update($validated);

        return redirect()->back()->with('success', 'Tahun Akademik berhasil diperbarui.');
    }
    
    public function setAsActive(AcademicYear $academicYear)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            abort(403, 'Akses Ditolak: Hanya pihak Yayasan yang dapat mengubah Tahun Akademik aktif.');
        }

        AcademicYear::where('is_active', true)->update(['is_active' => false]);
        $academicYear->update(['is_active' => true]);

        // Auto-heal any students without academic year
        \App\Modules\Academic\Models\Student::whereNull('academic_year_id')
            ->update(['academic_year_id' => $academicYear->id]);
         
        return redirect()->back()->with('success', 'Tahun Akademik aktif diperbarui.');
    }

    public function destroy(AcademicYear $academicYear)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            abort(403, 'Akses Ditolak: Hanya pihak Yayasan yang dapat menghapus Tahun Akademik.');
        }

        if ($academicYear->is_active) {
            return redirect()->back()->with('error', 'Tahun Akademik yang sedang aktif tidak dapat dihapus. Aktifkan tahun akademik lain terlebih dahulu.');
        }

        $checks = [
            ['students', 'academic_year_id', 'data siswa'],
            ['student_bills', 'academic_year_id', 'tagihan keuangan'],
            ['quran_enrollments', 'academic_year_id', 'data halaqah Al-Qur\'an'],
            ['teaching_journals', 'academic_year_id', 'jurnal mengajar'],
            ['class_promotions', 'from_academic_year_id', 'riwayat kenaikan kelas'],
            ['class_promotions', 'to_academic_year_id', 'riwayat kenaikan kelas'],
        ];
        $blockers = [];
        foreach ($checks as [$table, $col, $label]) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\Schema::hasColumn($table, $col)
                && \Illuminate\Support\Facades\DB::table($table)->where($col, $academicYear->id)->exists()
            ) {
                $blockers[$label] = true;
            }
        }

        if (!empty($blockers)) {
            return redirect()->back()->with(
                'error',
                'Tahun Akademik tidak dapat dihapus karena masih terhubung dengan ' . implode(', ', array_keys($blockers)) . '.'
            );
        }

        $academicYear->delete();

        return redirect()->back()->with('success', 'Tahun Akademik berhasil dihapus.');
    }
}
