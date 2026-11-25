<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Money;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

#[Signature('admin:create {email : The admin email address} {--name=Admin : The admin display name} {--password= : The admin password (prompted if omitted)} {--credits=100 : Starting credit balance in USD}')]
#[Description('Create or promote an admin user')]
class CreateAdminCommand extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) $this->option('name');
        $password = $this->option('password') ?: $this->secret('Password');
        $credits = (string) $this->option('credits');

        if (! is_string($password) || $password === '') {
            $this->error('A password is required.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
            'password' => $password,
            'credits' => $credits,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'credits' => ['required', 'numeric', 'min:0'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'credit_balance' => Money::of($credits),
                'is_admin' => true,
            ]);

            $this->info("Admin user [{$user->email}] created.");

            return self::SUCCESS;
        }

        $user->forceFill([
            'name' => $name,
            'password' => Hash::make($password),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'is_admin' => true,
        ])->save();

        $this->info("Existing user [{$user->email}] promoted to admin.");

        return self::SUCCESS;
    }
}
