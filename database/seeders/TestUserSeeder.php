<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TestUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run()
    {
        $user = \App\Models\User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')]
        );
    
        \App\Models\Wallet::firstOrCreate([
            'user_id' => $user->id,
            'currency' => 'NGN'
        ], [
            'balance' => 100000.00
        ]);
    }
    
}
