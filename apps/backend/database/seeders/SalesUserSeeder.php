<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeds the synthetic sales user used by the demo inbox (STORY-024).
 *
 * The password comes from DEMO_SALES_PASSWORD. The fallback is an obviously
 * local-only demo value, not a production credential; staging/production
 * deployments must supply their own value through the secret manager.
 */
class SalesUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = (string) config('sales.demo_user.email');
        $password = (string) config('sales.demo_user.password');

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => (string) config('sales.demo_user.name'),
            'role' => 'sales',
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        if (! $user->exists || ! Hash::check($password, (string) $user->password)) {
            $user->password = Hash::make($password);
        }

        $user->save();
    }
}
