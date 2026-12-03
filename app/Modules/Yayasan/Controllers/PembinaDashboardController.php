<?php

namespace App\Modules\Yayasan\Controllers;

use App\Http\Controllers\Controller;
use App\Models\EmployeeAttendance;
use App\Models\UniversityDestination;
use App\Models\User;
use App\Modules\Finance\Models\StudentBill;
use App\Modules\Finance\Models\Transaction;
use App\Modules\Sarpar\Models\Inventory;
use App\Modules\Yayasan\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class PembinaDashboardController extends Controller
{
    public function index(Request $request)
    {
        $selectedUnitId = $request->has('unit_id')
            ? ($request->query('unit_id') ? (int) $request->query('unit_id') : null)
            : session('active_unit_id');
        $activeUnits = $request->attributes->get('resolved_all_units') ?? Unit::orderBy('id')->get();

        // 1. Student Statistics (single GROUP BY instead of extra Unit::withCount + Student::count)
        $studentCountsByUnit = DB::table('students')
            ->select('unit_id', DB::raw('COUNT(*) as total'))
            ->groupBy('unit_id')
            ->pluck('total', 'unit_id');

        $totalStudents = $selectedUnitId
            ? (int) ($studentCountsByUnit[(int) $selectedUnitId] ?? 0)
            : (int) $studentCountsByUnit->sum();

        $studentsPerUnit = $activeUnits->map(function ($unit) use ($studentCountsByUnit) {
            return [
                'unit_id' => $unit->id,
                'unit_name' => $unit->name,
                'count' => (int) ($studentCountsByUnit[$unit->id] ?? 0),
            ];
        })->values();

        // 2. Staff & Educator Statistics (unit-aware single aggregate query)
        $roleStatsQuery = DB::table('model_has_roles as mhr')
            ->join('roles as r', 'r.id', '=', 'mhr.role_id')
            ->where('mhr.model_type', User::class);

        if ($selectedUnitId) {
            $roleStatsQuery->where('mhr.team_id', (int) $selectedUnitId);
        }

        $roleStats = $roleStatsQuery
            ->selectRaw("
                COUNT(DISTINCT CASE WHEN r.name IN ('teacher', 'wali_kelas', 'guru_alquran') THEN mhr.model_id END) as teachers_cnt,
                COUNT(DISTINCT CASE WHEN r.name IN ('staff_yayasan', 'staff_unit', 'admin_unit', 'staff_admin_keuangan', 'finance', 'kepala_sekolah', 'koordinator_sarpar', 'humas_unit', 'bk') THEN mhr.model_id END) as staff_cnt,
                COUNT(DISTINCT CASE WHEN r.name IN ('teacher', 'wali_kelas', 'guru_alquran', 'staff_yayasan', 'staff_unit', 'admin_unit', 'staff_admin_keuangan', 'finance', 'kepala_sekolah', 'koordinator_sarpar', 'humas_unit', 'bk') THEN mhr.model_id END) as total_emp_cnt
            ")
            ->first();

        $totalTeachers = (int) ($roleStats->teachers_cnt ?? 0);
        $totalStaff = (int) ($roleStats->staff_cnt ?? 0);
        $totalEmployees = (int) ($roleStats->total_emp_cnt ?? ($totalTeachers + $totalStaff));

        // 3. Finance Executive Overview (1 aggregate query instead of 2 cloned SUM queries)
        $totalPaidBills = 0;
        $totalUnpaidBills = 0;
        $paymentPercentage = 100;

        try {
            $billQuery = StudentBill::query();
            if ($selectedUnitId) {
                $billQuery->whereHas('student', fn($q) => $q->where('unit_id', $selectedUnitId));
            }

            $billAgg = $billQuery->selectRaw('COALESCE(SUM(paid_amount), 0) as paid_sum, COALESCE(SUM(final_amount), 0) as final_sum')->first();
            $totalPaidBills = (float) ($billAgg->paid_sum ?? 0);
            $totalBillsAmount = (float) ($billAgg->final_sum ?? 0);
            $totalUnpaidBills = max(0, $totalBillsAmount - $totalPaidBills);
            $paymentPercentage = $totalBillsAmount > 0 ? round(($totalPaidBills / $totalBillsAmount) * 100, 1) : 100;
        } catch (\Throwable $e) {
            // Fallback if table doesn't exist
        }

        // Monthly trends for cashflow
        $recentTransactions = [];
        try {
            $trxQuery = Transaction::query();
            if ($selectedUnitId) {
                $trxQuery->whereHas('student', fn($q) => $q->where('unit_id', $selectedUnitId));
            }
            $recentTransactions = $trxQuery->latest('created_at')->take(5)->get();
        } catch (\Throwable $e) {
            // Fallback if table doesn't exist
        }

        // 4. Asset / Sarpar Overview (uses live Sarpar\Models\Inventory, excluding disposed items)
        $totalAssetCount = 0;
        $totalAssetValue = 0;
        try {
            $assetQuery = Inventory::query()->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'dihapus');
            });
            if ($selectedUnitId) {
                $assetQuery->where('unit_id', (int) $selectedUnitId);
            }
            $assetAgg = $assetQuery
                ->selectRaw('COALESCE(SUM(COALESCE(quantity, 1)), 0) as total_qty, COALESCE(SUM(COALESCE(unit_price, 0) * COALESCE(quantity, 1)), 0) as total_val')
                ->first();
            $totalAssetCount = (int) ($assetAgg->total_qty ?? 0);
            $totalAssetValue = (float) ($assetAgg->total_val ?? 0);
        } catch (\Throwable $e) {
            // Fallback
        }

        // 5. University Destinations & Alumni Accomplishments
        $topDestinations = [];
        try {
            $topDestinations = UniversityDestination::with('unit')
                ->where('is_active', true)
                ->latest('visit_date')
                ->take(6)
                ->get();
        } catch (\Throwable $e) {
            // Fallback
        }

        // 6. Employee Today Attendance Overview (uses live EmployeeAttendance model)
        $todayAttendanceCount = 0;
        try {
            $today = now('Asia/Jakarta')->toDateString();
            $attQuery = EmployeeAttendance::whereDate('date', $today)
                ->whereIn('status', ['present', 'late', 'business_trip']);

            if ($selectedUnitId) {
                $unitId = (int) $selectedUnitId;
                $attQuery->where(function ($q) use ($unitId) {
                    $q->whereIn('user_id', function ($sub) use ($unitId) {
                        $sub->select('user_id')->from('teachers')->where('unit_id', $unitId)->whereNotNull('user_id');
                    })->orWhereIn('user_id', function ($sub) use ($unitId) {
                        $sub->select('user_id')->from('staff')->where('unit_id', $unitId)->whereNotNull('user_id');
                    })->orWhereIn('user_id', function ($sub) use ($unitId) {
                        $sub->select('model_id')->from('model_has_roles')
                            ->where('model_type', User::class)
                            ->where('team_id', $unitId);
                    });
                });
            }

            $todayAttendanceCount = (int) $attQuery->distinct('user_id')->count('user_id');
        } catch (\Throwable $e) {
            // Fallback
        }
        $attendancePercentage = $totalEmployees > 0
            ? min(100, round(($todayAttendanceCount / $totalEmployees) * 100, 1))
            : 0;

        return Inertia::render('Yayasan/Pembina/Dashboard', [
            'activeUnits' => $activeUnits,
            'selectedUnitId' => $selectedUnitId,
            'kpi' => [
                'totalStudents' => $totalStudents,
                'studentsPerUnit' => $studentsPerUnit,
                'totalTeachers' => $totalTeachers,
                'totalStaff' => $totalStaff,
                'totalPaidBills' => $totalPaidBills,
                'totalUnpaidBills' => $totalUnpaidBills,
                'paymentPercentage' => $paymentPercentage,
                'totalAssetCount' => $totalAssetCount,
                'totalAssetValue' => $totalAssetValue,
                'todayAttendanceCount' => $todayAttendanceCount,
                'attendancePercentage' => $attendancePercentage,
            ],
            'topDestinations' => $topDestinations,
            'recentTransactions' => $recentTransactions,
            'pembinaInfo' => [
                'name' => 'Nabila Faza, S.E',
                'email' => 'nabilahfaza28@gmail.com',
                'role' => 'Pembina Yayasan',
            ]
        ]);
    }
}
