<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with a local test user.
     * The password is generated on each run and printed once, never stored in code.
     */
    public function run(): void
    {
        $password = Str::password(16);

        User::updateOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Тестовый пользователь', 'password' => $password, 'email_verified_at' => now()],
        );

        $this->command?->warn("Пароль тестового пользователя test@example.com: {$password}");
    }
}
