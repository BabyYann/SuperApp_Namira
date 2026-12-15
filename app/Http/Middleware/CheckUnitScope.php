<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;

class CheckUnitScope
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();

            $hasGlobalRole = $user->hasGlobalRole();

            $userTeamIds = \DB::table('model_has_roles')
                ->where('model_id', $user->id)
                ->where('model_type', get_class($user))
                ->whereNotNull('team_id')
                ->distinct()
                ->pluck('team_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();

            $activeUnitId = Session::get('active_unit_id');
            $activeUnitId = $activeUnitId !== null ? (int) $activeUnitId : null;

            $needsInit = $activeUnitId === null
                || (!$hasGlobalRole && !empty($userTeamIds) && !in_array($activeUnitId, $userTeamIds, true))
                || (!$hasGlobalRole && empty($userTeamIds) && !$user->canAccessUnit($activeUnitId));

            if ($needsInit) {
                if ($hasGlobalRole) {
                    // Start with first unit if available for data viewing context
                    $firstUnit = \App\Modules\Yayasan\Models\Unit::orderBy('id')->first();
                    $activeUnitId = $firstUnit ? (int) $firstUnit->id : null;
                } elseif (!empty($userTeamIds)) {
                    // Prefer the user's primary administrative unit (teacher/staff/student profile) when multi-unit
                    $primaryUnitId = \DB::table('teachers')->where('user_id', $user->id)->value('unit_id')
                        ?? \DB::table('staff')->where('user_id', $user->id)->value('unit_id')
                        ?? \DB::table('students')->where('user_id', $user->id)->value('unit_id');
                    $primaryUnitId = $primaryUnitId !== null ? (int) $primaryUnitId : null;

                    $activeUnitId = ($primaryUnitId !== null && in_array($primaryUnitId, $userTeamIds, true))
                        ? $primaryUnitId
                        : $userTeamIds[0];
                } else {
                    $fallbackUnit = $user->getUnitsAttribute()->first();
                    $activeUnitId = $fallbackUnit ? (int) $fallbackUnit->id : null;
                }

                Session::put('active_unit_id', $activeUnitId);
            }

            // Apply Spatie Team Scope ONLY for non-global roles
            if ($hasGlobalRole) {
                setPermissionsTeamId(null);
            } elseif ($activeUnitId !== null) {
                setPermissionsTeamId($activeUnitId);
            }

            // Ensure Spatie does not reuse stale relation cache across switched units
            $user->unsetRelation('roles');
            $user->unsetRelation('permissions');
        }

        return $next($request);
    }
}
