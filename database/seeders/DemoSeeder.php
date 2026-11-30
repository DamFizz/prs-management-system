<?php

namespace Database\Seeders;

use App\Models\AttendanceLocation;
use App\Models\PaymentCategory;
use App\Models\Program;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Seeder;

/**
 * Sample data for trying the system locally. Never run this in production.
 * php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_DEFAULT_PASSWORD', 'password');

        foreach (['Ali Hassan', 'Siti Aminah', 'Daniel Lim', 'Nur Iman'] as $i => $name) {
            $user = User::firstOrCreate(
                ['email' => 'facilitator'.($i + 1).'@prs.local'],
                ['name' => $name, 'password' => $password, 'status' => User::STATUS_ACTIVE],
            );
            $user->syncRoles([Access::FACILITATOR]);
        }

        AttendanceLocation::firstOrCreate(['name' => 'Dewan Utama'], [
            'latitude' => 3.1390, 'longitude' => 101.6869, 'radius_m' => 60, 'max_accuracy_m' => 50,
        ]);

        $program = Program::firstOrCreate(['title' => 'Minggu Orientasi Pelajar Baharu'], [
            'description' => 'Orientation week for new students.',
            'start_date' => today(), 'end_date' => today()->addDays(2),
            'venue' => 'Dewan Utama', 'status' => Program::PUBLISHED,
        ]);

        if ($program->activities()->doesntExist()) {
            $slots = [
                ['08:00', '08:30', 'Pendaftaran & taklimat', 'Urusetia'],
                ['08:30', '10:00', 'Ice breaking', 'Fasilitator'],
                ['10:00', '10:30', 'Rehat', null],
                ['10:30', '12:30', 'Ceramah pengenalan kolej', 'Cikgu Kamal'],
                ['14:00', '16:00', 'Aktiviti berkumpulan', 'MT'],
            ];

            foreach ([0, 1] as $day) {
                foreach ($slots as $order => [$start, $end, $name, $pic]) {
                    $program->activities()->create([
                        'date' => today()->addDays($day), 'start_time' => $start, 'end_time' => $end,
                        'name' => $name, 'person_in_charge' => $pic, 'venue' => 'Dewan Utama', 'sort_order' => $order,
                    ]);
                }
            }
        }

        PaymentCategory::firstOrCreate(['name' => 'Yuran Orientasi'], ['amount' => 50, 'description' => 'Orientation fee', 'is_active' => true]);
        PaymentCategory::firstOrCreate(['name' => 'Baju T PRS'], ['amount' => 35, 'description' => 'T-shirt payment', 'is_active' => true]);
    }
}
