<?php

namespace App\Modules\Sarpar\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sarpar\Models\Category;
use App\Modules\Sarpar\Models\Inventory;
use App\Modules\Sarpar\Models\Room;
use App\Modules\Sarpar\Services\InventoryCodeGenerator;
use App\Modules\Sarpar\Exports\InventoryExport;
use App\Modules\Yayasan\Models\Unit;
use App\Modules\Academic\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class InventoryController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $canManage = $user && $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan', 'admin_unit', 'koordinator_sarpar', 'kepala_sekolah']);
        $isGlobalAdmin = $user && $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan', 'staff_yayasan']);
        $unitId = $isGlobalAdmin ? (request('unit_id') ?: session('active_unit_id')) : (session('active_unit_id') ?: ($user?->unit_id ?: $user?->teacher_profile?->unit_id));
        if (!$unitId && $isGlobalAdmin) {
            $unitId = Unit::first()?->id;
        }

        $inventories = Inventory::with(['category', 'room', 'classroom'])
            ->where('unit_id', $unitId)
            ->when(request('search'), function ($q, $search) {
                $q->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                          ->orWhere('code', 'like', "%{$search}%")
                          ->orWhere('brand', 'like', "%{$search}%");
                });
            })
            ->when(request('category_id'), fn($q, $catId) => $q->where('category_id', $catId))
            ->when(request('funding_source'), fn($q, $source) => $q->where('funding_source', $source))
            ->when(request('item_type'), fn($q, $type) => $q->where('item_type', $type))
            ->when(request('status'), fn($q, $status) => $q->where('status', $status))
            ->when(request('condition'), fn($q, $condition) => $q->where('condition', $condition))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $categories = Category::orderBy('name')->get();
        $rooms = Room::where('unit_id', $unitId)->orderBy('name')->get();
        $classrooms = Classroom::where('unit_id', $unitId)->orderBy('name')->get();
        $units = Unit::orderBy('name')->get();

        return Inertia::render('Sarpar/Inventories/Index', [
            'inventories' => $inventories,
            'categories' => $categories,
            'rooms' => $rooms,
            'classrooms' => $classrooms,
            'units' => $units,
            'canManage' => $canManage,
            'filters' => request()->only(['search', 'category_id', 'funding_source', 'item_type', 'status', 'condition']),
        ]);
    }

    public function export()
    {
        $unitId = session('active_unit_id') ?: (auth()->user()->unit_id ?: auth()->user()->teacher_profile?->unit_id);
        $filters = request()->only(['category_id', 'funding_source', 'item_type', 'status', 'condition']);
        $format = request('format', 'csv');
        
        $exporter = new InventoryExport($unitId, $filters);
        
        if ($format === 'pdf') {
            $data = $exporter->export();
            return $this->generatePdf($data);
        }
        
        $csv = $exporter->toCsv();
        $filename = 'inventaris_' . date('Y-m-d_His') . '.csv';
        
        return response($csv)
            ->header('Content-Type', 'text/csv; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    private function generatePdf($data)
    {
        $html = '<!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Laporan Inventaris</title>
            <style>
                body { font-family: Arial, sans-serif; font-size: 10px; }
                h1 { text-align: center; color: #0d9488; margin-bottom: 5px; }
                .date { text-align: center; color: #666; margin-bottom: 20px; }
                table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                th { background: #0d9488; color: white; padding: 8px; text-align: left; border: 1px solid #0d9488; }
                td { padding: 6px 8px; border: 1px solid #ddd; }
                tr:nth-child(even) { background: #f9f9f9; }
                .footer { text-align: center; margin-top: 20px; font-size: 9px; color: #999; }
            </style>
        </head>
        <body>
            <h1>Laporan Data Inventaris</h1>
            <p class="date">Tanggal: ' . date('d F Y H:i') . '</p>
            <table>
                <tr>';
        
        foreach ($data['headers'] as $header) {
            $html .= '<th>' . htmlspecialchars($header) . '</th>';
        }
        $html .= '</tr>';
        
        foreach ($data['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $i => $cell) {
                // Format currency for price columns
                if ($i == 9 || $i == 10) {
                    $cell = 'Rp ' . number_format((float)$cell, 0, ',', '.');
                }
                $html .= '<td>' . htmlspecialchars($cell) . '</td>';
            }
            $html .= '</tr>';
        }
        
        $html .= '</table>
            <p class="footer">Total: ' . $data['count'] . ' item | Dicetak dari Namira App</p>
        </body>
        </html>';
        
        $filename = 'inventaris_' . date('Y-m-d_His') . '.html';
        
        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    public function show(Inventory $inventory)
    {
        $unitId = session('active_unit_id') ?: (auth()->user()->unit_id ?: auth()->user()->teacher_profile?->unit_id);
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            if ($unitId && $inventory->unit_id !== $unitId) {
                abort(403, 'Akses Ditolak: Unit tidak sesuai.');
            }
        }

        $inventory->load([
            'category', 
            'room', 
            'classroom',
            'maintenanceLogs.reporter', 
            'maintenanceLogs.handler', 
            'loans.borrower',
            'usageLogs.user'
        ]);

        $user = auth()->user();
        $canManage = $user && $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan', 'admin_unit', 'koordinator_sarpar', 'kepala_sekolah']);

        return Inertia::render('Sarpar/Inventories/Show', [
            'inventory' => $inventory,
            'canManage' => $canManage,
        ]);
    }

    public function store(Request $request)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan', 'admin_unit', 'koordinator_sarpar', 'kepala_sekolah'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk mengelola inventaris.');
        }

        $isMultiMode = $request->input('distribution_mode') === 'multi';

        $validated = $request->validate([
            'category_id' => 'required|exists:sarpar_categories,id',
            'room_id' => 'nullable|exists:sarpar_rooms,id',
            'classroom_id' => 'nullable|exists:classrooms,id',
            'funding_source' => 'required|in:BOS,YYS',
            'item_type' => 'required|in:asset,consumable',
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'year_acquired' => 'required|integer|min:2000|max:' . (date('Y') + 1),
            'quantity' => $isMultiMode ? 'nullable|integer|min:1' : 'required|integer|min:1',
            'min_stock' => 'nullable|integer|min:0',
            'unit_price' => 'nullable|integer|min:0',
            'condition' => 'required|in:baik,rusak_ringan,rusak_berat',
            'photo' => [
                'required',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->hasFile('photo')) {
                        $file = $request->file('photo');
                        $ext = strtolower($file->getClientOriginalExtension());
                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                            $fail('Format foto harus berupa JPG, PNG, atau WEBP.');
                        }
                        if ($file->getSize() > 10 * 1024 * 1024) {
                            $fail('Ukuran foto maksimal 10MB.');
                        }
                    } elseif (is_string($value)) {
                        if (!str_starts_with($value, 'data:image/')) {
                            $fail('Format foto tidak valid.');
                        }
                    } else {
                        $fail('Foto barang wajib dilampirkan.');
                    }
                }
            ],
            'notes' => 'nullable|string|max:1000',
            'distribution_mode' => 'nullable|in:single,multi',
            'allocations' => 'nullable',
        ]);

        $unitId = session('active_unit_id') ?: (auth()->user()->unit_id ?: auth()->user()->teacher_profile?->unit_id);

        // Parse allocations if in multi-room distribution mode
        $allocations = [];
        if ($isMultiMode) {
            $rawAlloc = $request->input('allocations');
            if (is_string($rawAlloc)) {
                $rawAlloc = json_decode($rawAlloc, true);
            }
            if (is_array($rawAlloc)) {
                foreach ($rawAlloc as $alloc) {
                    $target = $alloc['target'] ?? '';
                    $qty = (int) ($alloc['quantity'] ?? 1);
                    if ($qty < 1) continue;

                    $cId = null;
                    $rId = null;

                    if (!empty($alloc['classroom_id'])) {
                        $cId = (int) $alloc['classroom_id'];
                    } elseif (!empty($alloc['room_id'])) {
                        $rId = (int) $alloc['room_id'];
                    } elseif (is_string($target) && str_starts_with($target, 'classroom:')) {
                        $cId = (int) substr($target, 10);
                    } elseif (is_string($target) && str_starts_with($target, 'room:')) {
                        $rId = (int) substr($target, 5);
                    }

                    if ($cId || $rId) {
                        $allocations[] = [
                            'classroom_id' => $cId,
                            'room_id' => $rId,
                            'quantity' => $qty,
                        ];
                    }
                }
            }

            if (empty($allocations)) {
                return redirect()->back()->withErrors([
                    'allocations' => 'Tentukan minimal satu ruangan atau kelas untuk distribusi barang.'
                ]);
            }
        }

        // Determine unitId and validate access
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            if (!$isMultiMode) {
                if (!empty($validated['room_id'])) {
                    $room = Room::findOrFail($validated['room_id']);
                    if ($unitId && $room->unit_id !== $unitId) {
                        abort(403, 'Akses Ditolak: Ruangan tidak sesuai dengan unit Anda.');
                    }
                }
                if (!empty($validated['classroom_id'])) {
                    $classroom = Classroom::findOrFail($validated['classroom_id']);
                    if ($unitId && $classroom->unit_id !== $unitId) {
                        abort(403, 'Akses Ditolak: Kelas tidak sesuai dengan unit Anda.');
                    }
                }
            } else {
                foreach ($allocations as $al) {
                    if (!empty($al['room_id'])) {
                        $r = Room::findOrFail($al['room_id']);
                        if ($unitId && $r->unit_id !== $unitId) {
                            abort(403, 'Akses Ditolak: Ruangan tidak sesuai dengan unit Anda.');
                        }
                    }
                    if (!empty($al['classroom_id'])) {
                        $c = Classroom::findOrFail($al['classroom_id']);
                        if ($unitId && $c->unit_id !== $unitId) {
                            abort(403, 'Akses Ditolak: Kelas tidak sesuai dengan unit Anda.');
                        }
                    }
                }
            }
        } else {
            if (!$unitId) {
                if ($isMultiMode && !empty($allocations)) {
                    $first = $allocations[0];
                    if (!empty($first['room_id'])) {
                        $unitId = Room::find($first['room_id'])?->unit_id;
                    } elseif (!empty($first['classroom_id'])) {
                        $unitId = Classroom::find($first['classroom_id'])?->unit_id;
                    }
                } else {
                    if (!empty($validated['room_id'])) {
                        $room = Room::findOrFail($validated['room_id']);
                        $unitId = $room->unit_id;
                    } elseif (!empty($validated['classroom_id'])) {
                        $classroom = Classroom::findOrFail($validated['classroom_id']);
                        $unitId = $classroom->unit_id;
                    }
                }
                if (!$unitId) {
                    $unitId = Unit::first()?->id;
                }
            }
        }

        $unit = Unit::findOrFail($unitId);

        try {
            $category = Category::findOrFail($validated['category_id']);
            
            // Handle photo upload (supports uploaded file and compressed Base64, shared across batch records)
            $photoPath = null;
            if ($request->hasFile('photo')) {
                $photoPath = $request->file('photo')->store('sarpar/inventories', 'public');
            } elseif ($request->photo && is_string($request->photo) && str_starts_with($request->photo, 'data:image')) {
                $image = $request->photo;
                $image = preg_replace('/^data:image\/\w+;base64,/', '', $image);
                $image = str_replace(' ', '+', $image);
                $imageName = 'inv_' . uniqid() . '_' . time() . '.jpg';
                if (!file_exists(storage_path('app/public/sarpar/inventories'))) {
                    mkdir(storage_path('app/public/sarpar/inventories'), 0777, true);
                }
                Storage::disk('public')->put('sarpar/inventories/' . $imageName, base64_decode($image));
                $photoPath = 'sarpar/inventories/' . $imageName;
            }

            $createdCodes = [];

            DB::transaction(function () use ($isMultiMode, $allocations, $validated, $unit, $category, $photoPath, $unitId, &$createdCodes) {
                if (!$isMultiMode) {
                    // Single location mode
                    $code = InventoryCodeGenerator::generate(
                        $unit,
                        $category,
                        $validated['funding_source'],
                        $validated['year_acquired']
                    );

                    Inventory::create([
                        ...$validated,
                        'unit_id' => $unitId,
                        'code' => $code,
                        'status' => 'tersedia',
                        'photo' => $photoPath,
                    ]);

                    $createdCodes[] = $code;
                } else {
                    // Multi-room batch distribution mode
                    foreach ($allocations as $alloc) {
                        $classroomId = $alloc['classroom_id'];
                        $roomId = $alloc['room_id'];
                        $qty = $alloc['quantity'];

                        if ($validated['item_type'] === 'asset') {
                            // Fixed asset: each physical unit gets its own unique record & QR code
                            for ($i = 0; $i < $qty; $i++) {
                                $code = InventoryCodeGenerator::generate(
                                    $unit,
                                    $category,
                                    $validated['funding_source'],
                                    $validated['year_acquired']
                                );

                                Inventory::create([
                                    'unit_id' => $unitId,
                                    'category_id' => $validated['category_id'],
                                    'room_id' => $roomId,
                                    'classroom_id' => $classroomId,
                                    'funding_source' => $validated['funding_source'],
                                    'item_type' => 'asset',
                                    'code' => $code,
                                    'name' => $validated['name'],
                                    'brand' => $validated['brand'] ?? null,
                                    'model' => $validated['model'] ?? null,
                                    'year_acquired' => $validated['year_acquired'],
                                    'quantity' => 1,
                                    'unit_price' => $validated['unit_price'] ?? null,
                                    'condition' => $validated['condition'],
                                    'status' => 'tersedia',
                                    'photo' => $photoPath,
                                    'notes' => $validated['notes'] ?? null,
                                ]);

                                $createdCodes[] = $code;
                            }
                        } else {
                            // Consumable item: 1 record per location with allocated quantity
                            $code = InventoryCodeGenerator::generate(
                                $unit,
                                $category,
                                $validated['funding_source'],
                                $validated['year_acquired']
                            );

                            Inventory::create([
                                'unit_id' => $unitId,
                                'category_id' => $validated['category_id'],
                                'room_id' => $roomId,
                                'classroom_id' => $classroomId,
                                'funding_source' => $validated['funding_source'],
                                'item_type' => 'consumable',
                                'code' => $code,
                                'name' => $validated['name'],
                                'brand' => $validated['brand'] ?? null,
                                'model' => $validated['model'] ?? null,
                                'year_acquired' => $validated['year_acquired'],
                                'quantity' => $qty,
                                'min_stock' => $validated['min_stock'] ?? null,
                                'unit_price' => $validated['unit_price'] ?? null,
                                'condition' => $validated['condition'],
                                'status' => 'tersedia',
                                'photo' => $photoPath,
                                'notes' => $validated['notes'] ?? null,
                            ]);

                            $createdCodes[] = $code;
                        }
                    }
                }
            });

            if (count($createdCodes) === 1) {
                return redirect()->back()->with('success', 'Inventaris berhasil ditambahkan dengan kode: ' . $createdCodes[0]);
            } else {
                $locationCount = count($allocations);
                $totalUnits = count($createdCodes);
                $firstCode = $createdCodes[0];
                $lastCode = end($createdCodes);
                return redirect()->back()->with('success', "Berhasil mendistribusikan {$totalUnits} unit barang ke {$locationCount} ruangan berbeda (Kode: {$firstCode} s/d {$lastCode})");
            }
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menambah inventaris: ' . $e->getMessage());
        }
    }

    public function update(Request $request, Inventory $inventory)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan', 'admin_unit', 'koordinator_sarpar', 'kepala_sekolah'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk mengelola inventaris.');
        }

        $unitId = session('active_unit_id') ?: (auth()->user()->unit_id ?: auth()->user()->teacher_profile?->unit_id);
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            if ($unitId && $inventory->unit_id !== $unitId) {
                abort(403, 'Akses Ditolak: Unit tidak sesuai.');
            }
        } else {
            $unitId = $inventory->unit_id;
        }

        $validated = $request->validate([
            'category_id' => 'required|exists:sarpar_categories,id',
            'room_id' => 'nullable|exists:sarpar_rooms,id',
            'classroom_id' => 'nullable|exists:classrooms,id',
            'name' => 'required|string|max:255',
            'brand' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'quantity' => 'required|integer|min:1',
            'min_stock' => 'nullable|integer|min:0',
            'unit_price' => 'nullable|integer|min:0',
            'condition' => 'required|in:baik,rusak_ringan,rusak_berat',
            'status' => 'required|in:tersedia,dipinjam,diperbaiki,dihapus',
            'photo' => [
                'nullable',
                function ($attribute, $value, $fail) use ($request) {
                    if (!$value) return;
                    if ($request->hasFile('photo')) {
                        $file = $request->file('photo');
                        $ext = strtolower($file->getClientOriginalExtension());
                        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                            $fail('Format foto harus berupa JPG, PNG, atau WEBP.');
                        }
                        if ($file->getSize() > 10 * 1024 * 1024) {
                            $fail('Ukuran foto maksimal 10MB.');
                        }
                    } elseif (is_string($value) && str_starts_with($value, 'data:image/')) {
                        // valid base64
                    }
                }
            ],
            'notes' => 'nullable|string|max:1000',
        ]);

        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            if (!empty($validated['room_id'])) {
                $room = Room::findOrFail($validated['room_id']);
                if ($unitId && $room->unit_id !== $unitId) {
                    abort(403, 'Akses Ditolak: Ruangan tidak sesuai dengan unit Anda.');
                }
            }
            if (!empty($validated['classroom_id'])) {
                $classroom = Classroom::findOrFail($validated['classroom_id']);
                if ($unitId && $classroom->unit_id !== $unitId) {
                    abort(403, 'Akses Ditolak: Kelas tidak sesuai dengan unit Anda.');
                }
            }
        }

        try {
            // Handle photo upload (supports uploaded file and compressed Base64)
            if ($request->hasFile('photo')) {
                if ($inventory->photo && Storage::disk('public')->exists($inventory->photo)) {
                    Storage::disk('public')->delete($inventory->photo);
                }
                $validated['photo'] = $request->file('photo')->store('sarpar/inventories', 'public');
            } elseif ($request->photo && is_string($request->photo) && str_starts_with($request->photo, 'data:image')) {
                if ($inventory->photo && Storage::disk('public')->exists($inventory->photo)) {
                    Storage::disk('public')->delete($inventory->photo);
                }
                $image = $request->photo;
                $image = preg_replace('/^data:image\/\w+;base64,/', '', $image);
                $image = str_replace(' ', '+', $image);
                $imageName = 'inv_' . uniqid() . '_' . time() . '.jpg';
                if (!file_exists(storage_path('app/public/sarpar/inventories'))) {
                    mkdir(storage_path('app/public/sarpar/inventories'), 0777, true);
                }
                Storage::disk('public')->put('sarpar/inventories/' . $imageName, base64_decode($image));
                $validated['photo'] = 'sarpar/inventories/' . $imageName;
            } else {
                unset($validated['photo']);
            }

            $inventory->update($validated);
            return redirect()->back()->with('success', 'Inventaris berhasil diperbarui.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal memperbarui inventaris.');
        }
    }

    public function destroy(Inventory $inventory)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan', 'admin_unit', 'koordinator_sarpar', 'kepala_sekolah'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki wewenang untuk mengelola inventaris.');
        }

        $unitId = session('active_unit_id') ?: (auth()->user()->unit_id ?: auth()->user()->teacher_profile?->unit_id);
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'staff_yayasan'])) {
            if ($unitId && $inventory->unit_id !== $unitId) {
                abort(403, 'Akses Ditolak: Unit tidak sesuai.');
            }
        }

        // Check for active loans
        if ($inventory->loans()->where('status', 'borrowed')->exists()) {
            return redirect()->back()->with('error', 'Tidak dapat menghapus inventaris yang sedang dipinjam.');
        }

        try {
            if ($inventory->photo) {
                \Storage::disk('public')->delete($inventory->photo);
            }
            $inventory->delete();
            return redirect()->back()->with('success', 'Inventaris dihapus.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus inventaris.');
        }
    }
}

