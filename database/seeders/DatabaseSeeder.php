<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Safe to run on every deploy: only creates what is missing and never overwrites
     * changes an admin made (passwords, role permissions, settings).
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            InitialAccountsSeeder::class,
            NotificationSettingsSeeder::class,
        ]);
    }
}
