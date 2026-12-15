<?php

namespace App\Modules\Employee\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Employee\Models\Staff;
use App\Modules\Yayasan\Models\Unit;
use App\Services\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class StaffController extends Controller
{
    private function isGlobalAdmin($user): bool
    {
        return (bool) ($user && $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan']));
    }

    private function userCanAccessStaffUnit($user, Staff $staff): bool
    {
        if ($this->isGlobalAdmin($user)) {
            return true;
        }
        $unitId = session('active_unit_id');
        return $unitId && (int) $staff->unit_id === (int) $unitId;
    }

    public function index()
    {
        $unitId = session('active_unit_id');

        $staff = Staff::with('user')
            ->where('unit_id', $unitId)
            ->when(request('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%")
                      ->orWhere('nip', 'like', "%{$search}%")
                      ->orWhere('position', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();
            
        // Stats
        $stats = [
            'total' => Staff::where('unit_id', $unitId)->count(),
            'active' => Staff::where('unit_id', $unitId)->where('is_active', true)->count(),
            'inactive' => Staff::where('unit_id', $unitId)->where('is_active', false)->count(),
        ];

        return Inertia::render('Employee/Staff/Index', [
            'staff' => $staff,
            'filters' => request()->only(['search']),
            'stats' => $stats,
        ]);
    }

    public function store(Request $request)
    {
        $authUser = auth()->user();
        if (!$authUser || !$authUser->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit'])) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat menambah data staf.');
        }

        $unitId = session('active_unit_id');
        if (!$unitId && $this->isGlobalAdmin($authUser)) {
            $unitId = Unit::first()?->id;
        }
        if (!$unitId) {
            abort(403, 'Akses Ditolak: Unit sekolah aktif belum ditentukan.');
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'nip' => 'nullable|string|max:20',
            'gender' => 'required|in:L,P',
            'phone' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:100',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $nip = isset($validated['nip']) && trim((string) $validated['nip']) !== '' ? trim((string) $validated['nip']) : null;
        $phone = isset($validated['phone']) && trim((string) $validated['phone']) !== '' ? trim((string) $validated['phone']) : null;
        $position = isset($validated['position']) && trim((string) $validated['position']) !== '' ? trim((string) $validated['position']) : null;
        $email = strtolower(trim($validated['email']));
        $photoPath = null;
        $previousTeamId = function_exists('getPermissionsTeamId') ? getPermissionsTeamId() : null;

        try {
            if ($request->hasFile('photo')) {
                $photoPath = $request->file('photo')->store('staff', 'public');
            }

            DB::transaction(function () use ($validated, $unitId, $email, $nip, $phone, $position, $photoPath) {
                $user = User::where('email', $email)->first();

                if (!$user) {
                    $password = $nip ?: 'staf123';
                    $user = User::create([
                        'name' => $validated['full_name'],
                        'email' => $email,
                        'password' => Hash::make($password),
                    ]);
                    $user->forceFill(['email_verified_at' => now()])->save();
                }

                // Assign canonical role 'staff_unit' scoped to this unit (never nonexistent 'staff')
                setPermissionsTeamId($unitId);
                if (!$user->hasAnyRole(['staff_unit', 'staff_yayasan'])) {
                    $user->assignRole('staff_unit');
                }

                Staff::create([
                    'user_id' => $user->id,
                    'unit_id' => $unitId,
                    'full_name' => $validated['full_name'],
                    'nip' => $nip,
                    'gender' => $validated['gender'],
                    'phone' => $phone,
                    'position' => $position,
                    'photo' => $photoPath,
                    'is_active' => true,
                ]);
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            Log::error('Failed to store staff: ' . $e->getMessage(), ['exception' => $e]);
            return redirect()->back()->with('error', 'Gagal menambahkan data staf. Silakan coba lagi.');
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        $unitName = Unit::find($unitId)?->name ?? 'Unit';
        NotificationDispatcher::sendToRoles(
            ['admin_unit', 'super_admin_yayasan', 'admin_yayasan'],
            $unitId,
            '👤 Data Staf Baru Ditambahkan',
            "{$validated['full_name']} telah ditambahkan sebagai staf baru di {$unitName}.",
            'employee',
            []
        );

        return redirect()->back()->with('success', 'Data staf berhasil ditambahkan.');
    }

    public function show(Staff $staff)
    {
        $authUser = auth()->user();
        if (!$authUser || !$authUser->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'staff_yayasan', 'staff_unit'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk melihat profil staf.');
        }

        if (!$this->userCanAccessStaffUnit($authUser, $staff)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengakses data staf dari unit lain.');
        }

        $staff->load(['user']);

        $attendanceHistory = \App\Models\EmployeeAttendance::where('user_id', $staff->user_id)
            ->latest('date')
            ->limit(30)
            ->get();

        return Inertia::render('Employee/Staff/Show', [
            'staff' => $staff,
            'attendanceHistory' => $attendanceHistory,
        ]);
    }

    public function update(Request $request, Staff $staff)
    {
        $authUser = auth()->user();
        if (!$authUser || !$authUser->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit'])) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat mengubah data staf.');
        }

        if (!$this->userCanAccessStaffUnit($authUser, $staff)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat mengubah data staf dari unit lain.');
        }

        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'nip' => 'nullable|string|max:20',
            'gender' => 'required|in:L,P',
            'phone' => 'nullable|string|max:20',
            'position' => 'nullable|string|max:100',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $newPhotoPath = null;
        $oldPhotoPath = $staff->photo;

        try {
            if ($request->hasFile('photo')) {
                $newPhotoPath = $request->file('photo')->store('staff', 'public');
            }

            DB::transaction(function () use ($staff, $validated, $newPhotoPath, $oldPhotoPath) {
                $staff->full_name = $validated['full_name'];
                $staff->nip = isset($validated['nip']) && trim((string) $validated['nip']) !== '' ? trim((string) $validated['nip']) : null;
                $staff->gender = $validated['gender'];
                $staff->phone = isset($validated['phone']) && trim((string) $validated['phone']) !== '' ? trim((string) $validated['phone']) : null;
                $staff->position = isset($validated['position']) && trim((string) $validated['position']) !== '' ? trim((string) $validated['position']) : null;

                if ($newPhotoPath) {
                    $staff->photo = $newPhotoPath;
                }

                $staff->save();

                if ($staff->user) {
                    $hasOtherProfiles = DB::table('teachers')->where('user_id', $staff->user_id)->exists()
                        || DB::table('students')->where('user_id', $staff->user_id)->exists();
                    if (!$hasOtherProfiles) {
                        $staff->user->update(['name' => $validated['full_name']]);
                    }
                }

                if ($newPhotoPath && $oldPhotoPath) {
                    DB::afterCommit(function () use ($oldPhotoPath) {
                        Storage::disk('public')->delete($oldPhotoPath);
                    });
                }
            });

            return redirect()->back()->with('success', 'Data staf diperbarui.');
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }
            Log::error('Failed to update staff: ' . $e->getMessage(), ['staff_id' => $staff->id, 'exception' => $e]);
            return redirect()->back()->with('error', 'Gagal memperbarui data staf. Silakan coba lagi.');
        }
    }

    public function destroy($id)
    {
        $authUser = auth()->user();
        if (!$authUser || !$authUser->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit'])) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat menghapus data staf.');
        }

        $staff = Staff::find($id);
        if (!$staff) {
            return redirect()->back()->with('success', 'Data staf sudah berhasil dihapus sebelumnya.');
        }

        if (!$this->userCanAccessStaffUnit($authUser, $staff)) {
            abort(403, 'Akses Ditolak: Anda tidak dapat menghapus data staf dari unit lain.');
        }

        $photoToDelete = $staff->photo;

        DB::transaction(function () use ($staff, $photoToDelete) {
            $user = $staff->user;
            $staff->delete();

            if ($user) {
                $hasOtherProfiles = DB::table('teachers')->where('user_id', $user->id)->exists()
                    || DB::table('students')->where('user_id', $user->id)->exists()
                    || DB::table('employee_attendances')->where('user_id', $user->id)->exists();

                $nonStaffRoles = $user->roles()->whereNotIn('name', ['staff_unit', 'staff_yayasan'])->count();

                if (!$hasOtherProfiles && $nonStaffRoles === 0) {
                    try {
                        $user->delete();
                    } catch (\Throwable $e) {
                        $user->removeRole('staff_unit');
                        $user->removeRole('staff_yayasan');
                    }
                } else {
                    $user->removeRole('staff_unit');
                    $user->removeRole('staff_yayasan');
                }
            }

            if ($photoToDelete) {
                DB::afterCommit(function () use ($photoToDelete) {
                    Storage::disk('public')->delete($photoToDelete);
                });
            }
        });

        return redirect()->back()->with('success', 'Data staf berhasil dihapus.');
    }
}
