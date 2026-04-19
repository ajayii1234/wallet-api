<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\Wallet;
use App\Models\Transaction;
use App\Models\IdempotencyKey;

class TransactionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\TestUserSeeder::class);
    }

    public function test_creates_credit_and_updates_balance()
    {
        $wallet = Wallet::first();
        $payload = [
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => 500,
            'reference' => 'TX-TEST-1',
            'idempotency_key' => 'k1'
        ];

        $res = $this->postJson('/api/transactions', $payload);
        $res->assertStatus(201);
        $this->assertDatabaseHas('transactions', ['reference' => 'TX-TEST-1']);
        $wallet->refresh();
        $this->assertEquals(100500.00, (float)$wallet->balance);
    }

    public function test_prevents_overdraft_on_debit()
    {
        $wallet = Wallet::first();
        $payload = [
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 1000000.00,
            'reference' => 'TX-OVER',
            'idempotency_key' => 'k2'
        ];
        $res = $this->postJson('/api/transactions', $payload);
        $res->assertStatus(422);
    }

    public function test_repeating_idempotency_key_returns_same_result()
    {
        $wallet = Wallet::first();
        $payload = [
            'wallet_id' => $wallet->id,
            'type' => 'debit',
            'amount' => 1000,
            'reference' => 'TX-IDEMP-1',
            'idempotency_key' => 'idem-123'
        ];
        $first = $this->postJson('/api/transactions', $payload);
        $first->assertStatus(201);
        $second = $this->postJson('/api/transactions', $payload);
        $second->assertStatus(200); // middleware might return 200 with stored response
        $this->assertEquals($first->json('transaction.reference'), $second->json('transaction.reference'));
    }

    public function test_get_filters_by_type_and_date_range_and_q()
    {
        Transaction::factory()->create([
            'wallet_id' => Wallet::first()->id,
            'type' => 'credit',
            'amount' => 100,
            'reference' => 'REF-AAA',
            'created_at' => now()->subDays(2)
        ]);

        $res = $this->getJson('/api/transactions?type=credit&q=REF&from='.now()->subDays(3)->toDateString().'&to='.now()->toDateString());
        $res->assertStatus(200);
        $this->assertCount(1, $res->json('data'));
    }
}
