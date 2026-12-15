<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    /**
     * Creates the first administrator with a random password, shown once.
     */
    public function run(): void
    {
        $email = config('app.admin_email');

        if (User::where('email', $email)->exists()) {
            $this->command->info("Admin {$email} already exists. Nothing was changed.");

            return;
        }

        $password = Str::password(16, symbols: false);

        User::create([
            'full_name' => 'Admin',
            'email' => $email,
            'password' => $password, // hashed by the model
            'status' => 'active',
            'role' => 'admin',
        ]);

        $this->command->info("Admin created: {$email}");
        $this->command->warn("Password: {$password}");
        $this->command->warn('It is not shown again. Sign in and change it.');
    }
}
