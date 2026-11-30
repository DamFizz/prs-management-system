<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class DuplicateAndBulkTest extends TestCase
{
    public function test_the_same_person_cannot_register_twice_with_another_email(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'MUHAMMAD ARIF HAKIM BIN SALLEH', 'email' => 'arif.first@example.com']);

        foreach (['muhammad arif hakim bin salleh', 'Mohd Arif Hakim', 'Muhammad Arif Hakim B. Salleh'] as $name) {
            $this->post(route('register'), ['name' => $name, 'email' => 'adam'.random_int(1, 999999).'@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
                ->assertSessionHasErrors('name');
        }

        $this->assertSame(1, User::count());
        $error = session('errors')->first('name');
        $this->assertStringContainsString('ar***', $error);
        $this->assertStringNotContainsString('adam.first@', $error);
    }

    public function test_different_people_with_a_common_two_word_name_can_still_register(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'Muhammad Danish bin Ali']);

        $this->post(route('register'), ['name' => 'Muhammad Danish', 'email' => 'danish2@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, User::count());
    }

    public function test_a_deleted_duplicate_no_longer_blocks_registration(): void
    {
        $old = $this->makeUser('facilitator', [], ['name' => 'Siti Aminah binti Razak']);
        $this->actingAs($this->makeUser('admin'))->delete(route('members.destroy', $old));
        auth()->logout();

        $this->post(route('register'), ['name' => 'Siti Aminah binti Razak', 'email' => 'siti@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHasNoErrors();
    }

    public function test_admin_sees_existing_duplicates(): void
    {
        $this->makeUser('facilitator', [], ['name' => 'NUR IZZATI BINTI HASSAN']);
        $this->makeUser('facilitator', [], ['name' => 'Nur Izzati Hassan']);
        $this->makeUser('facilitator', [], ['name' => 'Ali Hassan']);
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->get(route('members.index'))->assertSee('registered more than once');
        $this->actingAs($admin)->get(route('members.duplicates'))->assertOk()->assertSee('2 accounts')->assertDontSee('Ali Hassan');
        $this->actingAs($this->makeUser('facilitator'))->get(route('members.duplicates'))->assertForbidden();
    }

    public function test_bulk_delete_and_staying_on_the_same_page(): void
    {
        $admin = $this->makeUser('admin');
        $a = $this->makeUser('facilitator');
        $b = $this->makeUser('facilitator');
        $teacher = $this->makeUser('teacher');
        $mt = $this->makeUser('mt');

        // Single delete returns to the same filtered page.
        $list = route('members.index', ['page' => 2, 'role' => 'facilitator']);
        $this->actingAs($admin)->from($list)->delete(route('members.destroy', $a))->assertRedirect($list);

        // Bulk: MT can remove facilitators but skips the teacher and themselves.
        $this->actingAs($mt)->from($list)->post(route('members.bulk-destroy'), ['ids' => [$b->id, $teacher->id, $mt->id]])
            ->assertRedirect($list)->assertSessionHas('success', '1 account(s) deleted. 2 skipped (your own account, a higher rank or the last admin).');

        $this->assertTrue($b->fresh()->trashed());
        $this->assertFalse($teacher->fresh()->trashed());
        $this->assertFalse($mt->fresh()->trashed());
        $this->actingAs($this->makeUser('facilitator'))->post(route('members.bulk-destroy'), ['ids' => [$teacher->id]])->assertForbidden();
    }
}
