<?php

namespace Tests\Feature;

use App\Support\Duration;
use App\Support\PersonName;
use Tests\TestCase;

/** The small helpers that turn raw values into words people read on the pages. */
class WordingHelpersTest extends TestCase
{
    public function test_minutes_are_written_the_way_people_say_them(): void
    {
        $this->assertSame('45 min', Duration::minutes(45));
        $this->assertSame('2 h 29 min', Duration::minutes(149));
        $this->assertStringContainsString('25 days', Duration::minutes(36245));
    }

    public function test_short_names_skip_the_common_first_names(): void
    {
        $this->assertSame('Arif', PersonName::short('MUHAMMAD ARIF HAKIM BIN MOHD SALLEH'));
        $this->assertSame('Cikgu Aminah', PersonName::short('Cikgu Aminah'));
        $this->assertSame('Ali', PersonName::short('Ali Hassan'));
        $this->assertSame('AH', PersonName::initials('Ali Hassan'));
    }
}
