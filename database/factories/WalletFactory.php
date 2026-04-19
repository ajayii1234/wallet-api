<?php

namespace Database\Factories;

use App\Models\Wallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class WalletFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Wallet::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            // If your Wallet belongsTo User, create one automatically
            'user_id' => User::factory(),
            'currency' => 'NGN',
            'balance' => $this->faker->randomFloat(2, 0, 200000), // override in tests when needed
        ];
    }
}
