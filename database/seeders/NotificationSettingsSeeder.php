<?php

namespace Database\Seeders;

use App\Models\NotificationSetting;
use Illuminate\Database\Seeder;

class NotificationSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (NotificationSetting::EVENTS as $event => $definition) {
            foreach (array_keys(NotificationSetting::CHANNELS) as $channel) {
                NotificationSetting::firstOrCreate(
                    ['event_key' => $event, 'channel' => $channel],
                    ['enabled' => in_array($channel, $definition['defaults'], true)],
                );
            }
        }

        NotificationSetting::flush();
    }
}
