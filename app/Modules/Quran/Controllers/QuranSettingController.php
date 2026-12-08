<?php

namespace App\Modules\Quran\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Quran\Models\QuranSetting;
use App\Modules\Quran\Services\QuranAccessService;
use App\Modules\Quran\Services\QuranSetupService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class QuranSettingController extends Controller
{
    public function __construct(
        private QuranAccessService $access,
        private QuranSetupService $setup
    ) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $unit = $this->access->resolveUnit($request, $user);
        if (!$this->access->canManage($user, $unit->id)) {
            abort(403, 'Hanya Koordinator Al-Qur\'an / Admin yang dapat membuka pengaturan rapor.');
        }

        $this->setup->ensureUnitDefaults($unit);

        $setting = QuranSetting::where('unit_id', $unit->id)->firstOrFail();
        $isGlobalAdmin = $this->access->isGlobalAdmin($user);

        return Inertia::render('Quran/Settings', [
            'unit' => $unit->only(['id', 'name', 'code']),
            'eligibleUnits' => $isGlobalAdmin ? $this->access->getEligibleUnits()->map->only(['id', 'name', 'code']) : [],
            'canManage' => true,
            'isGlobalAdmin' => $isGlobalAdmin,
            'setting' => $setting,
            'unitLogoUrl' => $this->setup->resolveUnitLogoUrl($unit),
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();
        $unit = $this->access->resolveUnit($request, $user);
        if (!$this->access->canManage($user, $unit->id)) {
            abort(403);
        }

        $this->setup->ensureUnitDefaults($unit);
        $setting = QuranSetting::where('unit_id', $unit->id)->firstOrFail();

        $validated = $request->validate([
            'school_name' => 'required|string|max:255',
            'school_address' => 'nullable|string|max:255',
            'city_name' => 'nullable|string|max:100',
            'kepala_sekolah' => 'nullable|string|max:255',
            'kepala_tpq' => 'nullable|string|max:255',
            'kepala_tpq_title' => 'nullable|string|max:255',
            'lock_input_nilai' => 'boolean',
            'lock_cetak_rapor' => 'boolean',
            'allow_teacher_promote' => 'boolean',
            'allow_teacher_self_plotting' => 'boolean',
            'report_date' => 'nullable|date',
            'ttd_kepala_tpq_file' => 'nullable|image|max:2048',
            'ttd_kepala_sekolah_file' => 'nullable|image|max:2048',
            'remove_ttd_kepala_tpq' => 'nullable|boolean',
            'remove_ttd_kepala_sekolah' => 'nullable|boolean',
            'ttd_tpq_width' => 'nullable|integer|min:40|max:360',
            'ttd_tpq_offset_x' => 'nullable|integer|min:-120|max:120',
            'ttd_tpq_offset_y' => 'nullable|integer|min:-120|max:120',
            'ttd_kepsek_width' => 'nullable|integer|min:40|max:360',
            'ttd_kepsek_offset_x' => 'nullable|integer|min:-120|max:120',
            'ttd_kepsek_offset_y' => 'nullable|integer|min:-120|max:120',
        ]);

        $ttdTpq = $setting->ttd_kepala_tpq;
        if (!empty($validated['remove_ttd_kepala_tpq'])) {
            if ($ttdTpq && !str_starts_with($ttdTpq, 'data:')) {
                Storage::disk('public')->delete($ttdTpq);
            }
            $ttdTpq = null;
        }
        if ($request->hasFile('ttd_kepala_tpq_file')) {
            if ($ttdTpq && !str_starts_with($ttdTpq, 'data:')) {
                Storage::disk('public')->delete($ttdTpq);
            }
            $ttdTpq = $this->storeTrimmedSignature($request->file('ttd_kepala_tpq_file'));
        }

        $ttdKepsek = $setting->ttd_kepala_sekolah;
        if (!empty($validated['remove_ttd_kepala_sekolah'])) {
            if ($ttdKepsek && !str_starts_with($ttdKepsek, 'data:')) {
                Storage::disk('public')->delete($ttdKepsek);
            }
            $ttdKepsek = null;
        }
        if ($request->hasFile('ttd_kepala_sekolah_file')) {
            if ($ttdKepsek && !str_starts_with($ttdKepsek, 'data:')) {
                Storage::disk('public')->delete($ttdKepsek);
            }
            $ttdKepsek = $this->storeTrimmedSignature($request->file('ttd_kepala_sekolah_file'));
        }

        $setting->update([
            'school_name' => $validated['school_name'],
            'school_address' => $validated['school_address'] ?? null,
            'city_name' => $validated['city_name'] ?? 'Kraksaan',
            'kepala_sekolah' => $validated['kepala_sekolah'] ?? null,
            'kepala_tpq' => $validated['kepala_tpq'] ?? null,
            'kepala_tpq_title' => $validated['kepala_tpq_title'] ?? ('Kepala TPQ Ummi ' . $unit->name),
            'ttd_kepala_tpq' => $ttdTpq,
            'ttd_kepala_sekolah' => $ttdKepsek,
            'ttd_config' => [
                'tpq_width' => (int) ($validated['ttd_tpq_width'] ?? 130),
                'tpq_offset_x' => (int) ($validated['ttd_tpq_offset_x'] ?? 0),
                'tpq_offset_y' => (int) ($validated['ttd_tpq_offset_y'] ?? 0),
                'kepsek_width' => (int) ($validated['ttd_kepsek_width'] ?? 130),
                'kepsek_offset_x' => (int) ($validated['ttd_kepsek_offset_x'] ?? 0),
                'kepsek_offset_y' => (int) ($validated['ttd_kepsek_offset_y'] ?? 0),
            ],
            'lock_input_nilai' => (bool) ($validated['lock_input_nilai'] ?? false),
            'lock_cetak_rapor' => (bool) ($validated['lock_cetak_rapor'] ?? false),
            'allow_teacher_promote' => (bool) ($validated['allow_teacher_promote'] ?? true),
            'allow_teacher_self_plotting' => (bool) ($validated['allow_teacher_self_plotting'] ?? true),
            'report_date' => $validated['report_date'] ?? null,
        ]);

        return back()->with('success', 'Pengaturan rapor Program Al-Qur\'an berhasil disimpan.');
    }

    /**
     * Store uploaded signature and auto-trim excessive transparent padding (e.g. remove.bg exports)
     * so width sizing works accurately and signatures are never tiny on preview or print.
     */
    private function storeTrimmedSignature(UploadedFile $file): string
    {
        $mime = strtolower((string) $file->getMimeType());
        if (!function_exists('imagecreatetruecolor') || !in_array($mime, ['image/png', 'image/webp'], true)) {
            return $file->store('quran/signatures', 'public');
        }

        $src = $mime === 'image/webp' && function_exists('imagecreatefromwebp')
            ? @imagecreatefromwebp($file->getRealPath())
            : @imagecreatefrompng($file->getRealPath());

        if (!$src) {
            return $file->store('quran/signatures', 'public');
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $alpha = (imagecolorat($src, $x, $y) & 0x7F000000) >> 24;
                if ($alpha < 120) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        // Only crop if valid ink pixels were found and there is meaningful empty transparent border
        if ($maxX < $minX || $maxY < $minY) {
            imagedestroy($src);

            return $file->store('quran/signatures', 'public');
        }

        $pad = 6;
        $cropX = max(0, $minX - $pad);
        $cropY = max(0, $minY - $pad);
        $cropW = min($w - $cropX, ($maxX - $minX + 1) + ($pad * 2));
        $cropH = min($h - $cropY, ($maxY - $minY + 1) + ($pad * 2));

        if ($cropW >= $w - 4 && $cropH >= $h - 4) {
            imagedestroy($src);

            return $file->store('quran/signatures', 'public');
        }

        $dst = imagecreatetruecolor($cropW, $cropH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);
        imagecopy($dst, $src, 0, 0, $cropX, $cropY, $cropW, $cropH);

        ob_start();
        imagepng($dst, null, 6);
        $pngBytes = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        if (!$pngBytes) {
            return $file->store('quran/signatures', 'public');
        }

        $path = 'quran/signatures/' . Str::random(40) . '.png';
        Storage::disk('public')->put($path, $pngBytes);

        return $path;
    }
}
