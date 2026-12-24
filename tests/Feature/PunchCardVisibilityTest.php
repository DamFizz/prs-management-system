<?php

namespace Tests\Feature;

use Tests\TestCase;

class PunchCardVisibilityTest extends TestCase
{
    public function test_punch_card_is_hidden_everywhere_until_activated(): void
    {
        $facilitator = $this->makeUser('facilitator');
        $teacher = $this->makeUser('teacher');

        $this->actingAs($facilitator)->get(route('dashboard'))->assertOk()
            ->assertDontSee('Punch Card')
            ->assertDontSee('Punch card inactive')
            ->assertDontSee(route('attendance.index'));
        $this->actingAs($facilitator)->get(route('attendance.index'))->assertRedirect(route('dashboard'));

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk()
            ->assertDontSee('Punch card inactive')
            ->assertDontSee('not yet');
    }

    public function test_punch_card_appears_once_a_session_is_active(): void
    {
        $teacher = $this->makeUser('teacher');
        $this->activeSession($teacher);
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($facilitator)->get(route('dashboard'))->assertOk()
            ->assertSee('Punch Card')
            ->assertSee('Clock in');
        $this->actingAs($facilitator)->get(route('attendance.index'))->assertOk();

        $this->actingAs($teacher)->get(route('dashboard'))->assertOk()
            ->assertSee('On since')
            ->assertSee(route('attendance.monitor'));
    }
}
