<?php

namespace Tests\Feature;

use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\StoredFile;
use App\Models\User;
use Database\Seeders\InitialAccountsSeeder;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MemberDeleteTest extends TestCase
{
    public function test_admin_deletes_an_account_but_history_is_kept(): void
    {
        $admin = $this->makeUser('admin');
        $facilitator = $this->makeUser('facilitator', [], ['email' => 'ali@example.com']);
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 1, 'data' => base64_encode('x')]);
        $category = PaymentCategory::create(['name' => 'Fee', 'amount' => 10, 'is_active' => true, 'qr_file_id' => $qr->id]);
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);

        $this->actingAs($admin)->delete(route('members.destroy', $facilitator))->assertRedirect(route('members.index'));

        $this->assertSoftDeleted('users', ['id' => $facilitator->id]);
        $this->assertSame(1, PaymentSubmission::count(), 'payment history must survive');
        $this->actingAs($admin)->get(route('finance.submissions.show', PaymentSubmission::first()))->assertOk();

        // Deleted person can no longer log in, but can register again with the same email.
        auth()->logout();
        $this->post(route('login'), ['email' => 'ali@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post(route('register'), [
            'name' => 'Ali Again', 'email' => 'ali@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_deleted_account_can_be_restored(): void
    {
        $admin = $this->makeUser('admin');
        $mt = $this->makeUser('mt', [], ['email' => 'aina@prs.local']);

        $this->actingAs($admin)->delete(route('members.destroy', $mt));
        $this->actingAs($admin)->get(route('members.index', ['status' => 'deleted']))->assertOk()->assertSee('aina@prs.local');

        $this->actingAs($admin)->post(route('members.restore', $mt->id))->assertRedirect(route('members.show', $mt));

        $mt->refresh();
        $this->assertFalse($mt->trashed());
        $this->assertSame('aina@prs.local', $mt->email);
        $this->assertTrue($mt->hasRole('mt'));
    }

    public function test_nobody_deletes_themselves_or_someone_ranked_above_them(): void
    {
        $admin = $this->makeUser('admin');
        $teacher = $this->makeUser('teacher');
        $mt = $this->makeUser('mt');
        $facilitator = $this->makeUser('facilitator');
        $other = $this->makeUser('facilitator');

        $this->actingAs($admin)->delete(route('members.destroy', $admin))->assertSessionHas('error');
        $this->actingAs($mt)->delete(route('members.destroy', $teacher))->assertForbidden();
        $this->actingAs($this->makeUser('facilitator'))->delete(route('members.destroy', $other))->assertForbidden();

        // Teachers and MT lead, so they can remove facilitator accounts.
        $this->actingAs($mt)->delete(route('members.destroy', $facilitator))->assertRedirect();

        $this->assertFalse($admin->fresh()->trashed());
        $this->assertFalse($teacher->fresh()->trashed());
        $this->assertNull(User::find($facilitator->id));
        $this->assertNotNull(User::find($other->id));
    }

    public function test_members_list_hides_edit_and_delete_for_higher_ranked_accounts(): void
    {
        $admin = $this->makeUser('admin');
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($admin)->get(route('members.index'))
            ->assertSee(route('members.edit', $facilitator))
            ->assertSee('title="Delete"', false);

        $this->actingAs($this->makeUser('mt'))->get(route('members.index'))
            ->assertOk()
            ->assertSee(route('members.edit', $facilitator))
            ->assertDontSee(route('members.edit', $admin));
    }

    public function test_admin_can_set_a_specific_password_that_must_be_changed(): void
    {
        $admin = $this->makeUser('admin');
        $teacher = $this->makeUser('teacher', [], ['name' => 'Cikgu Amzar', 'email' => 'amzar@example.com']);

        $this->actingAs($admin)->put(route('members.update', $teacher), [
            'name' => 'Cikgu Amzar', 'email' => 'amzar@example.com', 'role' => 'teacher', 'status' => 'active',
            'new_password' => 'amzar123', 'must_change_password' => '1',
        ])->assertRedirect(route('members.show', $teacher));

        auth()->logout();
        $this->post(route('login'), ['email' => 'amzar@example.com', 'password' => 'amzar123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
    }

    public function test_deleted_initial_accounts_are_not_recreated_on_the_next_deploy(): void
    {
        $this->seed(InitialAccountsSeeder::class);
        $admin = tap(User::role('admin')->firstOrFail())->update(['must_change_password' => false]);
        $afrina = User::where('email', 'afrina@prs.local')->firstOrFail();

        $this->actingAs($admin)->delete(route('members.destroy', $afrina));
        $this->seed(InitialAccountsSeeder::class); // runs again on every boot

        $this->assertFalse(User::where('email', 'afrina@prs.local')->exists());
    }
}
