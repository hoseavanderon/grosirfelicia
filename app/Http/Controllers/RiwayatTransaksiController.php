<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FormatsTransactions;
use App\Models\Employee;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RiwayatTransaksiController extends Controller
{
    use FormatsTransactions;

    public function index(Request $request)
    {
        $employees = Employee::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('pages.transaksi.index', [
            'employees' => $employees,
            'initialTransactions' => $this->transactionListPayload($request),
        ]);
    }

    public function list(Request $request)
    {
        return response()->json($this->transactionListPayload($request));
    }

    protected function transactionListPayload(Request $request): array
    {
        $query = Transaction::query()
            ->with([
                'customer',
                'createdByEmployee',
                'deliveredByEmployee',
                'detailTransactions.detailProduct' => function ($query) {
                    $query->withTrashed()->with([
                        'product' => function ($productQuery) {
                            $productQuery->withTrashed();
                        },
                    ]);
                },
            ])
            ->where('user_id', Auth::id());

        if ($request->filled('from') && $request->filled('to')) {
            $from = $request->date('from');
            $to = $request->date('to');

            if ($from->gt($to)) {
                [$from, $to] = [$to, $from];
            }

            $query
                ->whereDate('created_at', '>=', $from)
                ->whereDate('created_at', '<=', $to);
        } else {
            // Default / copy: semua tanggal yang belum disetor ke bos
            $query->whereIn('metode_pembayaran', ['belum_bayar', 'cash', 'tf']);
        }

        $transactions = $query
            ->orderBy('created_at')
            ->get()
            ->map(fn (Transaction $transaction) => $this->formatTransaction($transaction))
            ->values();

        return [
            'transactions' => $transactions,
            'total_amount' => $transactions->sum('amount'),
            'transaction_count' => $transactions->count(),
        ];
    }

    public function updatePayment(Request $request, int $id)
    {
        $validated = $request->validate([
            'metode_pembayaran' => ['required', 'in:belum_bayar,cash,tf'],
        ]);

        $transaction = Transaction::query()
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        if ($transaction->metode_pembayaran === 'setor_bos') {
            return response()->json([
                'message' => 'Transaksi yang sudah disetor tidak dapat diubah.',
            ], 422);
        }

        $transaction->update([
            'metode_pembayaran' => $validated['metode_pembayaran'],
        ]);

        return response()->json([
            'success' => true,
            'transaction' => $this->formatPaymentPayload($transaction),
        ]);
    }

    public function updateCreatedBy(Request $request, int $id)
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer'],
        ]);

        $employee = Employee::query()
            ->whereKey($validated['employee_id'])
            ->where('is_active', true)
            ->first();

        if (! $employee) {
            return response()->json([
                'message' => 'Pegawai tidak ditemukan atau sudah tidak aktif.',
            ], 422);
        }

        $transaction = Transaction::query()
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        $transaction->update([
            'created_by_employee_id' => $employee->id,
        ]);

        return response()->json([
            'success' => true,
            'created_by_employee_id' => $employee->id,
            'created_by_employee_name' => $employee->name,
        ]);
    }

    public function updateDeliveredBy(Request $request, int $id)
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer'],
        ]);

        $transaction = Transaction::query()
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        if ($validated['employee_id'] === null) {
            $transaction->update([
                'delivered_by_employee_id' => null,
            ]);

            return response()->json([
                'success' => true,
                'delivered_by_employee_id' => null,
                'delivered_by_employee_name' => null,
            ]);
        }

        $employee = Employee::query()
            ->whereKey($validated['employee_id'])
            ->where('is_active', true)
            ->first();

        if (! $employee) {
            return response()->json([
                'message' => 'Pegawai tidak ditemukan atau sudah tidak aktif.',
            ], 422);
        }

        $transaction->update([
            'delivered_by_employee_id' => $employee->id,
        ]);

        return response()->json([
            'success' => true,
            'delivered_by_employee_id' => $employee->id,
            'delivered_by_employee_name' => $employee->name,
        ]);
    }

    public function depositByDate(Request $request)
    {
        $validated = $request->validate([
            'date' => ['required', 'date'],
        ]);

        $date = $request->date('date');

        $transactionIds = Transaction::query()
            ->where('user_id', Auth::id())
            ->whereDate('created_at', $date)
            ->whereIn('metode_pembayaran', ['cash', 'tf'])
            ->pluck('id');

        if ($transactionIds->isEmpty()) {
            return response()->json([
                'success' => true,
                'updated_count' => 0,
                'transactions' => [],
            ]);
        }

        Transaction::query()
            ->whereIn('id', $transactionIds)
            ->update(['metode_pembayaran' => 'setor_bos']);

        $updated = Transaction::query()
            ->whereIn('id', $transactionIds)
            ->get();

        return response()->json([
            'success' => true,
            'updated_count' => $updated->count(),
            'transactions' => $updated
                ->map(fn (Transaction $transaction) => [
                    'id' => $transaction->id,
                    ...$this->formatPaymentPayload($transaction),
                ])
                ->values(),
        ]);
    }
}
