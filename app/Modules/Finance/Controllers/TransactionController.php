<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Transaction;
use App\Modules\Finance\Models\StudentBill;
use App\Modules\Finance\Models\BillPayment;
use App\Modules\Finance\Models\FinanceAccount;
use App\Modules\Academic\Models\Student;
use App\Services\NotificationDispatcher;
use App\Helpers\WhatsAppHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan', 'admin_unit', 'kepala_sekolah', 'staff_admin_keuangan', 'finance'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki akses untuk melihat data transaksi.');
        }

        $user = auth()->user();
        $isGlobalAdmin = $user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'pembina_yayasan', 'pengawas_yayasan']);
        $unitId = $isGlobalAdmin ? ($request->unit_id ?: session('active_unit_id')) : session('active_unit_id');

        $query = Transaction::with(['student.classroom', 'student.unit', 'financeAccount']);
        
        if ($unitId) {
            $query->whereHas('student', function ($q) use ($unitId) {
                $q->where('unit_id', $unitId);
            });
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('transaction_code', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('student', function ($sq) use ($search) {
                      $sq->where('full_name', 'like', "%{$search}%")
                        ->orWhere('nis', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('transaction_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('transaction_date', '<=', $request->end_date);
        }

        $transactions = $query->latest('transaction_date')->paginate(20)->withQueryString();

        return Inertia::render('Finance/Transactions/Index', [
            'transactions' => $transactions,
            'filters' => $request->only(['search', 'payment_method', 'start_date', 'end_date', 'unit_id']),
            'units' => $isGlobalAdmin ? \App\Modules\Yayasan\Models\Unit::all() : [],
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'staff_admin_keuangan', 'finance'])) {
            abort(403, 'Akses Ditolak');
        }

        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'amount' => 'required|numeric|min:1000',
            'payment_method' => 'required|in:cash,transfer',
            'transaction_date' => 'required|date',
            'notes' => 'nullable|string|max:255',
            'bill_id' => 'nullable|exists:student_bills,id',
        ]);

        // Enforce unit isolation for non-global finance/admin roles
        if (!$user->hasAnyRole(['super_admin_yayasan', 'admin_yayasan'])) {
            $unitId = session('active_unit_id');
            $student = Student::find($validated['student_id']);
            if (!$unitId || !$student || (int) $student->unit_id !== (int) $unitId) {
                abort(403, 'Akses Ditolak: Siswa bukan berasal dari unit Anda.');
            }
        }

        DB::transaction(function () use ($validated) {
            $code = 'TRX/' . date('Y/m/') . strtoupper(Str::random(6));
            $trx = Transaction::create([
                'student_id' => $validated['student_id'],
                'user_id' => auth()->id(),
                'transaction_code' => $code,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'source' => 'manual_cashier',
                'notes' => $validated['notes'] ?? 'Pembayaran Manual',
                'transaction_date' => $validated['transaction_date'],
                'allocated_amount' => $validated['amount'],
            ]);

            if (!empty($validated['bill_id'])) {
                $bill = StudentBill::whereKey($validated['bill_id'])
                    ->where('student_id', $validated['student_id'])
                    ->lockForUpdate()
                    ->first();
                if ($bill) {
                    $remainingBefore = max(0, (float) $bill->final_amount - (float) $bill->paid_amount);
                    $allocatedToBill = min((float) $validated['amount'], $remainingBefore);
                    $newPaid = (float) $bill->paid_amount + (float) $validated['amount'];
                    $status = $newPaid >= (float) $bill->final_amount ? 'paid' : 'partial';
                    $bill->update([
                        'paid_amount' => min($newPaid, (float) $bill->final_amount),
                        'status' => $status,
                    ]);
                    if ($allocatedToBill > 0) {
                        $bill->transactions()->attach($trx->id, [
                            'amount' => $allocatedToBill,
                        ]);
                    }
                }
            }
        });

        return redirect()->back()->with('success', 'Transaksi pembayaran berhasil dicatat.');
    }

    public function import()
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'staff_admin_keuangan', 'finance'])) {
            abort(403, 'Akses Ditolak');
        }

        $accounts = FinanceAccount::where('is_active', true)->get();
        return Inertia::render('Finance/Transactions/Import', [
            'accounts' => $accounts
        ]);
    }

    public function processImport(Request $request)
    {
        if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan', 'admin_unit', 'staff_admin_keuangan', 'finance'])) {
            abort(403, 'Akses Ditolak');
        }

        Log::info('Starting Import Process', $request->all());
        
        $request->validate([
            'file' => 'required|file|max:2048', // Removed mimes strict check for debugging
            'finance_account_id' => 'required|exists:finance_accounts,id',
        ]);

        $file = $request->file('file');
        $financeAccountId = $request->finance_account_id;
        
        Log::info('File received', [
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'path' => $file->getPathname()
        ]);

        // Open file and strip BOM if present
        $content = file_get_contents($file->getPathname());
        if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
            $content = substr($content, 3);
            file_put_contents($file->getPathname(), $content); // Save stripped content
        }

        // Detect Delimiter (Probe)
        $candidates = [',', ';', "\t", '|'];
        $delimiter = ',';
        $maxCols = 0;

        foreach ($candidates as $cand) {
            $handle = fopen($file->getPathname(), 'r');
            $testRow = fgetcsv($handle, 0, $cand);
            fclose($handle);
            if ($testRow && count($testRow) > $maxCols) {
                $maxCols = count($testRow);
                $delimiter = $cand;
            }
        }
        Log::info("Import Detected Delimiter: '$delimiter'");

        $handle = fopen($file->getPathname(), 'r');
        set_time_limit(300);
        
        $processed = 0;
        $skippedDuplicate = 0;
        $skippedNoVA = 0;
        $failed = 0;

        DB::beginTransaction();
        try {
            $rowNum = 0;
            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNum++;
                // Skip empty rows
                if (!$row || (count($row) === 1 && is_null($row[0]))) continue;

                $description = implode(' ', $row);
                $vaNumber = null;
                $amount = 0;
                $student = null;

                // 1. Find VA
                if (preg_match('/(\d{8,20})/', $description, $matches)) {
                    $potentialVa = $matches[1];
                    
                    $studentQuery = Student::where('va_number', $potentialVa)->with('unit');
                    if (!auth()->user()->hasAnyRole(['super_admin_yayasan', 'admin_yayasan'])) {
                        $studentQuery->where('unit_id', session('active_unit_id'));
                    }
                    
                    $student = $studentQuery->first();
                    if ($student) {
                        $vaNumber = $potentialVa;
                    }
                }

                if (!$student) {
                    $skippedNoVA++;
                    continue; 
                }

                // 2. Find Amount (Flexible)
                foreach ($row as $col) {
                     // Cleanup formatting: 150.000,00 -> 150000.00
                     // Remove 'Rp', 'IDR', thousands dot
                     $clean = str_replace(['Rp', 'IDR', ' ', '.'], '', $col); 
                     $clean = str_replace(',', '.', $clean); // commas becomes decimal
                     
                     if (is_numeric($clean) && (float)$clean > 1000) {
                         $amount = (float)$clean;
                         break;
                     }
                }

                if ($amount <= 0) {
                    $skippedNoVA++; // Count as invalid format
                    continue;
                }

                // 3. Duplicate Check
                $isDuplicate = Transaction::where('student_id', $student->id)
                    ->where('amount', $amount)
                    ->where('transaction_date', '>=', now()->subDays(1)) // Check recent only? Or exact match?
                    ->where('source', 'import_batch')
                    ->exists();

                // Relaxed duplicate check: If same amount & student today, warn but maybe allow?
                // Strict check: if (exists) skip.
                // Re-using strictly strict check for now but with explicit counter
                 $isDuplicate = Transaction::where('student_id', $student->id)
                    ->where('amount', $amount)
                    ->where('notes', 'Import Logic: ' . substr($description, 0, 50))
                    ->exists();

                if ($isDuplicate) {
                    $skippedDuplicate++;
                    continue; 
                }

                $this->applyWaterfallPayment($student, $amount, $financeAccountId, $description);
                $processed++;

                // Broadcast Reverb Event & Dispatch Push/WA Notification
                try {
                    event(new \App\Events\PaymentTransactionRecorded(
                        $student->full_name ?? 'Siswa',
                        (float) $amount,
                        'Pembayaran SPP / Tanggungan',
                        (int) ($student->unit_id ?? 1),
                        now()->format('H:i:s')
                    ));

                    $student->loadMissing(['user', 'unit', 'classroom']);
                    $formattedAmount = 'Rp ' . number_format($amount, 0, ',', '.');
                    $dateFormatted = now()->translatedFormat('d F Y');

                    if ($student->user) {
                        NotificationDispatcher::sendToUser(
                            $student->user,
                            '✅ Pembayaran Berhasil Diterima',
                            "Pembayaran sebesar {$formattedAmount} telah berhasil diterima dan diproses pada {$dateFormatted}.",
                            'finance',
                            []
                        );
                    }

                    if (!empty($student->parent_phone)) {
                        $unitName = $student->unit->name ?? 'Namira School';
                        $message = "🧾 *Kuitansi Digital - Pembayaran Diterima*\n\n"
                            . "Yth. Orang Tua/Wali dari *{$student->full_name}* (Kelas: " . ($student->classroom->name ?? '-') . ").\n\n"
                            . "Terima kasih, pembayaran telah kami terima dengan rincian:\n"
                            . "• *Nominal*: {$formattedAmount}\n"
                            . "• *Tanggal*: {$dateFormatted}\n"
                            . "• *Metode*: Transfer / Virtual Account\n\n"
                            . "Pesan ini berfungsi sebagai bukti pembayaran resmi.\n\n"
                            . "Terima kasih.\n-- *{$unitName}*";

                        WhatsAppHelper::send($student->parent_phone, $message);
                    }
                } catch (\Throwable $e) {
                    Log::error("Transaction payment notification error for student {$student->id}: " . $e->getMessage());
                }
            }
            DB::commit();
            fclose($handle);
            
            $msg = "Import Selesai. Berhasil: $processed.";
            if ($skippedDuplicate > 0) $msg .= " (Duplikat: $skippedDuplicate).";
            if ($skippedNoVA > 0) $msg .= " (Format Salah/Tanpa VA: $skippedNoVA).";
            
            if ($processed == 0 && ($skippedDuplicate + $skippedNoVA) == 0) {
                 return back()->with('error', "Gagal membaca file. Pastikan format CSV benar.");
            }
            
            return redirect()->route('yayasan.finance.transactions.index')
                ->with('success', $msg);

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Import Fail: ' . $e->getMessage());
            
            return back()->with('error', 'Gagal memproses file: ' . $e->getMessage());
        }
    }

    private function applyWaterfallPayment($student, $totalAmount, $financeAccountId, $originalDesc)
    {
        // 1. Get Unpaid/Partial Bills ordered by Due Date (Oldest first)
        $bills = StudentBill::where('student_id', $student->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->orderBy('due_date', 'asc')
            ->get();

        $remainingAmount = $totalAmount;
        $allocatedamount = 0;

        // Create Transaction Header (initially with generic info)
        $transaction = Transaction::create([
            'student_id' => $student->id,
            'user_id' => Auth::id(), // Added user_id (Admin who imported)
            'finance_account_id' => $financeAccountId,
            'transaction_code' => 'TRX-' . time() . '-' . Str::random(4),
            'amount' => $totalAmount,
            'payment_method' => 'transfer', // Correct ENUM value (was 'bank_transfer')
            'source' => 'import_batch',
            'notes' => 'Import Logic: ' . substr($originalDesc, 0, 50),
            'transaction_date' => now(),
            'allocated_amount' => 0, // Update later
            'excess_amount' => 0, // Update later
        ]);

        foreach ($bills as $bill) {
            if ($remainingAmount <= 0) break;

            $amountOwed = $bill->final_amount - $bill->paid_amount;
            
            // Determine how much to pay for this specific bill
            $paymentForBill = min($remainingAmount, $amountOwed);
            
            if ($paymentForBill > 0) {
                // Create pivot record
                BillPayment::create([
                    'transaction_id' => $transaction->id,
                    'student_bill_id' => $bill->id,
                    'amount' => $paymentForBill,
                ]);

                // Update Bill
                $bill->paid_amount += $paymentForBill;
                if ($bill->paid_amount >= $bill->final_amount) {
                    $bill->status = 'paid';
                } else {
                    $bill->status = 'partial';
                }
                $bill->save();

                // Update counters
                $remainingAmount -= $paymentForBill;
                $allocatedamount += $paymentForBill;
            }
        }

        // Handle Excess (Deposit)
        $excessAmount = max(0, $remainingAmount);
        
        // Update Transaction with final distribution
        $transaction->update([
            'allocated_amount' => $allocatedamount,
            'excess_amount' => $excessAmount,
        ]);

        // Automated WhatsApp Notification via WAHA to parents for payment confirmation
        try {
            if ($student && !empty($student->parent_phone)) {
                $amountFormatted = number_format($totalAmount, 0, ',', '.');
                $dateFormatted = now()->translatedFormat('d F Y');
                $unitName = $student->unit->name ?? 'Namira School Foundation';
                $message = "Yth. Orang Tua/Wali dari *{$student->full_name}*.\n\nKami menginformasikan bahwa pembayaran sekolah sebesar *Rp {$amountFormatted}* telah kami terima dengan sukses pada tanggal *{$dateFormatted}*.\n\nTerima kasih.\n-- *{$unitName}*";

                \App\Helpers\WhatsAppHelper::send($student->parent_phone, $message);
            }
        } catch (\Exception $e) {
            Log::error("Failed to send automated WA payment notification: " . $e->getMessage());
        }

        // If there is excess, logically we should store it in student 'balance' or create a special 'Deposit' transaction
        // For now, it stays in 'excess_amount' of this transaction for record keeping.
        // TODO: Add 'balance' column to students table or 'wallets' table for using this excess later.
    }
}
