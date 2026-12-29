<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(ApiProviderSeeder::class);

        $adminEmail = (string) config('yunchosint.seed_admin_email', 'admin@yunchosint.test');
        $configuredPassword = config('yunchosint.seed_admin_password');

        if (! app()->environment('local', 'testing')) {
            if (! is_string($configuredPassword) || strlen($configuredPassword) < 12) {
                return;
            }
            $adminPassword = $configuredPassword;
        } else {
            $adminPassword = is_string($configuredPassword) && $configuredPassword !== ''
                ? $configuredPassword
                : 'password';
        }

        $admin = User::firstOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Analista yunchosint',
                'password' => Hash::make($adminPassword),
                'email_verified_at' => now(),
            ]
        );

        $admin->ensureWorkspace();
    }
}
