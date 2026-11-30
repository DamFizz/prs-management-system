<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the admin, the three teachers and the seven MT members if they don't exist yet.
 *
 * Passwords: the admin uses ADMIN_PASSWORD. Everyone else gets SEED_DEFAULT_PASSWORD when it is set
 * (local development only) or an unguessable random password otherwise — the admin then uses
 * "Reset password" in User Management to give each person a temporary password. Every seeded
 * account must change its password at first login.
 */
class InitialAccountsSeeder extends Seeder
{
    /** @var list<array{name: string, slug: string, role: string, finance?: bool}> */
    public const ACCOUNTS = [
        ['name' => 'Cikgu Kamal', 'slug' => 'kamal', 'role' => Access::TEACHER],
        ['name' => 'Cikgu Nadia', 'slug' => 'nadia', 'role' => Access::TEACHER],
        ['name' => 'Cikgu Liyana', 'slug' => 'liyana', 'role' => Access::TEACHER],
        ['name' => 'Sarah', 'slug' => 'sarah', 'role' => Access::MT, 'finance' => true],
        ['name' => 'Hana', 'slug' => 'hana', 'role' => Access::MT],
        ['name' => 'Irfan', 'slug' => 'irfan', 'role' => Access::MT],
        ['name' => 'Iqbal', 'slug' => 'iqbal', 'role' => Access::MT, 'finance' => true],
        ['name' => 'Azri', 'slug' => 'azri', 'role' => Access::MT, 'finance' => true],
        ['name' => 'Alya', 'slug' => 'alya', 'role' => Access::MT],
        ['name' => 'Firdaus', 'slug' => 'firdaus', 'role' => Access::MT],
    ];

    /** Once the starting accounts exist, they are never re-created (so deleting one is permanent). */
    public const DONE_FLAG = 'seed.initial_accounts_done';

    public function run(): void
    {
        if (Setting::get(self::DONE_FLAG)) {
            return;
        }

        $this->createAccounts();
        Setting::put(self::DONE_FLAG, '1');
    }

    private function createAccounts(): void
    {
        $domain = (string) env('SEED_EMAIL_DOMAIN', 'prs.local');
        $sharedPassword = env('SEED_DEFAULT_PASSWORD');

        $adminEmail = strtolower((string) env('ADMIN_EMAIL', 'admin@'.$domain));

        if (! User::where('email', $adminEmail)->exists()) {
            $adminPassword = env('ADMIN_PASSWORD') ?: $sharedPassword ?: Str::password(20);

            $admin = User::create([
                'name' => (string) env('ADMIN_NAME', 'PRS Admin'),
                'email' => $adminEmail,
                'password' => $adminPassword,
                'status' => User::STATUS_ACTIVE,
                'must_change_password' => ! env('ADMIN_PASSWORD'),
            ]);
            $admin->assignRole(Access::ADMIN);

            if (! env('ADMIN_PASSWORD') && ! $sharedPassword) {
                $this->command?->warn("Admin {$adminEmail} created with temporary password: {$adminPassword}");
            }
        }

        foreach (self::ACCOUNTS as $account) {
            $email = $account['slug'].'@'.$domain;

            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = User::create([
                'name' => $account['name'],
                'email' => $email,
                'password' => $sharedPassword ?: Str::password(32),
                'status' => User::STATUS_ACTIVE,
                'must_change_password' => true,
            ]);
            $user->assignRole($account['role']);

            if ($account['finance'] ?? false) {
                $user->givePermissionTo(Access::FINANCE_TEAM);
            }
        }
    }
}
