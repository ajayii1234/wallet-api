<?php


namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Transaction;
use App\Models\Wallet;
use App\Models\IdempotencyKey;
use App\Http\Requests\StoreTransactionRequest;



class TransactionController extends Controller
{
    public function store(StoreTransactionRequest $req)
    {
        $key = $req->input('idempotency_key');

        // If idempotency key has stored response, return it (middleware should have done it)
        $idem = IdempotencyKey::firstWhere('key', $key);
        if ($idem && $idem->response_body) {
            return response()->json($idem->response_body, 200);
        }

        // Use DB::transaction to ensure atomic update
        return DB::transaction(function() use ($req, $key) {
            $wallet = Wallet::lockForUpdate()->findOrFail($req->wallet_id);

            $amount = round($req->amount, 2);
            if ($req->type === 'debit' && $wallet->balance - $amount < 0) {
                return response()->json(['message' => 'Insufficient funds'], 422);
            }

            // Update balance
            $wallet->balance = $req->type === 'credit'
                ? $wallet->balance + $amount
                : $wallet->balance - $amount;

            $wallet->save();

            $tx = Transaction::create([
                'wallet_id' => $wallet->id,
                'type' => $req->type,
                'amount' => $amount,
                'reference' => $req->reference
            ]);

            $response = [
                'transaction' => $tx->toArray(),
                'wallet' => ['id' => $wallet->id, 'balance' => $wallet->balance]
            ];

            // Store response for idempotency
            IdempotencyKey::updateOrCreate(
                ['key' => $key],
                ['response_body' => $response, 'request_hash' => hash('sha256', json_encode($req->except('idempotency_key')))]
            );

            return response()->json($response, 201);
        });
    }

    public function index(Request $req)
    {
        $perPage = (int) $req->get('per_page', 10);
        $q = $req->get('q');
        $type = $req->get('type');
        $from = $req->get('from');
        $to = $req->get('to');

        $query = Transaction::query()->orderBy('created_at', 'desc');

        if ($q) $query->where('reference','like',"%{$q}%");
        if ($type) $query->where('type', $type);
        if ($from) $query->whereDate('created_at', '>=', $from);
        if ($to) $query->whereDate('created_at', '<=', $to);

        $paginated = $query->paginate($perPage)->appends($req->query());

        // summary totals (in/out) for the filtered set
        $total_in = (clone $query)->where('type','credit')->sum('amount');
        $total_out = (clone $query)->where('type','debit')->sum('amount');

        return response()->json([
            'data' => $paginated->items(),
            'meta' => [
                'total' => $paginated->total(),
                'page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage()
            ],
            'summary' => [
                'total_in' => (float) number_format($total_in, 2, '.', ''),
                'total_out' => (float) number_format($total_out, 2, '.', '')
            ]
        ]);
    }
}
