<?php

namespace App\Http\Controllers\Api\Traits;

use App\Modules\Yayasan\Models\Unit;
use Illuminate\Http\Request;

trait HasUnitScope
{
    private function resolveUnitId(Request $request): ?int
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $hasGlobalRole = $user->hasGlobalRole();

        $headerUnit = $request->header('X-Active-Unit');
        if ($headerUnit !== null && $headerUnit !== '') {
            $requestedUnitId = (int) $headerUnit;
            if ($requestedUnitId <= 0 || ! $user->canAccessUnit($requestedUnitId)) {
                abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk mengakses unit ini.');
            }

            return $requestedUnitId;
        }

        $sessionUnit = session('active_unit_id');
        if ($sessionUnit) {
            $sessionUnitId = (int) $sessionUnit;
            if ($hasGlobalRole || $user->canAccessUnit($sessionUnitId)) {
                return $sessionUnitId;
            }
        }

        if ($hasGlobalRole) {
            $firstUnit = Unit::first();
            return $firstUnit?->id;
        }

        $firstTeamId = \DB::table('model_has_roles')
            ->where('model_id', $user->id)
            ->where('model_type', get_class($user))
            ->whereNotNull('team_id')
            ->value('team_id');

        if ($firstTeamId) {
            return (int) $firstTeamId;
        }

        $fallbackUnit = $user->getUnitsAttribute()->first();
        return $fallbackUnit ? (int) $fallbackUnit->id : null;
    }
}
