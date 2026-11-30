<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (! \is_string($email) || $email === '' || ! \is_string($password) || $password === '') {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD before seeding the administrator.');
        }

        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->role !== User::ROLE_ADMIN) {
                throw new RuntimeException('The configured administrator email already belongs to a non-admin user.');
            }

            if (! $user->is_active) {
                $user->forceFill(['is_active' => true])->save();
            }

            return;
        }

        User::query()->create([
            'name' => config('admin.name'),
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make($password),
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }
}
