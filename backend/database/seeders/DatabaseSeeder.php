<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
        ['email' => 'johnnyboy@gmail.com'],
        [
            'name' => 'Johnny Boy',
            'password' => Hash::make('password123'),
            'role' => 'customer',   // match your real column and value
        ]
    );

    }
}
