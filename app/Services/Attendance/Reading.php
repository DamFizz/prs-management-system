<?php

namespace App\Services\Attendance;

use Illuminate\Support\Carbon;

/**
 * One GPS reading sent by a facilitator's phone.
 */
final readonly class Reading
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public float $accuracy,
        public ?Carbon $recordedAt = null,
        public bool $queued = false,
    ) {}

    /**
     * @param  array{latitude: float|string, longitude: float|string, accuracy: float|string, recorded_at?: int|string|null, queued?: bool|null}  $data
     */
    public static function fromArray(array $data): self
    {
        $recordedAt = isset($data['recorded_at']) && is_numeric($data['recorded_at'])
            ? Carbon::createFromTimestampMs((int) $data['recorded_at'])->setTimezone(config('app.timezone'))
            : null;

        return new self((float) $data['latitude'], (float) $data['longitude'], (float) $data['accuracy'], $recordedAt, (bool) ($data['queued'] ?? false));
    }
}
