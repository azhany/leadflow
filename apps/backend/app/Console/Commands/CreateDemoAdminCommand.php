<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateDemoAdminCommand extends Command
{
    protected $signature = 'demo:create-admin';

    protected $description = 'Create a separate sign-in for the synthetic business administrator';

    public function handle(): int
    {
        $email = $this->ask('Administrator email');
        $password = $this->secret('Administrator password', false);
        $validator = Validator::make(['email' => $email, 'password' => $password], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'max:72'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create([
            'email' => $email, 'password' => Hash::make($password),
            'name' => 'Demo Business Administrator', 'role' => 'admin',
        ]);
        $this->info('Demo administrator created.');

        return self::SUCCESS;
    }
}
