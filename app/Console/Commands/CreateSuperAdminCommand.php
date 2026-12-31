<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateSuperAdminCommand extends Command
{
    protected $signature = 'taploop:create-admin
                            {--name= : Admin display name (or set ADMIN_NAME)}
                            {--email= : Admin email address (or set ADMIN_EMAIL)}';

    protected $description = 'Create or update a Super Admin account using env vars or hidden interactive prompt (never hardcodes passwords)';

    public function handle(): int
    {
        $name = (string) ($this->option('name') ?: env('ADMIN_NAME') ?: $this->ask('Admin name', 'Platform Admin'));
        $email = strtolower(trim((string) ($this->option('email') ?: env('ADMIN_EMAIL') ?: $this->ask('Admin email'))));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Please provide a valid email address.');
            return self::FAILURE;
        }

        $password = (string) (env('ADMIN_PASSWORD') ?: '');
        if ($password === '') {
            if (!$this->input->isInteractive()) {
                $this->error('Set ADMIN_PASSWORD in environment when running non-interactively.');
                return self::FAILURE;
            }
            $password = (string) $this->secret('Admin password (min 12 characters)');
            $confirm = (string) $this->secret('Confirm admin password');
            if ($password !== $confirm) {
                $this->error('Passwords do not match.');
                return self::FAILURE;
            }
        }

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');
            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'role' => User::ROLE_SUPER_ADMIN,
                'status' => 'ACTIVE',
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]
        );

        $this->info("Super Admin ready: {$user->email} (id={$user->id})");
        return self::SUCCESS;
    }
}
