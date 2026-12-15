<?php

namespace App\Modules\Yayasan\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Yayasan\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    private const GLOBAL_ROLES = [
        'super_admin_yayasan',
        'admin_yayasan',
        'pembina_yayasan',
        'pengawas_yayasan',
        'humas_yayasan',
        'staff_yayasan',
    ];

    private function isGlobalAdminUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return \DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('model_has_roles.model_id', $user->id)
            ->whereIn('roles.name', ['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan', 'staff_yayasan'])
            ->exists();
    }

    private function userBelongsToUnit(User $targetUser, int $unitId): bool
    {
        if ($unitId <= 0) {
            return false;
        }

        return \DB::table('model_has_roles')
            ->where('model_id', $targetUser->id)
            ->where('model_type', User::class)
            ->where('team_id', $unitId)
            ->exists()
            || \DB::table('teachers')->where('user_id', $targetUser->id)->where('unit_id', $unitId)->exists()
            || \DB::table('staff')->where('user_id', $targetUser->id)->where('unit_id', $unitId)->exists()
            || \DB::table('students')->where('user_id', $targetUser->id)->where('unit_id', $unitId)->exists();
    }

    private function resolvePrimaryUnitId(User $targetUser, \Illuminate\Support\Collection $roleInfos): ?int
    {
        $teamIds = $roleInfos
            ->pluck('team_id')
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($teamIds)) {
            return null;
        }

        // Prefer primary administrative unit from employee/student profile when the user holds multi-unit roles
        $profileUnitId = \DB::table('teachers')->where('user_id', $targetUser->id)->value('unit_id')
            ?? \DB::table('staff')->where('user_id', $targetUser->id)->value('unit_id')
            ?? \DB::table('students')->where('user_id', $targetUser->id)->value('unit_id');

        if ($profileUnitId !== null && in_array((int) $profileUnitId, $teamIds, true)) {
            return (int) $profileUnitId;
        }

        return $teamIds[0];
    }

    private function normalizeAdditionalUnitRoles(array $entries, ?int $primaryUnitId): array
    {
        $normalized = [];
        foreach ($entries as $entry) {
            $unitId = isset($entry['unit_id']) ? (int) $entry['unit_id'] : 0;
            $roles = array_values(array_unique(array_filter(
                (array) ($entry['roles'] ?? []),
                fn ($r) => is_string($r) && $r !== '' && !in_array($r, self::GLOBAL_ROLES, true)
            )));

            if ($unitId <= 0 || empty($roles)) {
                continue;
            }
            if ($primaryUnitId !== null && $unitId === $primaryUnitId) {
                continue;
            }

            $normalized[$unitId] = array_values(array_unique(array_merge($normalized[$unitId] ?? [], $roles)));
        }

        return $normalized;
    }

    private function syncSpmbParentRoles(): void
    {
        if (\Illuminate\Support\Facades\Cache::has('spmb_parent_roles_synced_v1')) {
            return;
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('spmb_applicants')) {
            return;
        }

        $parentRole = Role::firstOrCreate([
            'name' => 'orang_tua',
            'guard_name' => 'web',
        ]);

        $unassignedApplicants = \DB::table('spmb_applicants')
            ->whereNotNull('user_id')
            ->whereNotNull('unit_id')
            ->whereNotExists(function ($q) use ($parentRole) {
                $q->select(\DB::raw(1))
                  ->from('model_has_roles')
                  ->whereColumn('model_has_roles.model_id', 'spmb_applicants.user_id')
                  ->where('model_has_roles.role_id', $parentRole->id);
            })
            ->select('user_id', 'unit_id')
            ->get();

        foreach ($unassignedApplicants as $row) {
            \DB::table('model_has_roles')->updateOrInsert([
                'role_id' => $parentRole->id,
                'model_type' => User::class,
                'model_id' => $row->user_id,
            ], [
                'team_id' => $row->unit_id,
            ]);
        }

        // Also fix any existing orang_tua role rows that have team_id = NULL but exist in spmb_applicants
        $nullUnitRows = \DB::table('model_has_roles')
            ->join('spmb_applicants', 'spmb_applicants.user_id', '=', 'model_has_roles.model_id')
            ->where('model_has_roles.role_id', $parentRole->id)
            ->whereNull('model_has_roles.team_id')
            ->whereNotNull('spmb_applicants.unit_id')
            ->select('model_has_roles.model_id', 'spmb_applicants.unit_id')
            ->get();

        foreach ($nullUnitRows as $row) {
            \DB::table('model_has_roles')
                ->where('role_id', $parentRole->id)
                ->where('model_id', $row->model_id)
                ->whereNull('team_id')
                ->update(['team_id' => $row->unit_id]);
        }

        \Illuminate\Support\Facades\Cache::put('spmb_parent_roles_synced_v1', true, now()->addMinutes(30));
    }

    public function index(Request $request)
    {
        $this->syncSpmbParentRoles();

        $query = User::query();

        // Unit Isolation Check
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);
        if (!$isGlobalAdmin) {
            $unitId = session('active_unit_id');
            $query->where(function ($subQ) use ($unitId) {
                $subQ->whereExists(function ($q1) use ($unitId) {
                    $q1->select(\DB::raw(1))
                      ->from('model_has_roles')
                      ->whereColumn('model_has_roles.model_id', 'users.id')
                      ->where('model_has_roles.team_id', $unitId);
                })
                ->orWhereExists(function ($q2) use ($unitId) {
                    $q2->select(\DB::raw(1))
                       ->from('teachers')
                       ->whereColumn('teachers.user_id', 'users.id')
                       ->where('teachers.unit_id', $unitId);
                })
                ->orWhereExists(function ($q3) use ($unitId) {
                    $q3->select(\DB::raw(1))
                       ->from('staff')
                       ->whereColumn('staff.user_id', 'users.id')
                       ->where('staff.unit_id', $unitId);
                })
                ->orWhereExists(function ($q4) use ($unitId) {
                    $q4->select(\DB::raw(1))
                       ->from('students')
                       ->whereColumn('students.user_id', 'users.id')
                       ->where('students.unit_id', $unitId);
                })
                ->orWhereExists(function ($q5) use ($unitId) {
                    $q5->select(\DB::raw(1))
                       ->from('spmb_applicants')
                       ->whereColumn('spmb_applicants.user_id', 'users.id')
                       ->where('spmb_applicants.unit_id', $unitId);
                });
            });
        }

        // Search Filter
        $query->when($request->filled('search'), function ($q) use ($request) {
            $term = trim($request->search);
            $q->where(function ($sub) use ($term) {
                $sub->where('users.name', 'like', "%{$term}%")
                    ->orWhere('users.email', 'like', "%{$term}%")
                    ->orWhere('users.phone', 'like', "%{$term}%")
                    ->orWhereExists(function ($tQ) use ($term) {
                        $tQ->select(\DB::raw(1))
                           ->from('teachers')
                           ->whereColumn('teachers.user_id', 'users.id')
                           ->where(function ($tSub) use ($term) {
                               $tSub->where('nip', 'like', "%{$term}%")
                                    ->orWhere('phone', 'like', "%{$term}%")
                                    ->orWhere('full_name', 'like', "%{$term}%");
                           });
                    })
                    ->orWhereExists(function ($sQ) use ($term) {
                        $sQ->select(\DB::raw(1))
                           ->from('staff')
                           ->whereColumn('staff.user_id', 'users.id')
                           ->where(function ($sSub) use ($term) {
                               $sSub->where('nip', 'like', "%{$term}%")
                                    ->orWhere('phone', 'like', "%{$term}%")
                                    ->orWhere('full_name', 'like', "%{$term}%");
                           });
                    })
                    ->orWhereExists(function ($stQ) use ($term) {
                        $stQ->select(\DB::raw(1))
                           ->from('students')
                           ->whereColumn('students.user_id', 'users.id')
                           ->where(function ($stSub) use ($term) {
                               $stSub->where('nis', 'like', "%{$term}%")
                                    ->orWhere('nisn', 'like', "%{$term}%")
                                    ->orWhere('full_name', 'like', "%{$term}%");
                           });
                    });
            });
        });

        // Role Filter (using whereExists to include team-scoped roles)
        $query->when($request->filled('role'), function ($q) use ($request) {
            $role = $request->role;
            $q->where(function ($roleSub) use ($role) {
                $roleSub->whereExists(function ($mq) use ($role) {
                    $mq->select(\DB::raw(1))
                       ->from('model_has_roles')
                       ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                       ->whereColumn('model_has_roles.model_id', 'users.id')
                       ->where('roles.name', $role);
                });

                if ($role === 'teacher') {
                    $roleSub->orWhereExists(function ($tq) {
                        $tq->select(\DB::raw(1))
                           ->from('teachers')
                           ->whereColumn('teachers.user_id', 'users.id');
                    });
                } elseif (in_array($role, ['staff_unit', 'staff_yayasan'])) {
                    $roleSub->orWhereExists(function ($sq) {
                        $sq->select(\DB::raw(1))
                           ->from('staff')
                           ->whereColumn('staff.user_id', 'users.id');
                    });
                } elseif (in_array($role, ['siswa', 'student'])) {
                    $roleSub->orWhereExists(function ($stq) {
                        $stq->select(\DB::raw(1))
                           ->from('students')
                           ->whereColumn('students.user_id', 'users.id');
                    });
                }
            });
        });

        // Unit Filter
        $query->when($request->filled('unit_id'), function ($q) use ($request) {
            $unitId = $request->unit_id;
            $q->where(function ($subQ) use ($unitId) {
                $subQ->whereExists(function ($q1) use ($unitId) {
                    $q1->select(\DB::raw(1))
                       ->from('model_has_roles')
                       ->whereColumn('model_has_roles.model_id', 'users.id')
                       ->where('model_has_roles.team_id', $unitId);
                })
                ->orWhereExists(function ($q2) use ($unitId) {
                    $q2->select(\DB::raw(1))
                       ->from('teachers')
                       ->whereColumn('teachers.user_id', 'users.id')
                       ->where('teachers.unit_id', $unitId);
                })
                ->orWhereExists(function ($q3) use ($unitId) {
                    $q3->select(\DB::raw(1))
                       ->from('staff')
                       ->whereColumn('staff.user_id', 'users.id')
                       ->where('staff.unit_id', $unitId);
                })
                ->orWhereExists(function ($q4) use ($unitId) {
                    $q4->select(\DB::raw(1))
                       ->from('students')
                       ->whereColumn('students.user_id', 'users.id')
                       ->where('students.unit_id', $unitId);
                })
                ->orWhereExists(function ($q5) use ($unitId) {
                    $q5->select(\DB::raw(1))
                       ->from('spmb_applicants')
                       ->whereColumn('spmb_applicants.user_id', 'users.id')
                       ->where('spmb_applicants.unit_id', $unitId);
                });
            });
        });
        
        $users = $query
            ->with(['teacher_profile:id,user_id,unit_id,photo', 'staff:id,user_id,unit_id,photo', 'student:id,user_id,unit_id,photo'])
            ->latest('users.id')
            ->paginate(10)
            ->withQueryString();

        // Batch-fetch roles & unit mappings for the 10 paginated users (replaces ~70 per-row N+1 queries)
        $pageUserIds = $users->getCollection()->pluck('id')->all();
        $rolesByUser = [];
        $unitIdsByUser = [];
        $unitRolesByUser = [];

        if (!empty($pageUserIds)) {
            $roleRows = \DB::table('model_has_roles')
                ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
                ->whereIn('model_has_roles.model_id', $pageUserIds)
                ->select('model_has_roles.model_id', 'model_has_roles.team_id', 'roles.name')
                ->get();

            foreach ($roleRows as $row) {
                $rolesByUser[$row->model_id][] = $row->name;
                if ($row->team_id) {
                    $tid = (int) $row->team_id;
                    $unitIdsByUser[$row->model_id][] = $tid;
                    $unitRolesByUser[$row->model_id][$tid][] = $row->name;
                }
            }

            $spmbRows = \DB::table('spmb_applicants')
                ->whereIn('user_id', $pageUserIds)
                ->whereNotNull('unit_id')
                ->select('user_id', 'unit_id')
                ->get();

            foreach ($spmbRows as $row) {
                $unitIdsByUser[$row->user_id][] = (int) $row->unit_id;
            }
        }

        $allUnitsMap = (request()->attributes->get('resolved_all_units') ?? Unit::orderBy('id')->get())->keyBy('id');

        $users->through(function ($user) use ($rolesByUser, $unitIdsByUser, $unitRolesByUser, $allUnitsMap) {
            $uIds = $unitIdsByUser[$user->id] ?? [];
            if ($user->teacher_profile?->unit_id) $uIds[] = (int) $user->teacher_profile->unit_id;
            if ($user->staff?->unit_id) $uIds[] = (int) $user->staff->unit_id;
            if ($user->student?->unit_id) $uIds[] = (int) $user->student->unit_id;
            $unitNames = collect(array_unique($uIds))
                ->map(fn ($id) => $allUnitsMap->get($id)?->name)
                ->filter()
                ->values();

            $unitRoleAssignments = collect($unitRolesByUser[$user->id] ?? [])
                ->map(function ($rList, $tid) use ($allUnitsMap) {
                    $unitObj = $allUnitsMap->get((int) $tid);
                    if (!$unitObj) {
                        return null;
                    }
                    return [
                        'unit_id' => (int) $tid,
                        'unit_name' => $unitObj->name,
                        'roles' => array_values(array_unique($rList)),
                    ];
                })
                ->filter()
                ->values();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'profile_photo_url' => $user->profile_photo_url,
                'roles' => array_values(array_unique($rolesByUser[$user->id] ?? [])),
                'units' => $unitNames,
                'unit_roles' => $unitRoleAssignments,
                'is_active' => !is_null($user->email_verified_at),
                'created_at' => $user->created_at ? $user->created_at->format('d M Y') : '-',
            ];
        });

        return Inertia::render('Yayasan/Users/Index', [
            'users' => $users,
            'units' => $isGlobalAdmin ? $allUnitsMap->values() : $allUnitsMap->where('id', (int) session('active_unit_id'))->values(),
            'roles' => Role::where('name', '!=', 'super_admin_yayasan')->pluck('name'),
            'filters' => [
                'search' => $request->input('search', ''),
                'role' => $request->input('role', ''),
                'unit_id' => $request->input('unit_id', ''),
            ],
        ]);
    }

    public function create()
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);
        $units = $isGlobalAdmin 
            ? Unit::all() 
            : Unit::where('id', session('active_unit_id'))->get();

        $rolesQuery = Role::query();
        if (!$isGlobalAdmin) {
            $rolesQuery->whereNotIn('name', ['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan', 'humas_yayasan', 'staff_yayasan']);
        } else {
            $rolesQuery->where('name', '!=', 'super_admin_yayasan');
        }

        $unitAssignableRoles = Role::whereNotIn('name', self::GLOBAL_ROLES)->pluck('name');

        return Inertia::render('Yayasan/Users/Create', [
            'units' => $units,
            'roles' => $rolesQuery->pluck('name'),
            'unitAssignableRoles' => $unitAssignableRoles,
            'isGlobalAdmin' => $isGlobalAdmin,
        ]);
    }

    public function store(Request $request)
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'roles' => 'required_without:role|array|min:1',
            'roles.*' => 'string|exists:roles,name',
            'role' => 'nullable|string|exists:roles,name',
            'unit_id' => 'nullable|exists:units,id',
            'additional_unit_roles' => 'nullable|array',
            'additional_unit_roles.*.unit_id' => 'required|integer|exists:units,id',
            'additional_unit_roles.*.roles' => 'required|array|min:1',
            'additional_unit_roles.*.roles.*' => 'string|exists:roles,name',
        ]);

        $requestedRoles = array_values(array_unique($request->roles ?? ($request->role ? [$request->role] : [])));
        $rawAdditional = $request->input('additional_unit_roles', []);

        if (!$isGlobalAdmin) {
            if (empty($request->unit_id) || (int) $request->unit_id !== (int) session('active_unit_id')) {
                abort(403, 'Akses Ditolak: Anda tidak dapat membuat pengguna untuk unit lain.');
            }
            if (!empty($rawAdditional)) {
                abort(403, 'Akses Ditolak: Hanya Admin Yayasan yang dapat memberikan akses multi-unit.');
            }

            foreach ($requestedRoles as $r) {
                if (in_array($r, self::GLOBAL_ROLES, true)) {
                    abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk memberikan peran global yayasan.');
                }
            }
        }

        $primaryUnitId = $request->unit_id ? (int) $request->unit_id : null;
        $additionalMap = $isGlobalAdmin ? $this->normalizeAdditionalUnitRoles($rawAdditional, $primaryUnitId) : [];

        // If any additional entry matched primaryUnitId, merge its unit roles into primary roles
        if ($isGlobalAdmin && $primaryUnitId !== null) {
            foreach ($rawAdditional as $entry) {
                if ((int) ($entry['unit_id'] ?? 0) === $primaryUnitId) {
                    foreach ((array) ($entry['roles'] ?? []) as $extraRole) {
                        if (!in_array($extraRole, self::GLOBAL_ROLES, true)) {
                            $requestedRoles[] = $extraRole;
                        }
                    }
                }
            }
            $requestedRoles = array_values(array_unique($requestedRoles));
        }

        $previousTeamId = getPermissionsTeamId();

        try {
            \DB::transaction(function () use ($request, $requestedRoles, $primaryUnitId, $additionalMap) {
                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'password' => Hash::make($request->password),
                    'email_verified_at' => now(), // Auto-verify since Admin created it
                ]);

                // Assign Primary Unit & Global Roles
                foreach ($requestedRoles as $r) {
                    if (in_array($r, self::GLOBAL_ROLES, true)) {
                        setPermissionsTeamId(null);
                    } else {
                        setPermissionsTeamId($primaryUnitId);
                    }
                    $user->assignRole($r);
                }

                // Assign Additional Unit Roles (Multi-Unit access without altering primary administrative profile)
                foreach ($additionalMap as $extraUnitId => $extraRoles) {
                    setPermissionsTeamId($extraUnitId);
                    foreach ($extraRoles as $extraRole) {
                        $user->assignRole($extraRole);
                    }
                }

                // Sync Profile Data ONLY for primary unit_id
                if ($primaryUnitId) {
                    foreach ($requestedRoles as $role) {
                        $this->syncUserProfile($user, $role, $primaryUnitId);
                    }
                }
            });
        } finally {
            setPermissionsTeamId($previousTeamId);
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return redirect()->route('yayasan.users.index')->with('success', 'User berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);
        $activeSessionUnitId = session('active_unit_id') ? (int) session('active_unit_id') : null;

        // Fetch all current roles & team_id
        $roleInfos = \DB::table('model_has_roles')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('model_has_roles.model_id', $user->id)
            ->where('model_has_roles.model_type', User::class)
            ->select('model_has_roles.team_id', 'roles.name as role_name')
            ->get();

        if (!$isGlobalAdmin) {
            if (!$activeSessionUnitId || !$this->userBelongsToUnit($user, $activeSessionUnitId)) {
                abort(403, 'Akses Ditolak: Anda tidak memiliki akses untuk mengedit pengguna di unit lain.');
            }
            $targetUnitId = $activeSessionUnitId;
            $currentRoles = $roleInfos
                ->filter(fn ($r) => (int) $r->team_id === $activeSessionUnitId)
                ->pluck('role_name')
                ->unique()
                ->values()
                ->all();
            $additionalUnitRoles = [];
        } else {
            $targetUnitId = $this->resolvePrimaryUnitId($user, $roleInfos);
            $currentRoles = $roleInfos
                ->filter(fn ($r) => $r->team_id === null || in_array($r->role_name, self::GLOBAL_ROLES, true) || ($targetUnitId !== null && (int) $r->team_id === $targetUnitId))
                ->pluck('role_name')
                ->unique()
                ->values()
                ->all();

            $additionalUnitRoles = $roleInfos
                ->filter(fn ($r) => $r->team_id !== null && !in_array($r->role_name, self::GLOBAL_ROLES, true) && (int) $r->team_id !== $targetUnitId)
                ->groupBy(fn ($r) => (int) $r->team_id)
                ->map(fn ($group, $uId) => [
                    'unit_id' => (int) $uId,
                    'roles' => $group->pluck('role_name')->unique()->values()->all(),
                ])
                ->values()
                ->all();
        }

        $units = $isGlobalAdmin ? Unit::orderBy('id')->get() : Unit::where('id', $activeSessionUnitId)->get();

        $rolesQuery = Role::query();
        if (!$isGlobalAdmin) {
            $rolesQuery->whereNotIn('name', self::GLOBAL_ROLES);
        } else {
            $rolesQuery->where('name', '!=', 'super_admin_yayasan');
        }

        $unitAssignableRoles = Role::whereNotIn('name', self::GLOBAL_ROLES)->pluck('name');

        $user->load(['teacher_profile:id,user_id,photo', 'staff:id,user_id,photo', 'student:id,user_id,photo']);

        return Inertia::render('Yayasan/Users/Edit', [
            'user' => array_merge($user->toArray(), [
                'profile_photo_url' => $user->profile_photo_url,
            ]),
            'currentUnitId' => $targetUnitId,
            'currentRoles' => $currentRoles,
            'additionalUnitRoles' => $additionalUnitRoles,
            'units' => $units,
            'roles' => $rolesQuery->pluck('name'),
            'unitAssignableRoles' => $unitAssignableRoles,
            'isGlobalAdmin' => $isGlobalAdmin,
            'linkedProfiles' => $this->linkedProfiles($user),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);
        $activeSessionUnitId = session('active_unit_id') ? (int) session('active_unit_id') : null;

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'photo' => 'nullable|image|mimes:jpeg,jpg,png,webp,gif,bmp|max:10240',
            'roles' => 'required_without:role|array|min:1',
            'roles.*' => 'string|exists:roles,name',
            'role' => 'nullable|string|exists:roles,name',
            'unit_id' => 'nullable|exists:units,id',
            'additional_unit_roles' => 'nullable|array',
            'additional_unit_roles.*.unit_id' => 'required|integer|exists:units,id',
            'additional_unit_roles.*.roles' => 'required|array|min:1',
            'additional_unit_roles.*.roles.*' => 'string|exists:roles,name',
        ]);

        $requestedRoles = array_values(array_unique($request->roles ?? ($request->role ? [$request->role] : [])));
        $rawAdditional = $request->input('additional_unit_roles', []);

        if (!$isGlobalAdmin) {
            if (!$activeSessionUnitId || !$this->userBelongsToUnit($user, $activeSessionUnitId)) {
                abort(403, 'Akses Ditolak: Anda tidak memiliki akses untuk mengubah pengguna di unit lain.');
            }
            if ((int) $request->unit_id !== $activeSessionUnitId) {
                abort(403, 'Akses Ditolak: Anda tidak dapat memindahkan pengguna ke unit lain.');
            }
            if (!empty($rawAdditional)) {
                abort(403, 'Akses Ditolak: Hanya Admin Yayasan yang dapat mengatur akses multi-unit.');
            }

            foreach ($requestedRoles as $r) {
                if (in_array($r, self::GLOBAL_ROLES, true)) {
                    abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk memberikan peran global yayasan.');
                }
            }
        }
        
        $updateData = [
            'name' => $request->name,
            'email' => $request->email,
        ];

        if ($request->hasFile('photo')) {
            if ($user->profile_photo) {
                \Storage::disk('public')->delete($user->profile_photo);
            }

            $file = $request->file('photo');
            $randomName = \Illuminate\Support\Str::random(40) . '.webp';
            $relativePath = 'profile-photos/' . $randomName;
            $destinationPath = storage_path('app/public/' . $relativePath);

            if (!file_exists(dirname($destinationPath))) {
                mkdir(dirname($destinationPath), 0755, true);
            }

            try {
                $imageContent = file_get_contents($file->getRealPath());
                $srcImage = @imagecreatefromstring($imageContent);

                if ($srcImage !== false) {
                    imagealphablending($srcImage, true);
                    imagesavealpha($srcImage, true);
                    imagewebp($srcImage, $destinationPath, 82);
                    imagedestroy($srcImage);
                } else {
                    $relativePath = $file->store('profile-photos', 'public');
                }
            } catch (\Throwable $e) {
                $relativePath = $file->store('profile-photos', 'public');
            }

            $updateData['profile_photo'] = $relativePath;
        }

        $primaryUnitId = $request->unit_id ? (int) $request->unit_id : null;
        $additionalMap = $isGlobalAdmin ? $this->normalizeAdditionalUnitRoles($rawAdditional, $primaryUnitId) : [];

        // If any additional entry matched primaryUnitId, merge its unit roles into primary roles
        if ($isGlobalAdmin && $primaryUnitId !== null) {
            foreach ($rawAdditional as $entry) {
                if ((int) ($entry['unit_id'] ?? 0) === $primaryUnitId) {
                    foreach ((array) ($entry['roles'] ?? []) as $extraRole) {
                        if (!in_array($extraRole, self::GLOBAL_ROLES, true)) {
                            $requestedRoles[] = $extraRole;
                        }
                    }
                }
            }
            $requestedRoles = array_values(array_unique($requestedRoles));
        }

        $previousTeamId = getPermissionsTeamId();

        try {
            \DB::transaction(function () use ($user, $updateData, $isGlobalAdmin, $activeSessionUnitId, $requestedRoles, $primaryUnitId, $additionalMap) {
                $user->update($updateData);

                if ($isGlobalAdmin) {
                    // Global Admin manages full role set (primary + global + additional units)
                    \DB::table('model_has_roles')
                        ->where('model_id', $user->id)
                        ->where('model_type', User::class)
                        ->delete();

                    foreach ($requestedRoles as $r) {
                        if (in_array($r, self::GLOBAL_ROLES, true)) {
                            setPermissionsTeamId(null);
                        } else {
                            setPermissionsTeamId($primaryUnitId);
                        }
                        $user->assignRole($r);
                    }

                    foreach ($additionalMap as $extraUnitId => $extraRoles) {
                        setPermissionsTeamId($extraUnitId);
                        foreach ($extraRoles as $extraRole) {
                            $user->assignRole($extraRole);
                        }
                    }
                } else {
                    // Unit Admin only replaces roles for their own active unit, preserving roles in other units!
                    \DB::table('model_has_roles')
                        ->where('model_id', $user->id)
                        ->where('model_type', User::class)
                        ->where('team_id', $activeSessionUnitId)
                        ->delete();

                    setPermissionsTeamId($activeSessionUnitId);
                    foreach ($requestedRoles as $r) {
                        $user->assignRole($r);
                    }
                }

                if ($primaryUnitId) {
                    if ($isGlobalAdmin) {
                        // Sync primary administrative profiles ONLY to primaryUnitId (additional units remain supervisory roles)
                        \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)
                            ->update(['unit_id' => $primaryUnitId, 'full_name' => $user->name]);
                        \App\Modules\Employee\Models\Staff::where('user_id', $user->id)
                            ->update(['unit_id' => $primaryUnitId, 'full_name' => $user->name]);
                    } else {
                        // Unit admin only updates names of profiles already belonging to their active unit
                        \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)
                            ->where('unit_id', $activeSessionUnitId)
                            ->update(['full_name' => $user->name]);
                        \App\Modules\Employee\Models\Staff::where('user_id', $user->id)
                            ->where('unit_id', $activeSessionUnitId)
                            ->update(['full_name' => $user->name]);
                    }

                    foreach ($requestedRoles as $role) {
                        $this->syncUserProfile($user, $role, $primaryUnitId);
                    }
                }
            });
        } finally {
            setPermissionsTeamId($previousTeamId);
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return redirect()->route('yayasan.users.index')->with('success', 'User berhasil diperbarui.');
    }

    public function destroy(User $user)
    {
        if ($user->hasRole('super_admin_yayasan')) {
             return redirect()->back()->with('error', 'Tidak bisa menghapus Super Admin.');
        }

        if (auth()->id() === $user->id) {
             return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.');
        }

        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);

        if (!$isGlobalAdmin) {
            $activeUnitId = (int) session('active_unit_id');
            if (!$this->userBelongsToUnit($user, $activeUnitId)) {
                abort(403, 'Akses Ditolak: Anda tidak dapat menghapus pengguna dari unit lain.');
            }
            $hasOtherUnitRoles = \DB::table('model_has_roles')
                ->where('model_id', $user->id)
                ->where('model_type', User::class)
                ->whereNotNull('team_id')
                ->where('team_id', '!=', $activeUnitId)
                ->exists();
            if ($hasOtherUnitRoles) {
                return redirect()->back()->with('error', 'Pengguna ini memiliki akses multi-unit. Hubungi Admin Yayasan untuk menonaktifkan atau mengubah akses lintas unitnya.');
            }
        }

        // Guard against cascade-deleting linked academic/employee/counseling/attendance records
        $checks = [
            ['students', 'user_id', 'profil siswa'],
            ['teachers', 'user_id', 'profil guru'],
            ['staff', 'user_id', 'profil staf'],
            ['employee_attendances', 'user_id', 'riwayat presensi pegawai'],
            ['counseling_sessions', 'counselor_id', 'sesi konseling'],
        ];
        $blockers = [];
        foreach ($checks as [$table, $col, $label]) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\Schema::hasColumn($table, $col)
                && \DB::table($table)->where($col, $user->id)->exists()
            ) {
                $blockers[] = $label;
            }
        }

        if (!empty($blockers)) {
            return redirect()->back()->with(
                'error',
                'Pengguna tidak dapat dihapus karena masih terhubung dengan ' . implode(', ', $blockers) . '. Lepaskan/kelola profil terkait terlebih dahulu agar data tidak ikut terhapus.'
            );
        }

        $user->delete();
        return redirect()->back()->with('success', 'User berhasil dihapus.');
    }

    /**
     * Sinkronkan semua profil pegawai (guru/staff) milik user ke unit tertentu.
     */
    public function syncProfilesUnit(Request $request, User $user)
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);

        $request->validate([
            'unit_id' => 'required|exists:units,id',
        ]);

        $unitId = (int) $request->unit_id;

        if (!$isGlobalAdmin) {
            $activeUnitId = (int) session('active_unit_id');
            if (!$this->userBelongsToUnit($user, $activeUnitId) || $unitId !== $activeUnitId) {
                abort(403, 'Akses Ditolak: Anda tidak dapat memindahkan pegawai ke unit lain.');
            }
        }

        // 1. Update Teacher profiles
        \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)
            ->update(['unit_id' => $unitId, 'full_name' => $user->name]);

        // 2. Update Staff profiles
        \App\Modules\Employee\Models\Staff::where('user_id', $user->id)
            ->update(['unit_id' => $unitId, 'full_name' => $user->name]);

        // 3. Only align roles safely if user does NOT hold intentional multi-unit assignments
        $distinctTeams = \DB::table('model_has_roles')
            ->where('model_id', $user->id)
            ->where('model_type', User::class)
            ->whereNotNull('team_id')
            ->distinct()
            ->pluck('team_id');

        if ($distinctTeams->count() <= 1) {
            $globalRoleIds = \DB::table('roles')->whereIn('name', self::GLOBAL_ROLES)->pluck('id')->toArray();

            \DB::table('model_has_roles')
                ->where('model_id', $user->id)
                ->where('model_type', User::class)
                ->whereNotIn('role_id', $globalRoleIds)
                ->update(['team_id' => $unitId]);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $unit = \App\Modules\Yayasan\Models\Unit::find($unitId);
        $unitName = $unit ? $unit->name : "Unit #{$unitId}";

        return redirect()->back()->with('success', "Semua profil pegawai untuk {$user->name} berhasil disinkronkan ke {$unitName}.");
    }

    /**
     * Lepas atau hapus profil tertentu (guru/staff/siswa) yang terhubung ke akun user.
     */
    public function unlinkProfile(Request $request, User $user)
    {
        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);

        $request->validate([
            'type' => 'required|in:guru,staff,siswa',
            'profile_id' => 'required|integer',
            'action' => 'nullable|in:unlink,delete',
        ]);

        $type = $request->type;
        $profileId = (int) $request->profile_id;
        $action = $request->input('action', 'unlink');

        if ($type === 'guru') {
            $teacher = \App\Modules\Academic\Models\Teacher::where('id', $profileId)
                ->where('user_id', $user->id)
                ->first();

            if (!$teacher) {
                return redirect()->back()->with('error', 'Profil guru tidak ditemukan atau tidak terhubung dengan user ini.');
            }

            if (!$isGlobalAdmin && $teacher->unit_id != session('active_unit_id')) {
                abort(403, 'Akses Ditolak: Anda tidak dapat mengubah profil di unit lain.');
            }

            $hasSchedules = \App\Modules\Academic\Models\ClassSchedule::where('teacher_id', $teacher->id)->exists();
            $hasJournals = \App\Modules\Academic\Models\TeachingJournal::where('teacher_id', $teacher->id)->exists();
            $isHomeroom = \App\Modules\Academic\Models\Classroom::where('homeroom_teacher_id', $teacher->id)->exists();

            if ($action === 'delete') {
                if ($hasSchedules || $hasJournals || $isHomeroom) {
                    $teacher->update(['user_id' => null]);
                    return redirect()->back()->with('warning', 'Profil guru memiliki data jadwal/jurnal aktif sehingga tidak dihapus permanen, namun keterhubungan akun berhasil dilepas.');
                }
                $teacher->delete();
                return redirect()->back()->with('success', 'Profil guru berhasil dihapus.');
            } else {
                $teacher->update(['user_id' => null]);
                return redirect()->back()->with('success', 'Profil guru berhasil dilepas dari akun ini.');
            }
        } elseif ($type === 'staff') {
            $staff = \App\Modules\Employee\Models\Staff::where('id', $profileId)
                ->where('user_id', $user->id)
                ->first();

            if (!$staff) {
                return redirect()->back()->with('error', 'Profil staff tidak ditemukan atau tidak terhubung dengan user ini.');
            }

            if (!$isGlobalAdmin && $staff->unit_id != session('active_unit_id')) {
                abort(403, 'Akses Ditolak: Anda tidak dapat mengubah profil di unit lain.');
            }

            if ($action === 'delete') {
                $staff->delete();
                return redirect()->back()->with('success', 'Profil staff berhasil dihapus.');
            } else {
                $staff->update(['user_id' => null]);
                return redirect()->back()->with('success', 'Profil staff berhasil dilepas dari akun ini.');
            }
        } elseif ($type === 'siswa') {
            $student = \App\Modules\Academic\Models\Student::where('id', $profileId)
                ->where('user_id', $user->id)
                ->first();

            if (!$student) {
                return redirect()->back()->with('error', 'Profil siswa tidak ditemukan atau tidak terhubung dengan user ini.');
            }

            if (!$isGlobalAdmin && $student->unit_id != session('active_unit_id')) {
                abort(403, 'Akses Ditolak: Anda tidak dapat mengubah profil di unit lain.');
            }

            // Always only unlink user_id for student to preserve academic records
            $student->update(['user_id' => null]);
            return redirect()->back()->with('success', 'Profil siswa berhasil dilepas dari akun user ini.');
        }

        return redirect()->back()->with('error', 'Tipe profil tidak valid.');
    }

    /**
     * Semua profil (guru/staff/siswa) yang terhubung ke akun ini, beserta unitnya.
     * Dipakai halaman Edit User untuk memberi peringatan bila satu akun dipakai
     * oleh lebih dari satu orang / unit (lihat command users:split-shared-accounts).
     */
    private function linkedProfiles(User $user): array
    {
        $map = fn ($type) => fn ($row) => [
            'type' => $type,
            'id' => $row->id,
            'name' => $row->full_name,
            'unit_id' => $row->unit_id,
            'unit_name' => $row->unit_name,
        ];

        $query = fn ($table) => \DB::table($table)
            ->leftJoin('units', 'units.id', '=', "{$table}.unit_id")
            ->where("{$table}.user_id", $user->id)
            ->get(["{$table}.id", "{$table}.full_name", "{$table}.unit_id", 'units.name as unit_name']);

        return collect()
            ->merge($query('teachers')->map($map('guru')))
            ->merge($query('staff')->map($map('staff')))
            ->merge($query('students')->map($map('siswa')))
            ->values()
            ->all();
    }

    /**
     * Helper to Auto-Sync User Data with Specific Profiles (Teacher, Staff, Student)
     */
    private function syncUserProfile(User $user, string $role, $unitId)
    {
        if (!$unitId) return;

        // 1. Teacher Sync
        if ($role === 'teacher') {
            $teacher = \App\Modules\Academic\Models\Teacher::where('user_id', $user->id)->first();
            if ($teacher) {
                $teacher->update([
                    'unit_id' => $unitId,
                    'full_name' => $user->name,
                ]);
            } else {
                 \App\Modules\Academic\Models\Teacher::create([
                    'user_id' => $user->id,
                    'unit_id' => $unitId,
                    'full_name' => $user->name,
                    'gender' => 'L', // Default
                ]);
            }
        }

        // 2. Staff Sync
        if (in_array($role, ['staff_unit', 'staff_yayasan'])) {
             $staff = \App\Modules\Employee\Models\Staff::where('user_id', $user->id)->first();
             if ($staff) {
                 $staff->update([
                    'unit_id' => $unitId,
                    'full_name' => $user->name,
                 ]);
             } else {
                 \App\Modules\Employee\Models\Staff::create([
                    'user_id' => $user->id,
                    'unit_id' => $unitId,
                    'full_name' => $user->name,
                    'gender' => 'L', // Default
                    'is_active' => true,
                ]);
             }
        }

        // 3. Student Sync
        if ($role === 'siswa') {
             $activeYear = \App\Modules\Yayasan\Models\AcademicYear::where('is_active', true)->first();
             $student = \App\Modules\Academic\Models\Student::where('user_id', $user->id)->first();
             if ($student) {
                 $updateData = [
                    'unit_id' => $unitId,
                    'full_name' => $user->name,
                 ];
                 if (!$student->academic_year_id && $activeYear) {
                     $updateData['academic_year_id'] = $activeYear->id;
                 }
                 $student->update($updateData);
             } else {
                 \App\Modules\Academic\Models\Student::create([
                    'user_id' => $user->id,
                    'unit_id' => $unitId,
                    'academic_year_id' => $activeYear?->id,
                    'full_name' => $user->name,
                    'gender' => 'L',
                ]);
             }
        }
    }

    /**
     * Reset user password (Admin action)
     * Supports two modes:
     * 1. Generate random password and send via email
     * 2. Set manual password (for "gaptek" users)
     */
    public function resetPassword(Request $request, User $user)
    {
        // Prevent resetting super admin password
        if ($user->hasRole('super_admin_yayasan')) {
            return redirect()->back()->with('error', 'Tidak bisa reset password Super Admin.');
        }

        $currentUser = auth()->user();
        $isGlobalAdmin = $this->isGlobalAdminUser($currentUser);

        if (!$isGlobalAdmin) {
            $activeUnitId = (int) session('active_unit_id');
            if (!$this->userBelongsToUnit($user, $activeUnitId)) {
                abort(403, 'Akses Ditolak: Anda tidak dapat mereset password pengguna dari unit lain.');
            }
        }

        $request->validate([
            'reset_mode' => 'required|in:email,manual',
            'password' => 'required_if:reset_mode,manual|nullable|min:8|confirmed',
        ]);

        if ($request->reset_mode === 'email') {
            // Generate random password
            $randomPassword = \Illuminate\Support\Str::random(10);
            $user->update(['password' => Hash::make($randomPassword)]);

            // Send email with new password
            try {
                \Illuminate\Support\Facades\Mail::raw(
                    "Halo {$user->name},\n\n" .
                    "Password akun Namira School Foundation Anda telah di-reset oleh Administrator.\n\n" .
                    "Password baru Anda: {$randomPassword}\n\n" .
                    "Silakan login dan segera ubah password Anda.\n\n" .
                    "Salam,\nNamira School Foundation",
                    function ($message) use ($user) {
                        $message->to($user->email)
                                ->subject('Password Baru - Namira School Foundation');
                    }
                );
                return redirect()->back()->with('success', "Password berhasil di-reset dan dikirim ke email {$user->email}.");
            } catch (\Exception $e) {
                return redirect()->back()->with('error', 'Password berhasil di-reset tapi gagal mengirim email: ' . $e->getMessage());
            }
        } else {
            // Manual password set
            $user->update(['password' => Hash::make($request->password)]);
            return redirect()->back()->with('success', "Password {$user->name} berhasil diubah. Silakan beritahu user secara langsung.");
        }
    }
}
