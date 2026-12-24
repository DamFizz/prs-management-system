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
    public function test_deleting_an_account_erases_it_and_its_data_for_good(): void
    {
        $admin = $this->makeUser('admin');
        $facilitator = $this->makeUser('facilitator', [], ['email' => 'ali@example.com']);
        $qr = StoredFile::create(['original_name' => 'qr.png', 'mime' => 'image/png', 'size' => 1, 'data' => base64_encode('x')]);
        $category = PaymentCategory::create(['name' => 'Fee', 'amount' => 10, 'is_active' => true, 'qr_file_id' => $qr->id]);
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);

        $this->actingAs($admin)->delete(route('members.destroy', $facilitator))->assertRedirect(route('members.index'));

        $this->assertDatabaseMissing('users', ['id' => $facilitator->id]);
        $this->assertSame(0, PaymentSubmission::count(), 'their payments are erased too');
        $this->assertSame(1, StoredFile::count(), 'their receipt is erased; the category QR stays');
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $facilitator->id]);

        // Deleted person can no longer log in, but can register again with the same email.
        auth()->logout();
        $this->post(route('login'), ['email' => 'ali@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post(route('register'), [
            'name' => 'Ali Again', 'email' => 'ali@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_deleting_a_payment_category_erases_its_payments_and_receipts(): void
    {
        $category = PaymentCategory::create(['name' => 'Baju', 'amount' => 35, 'is_active' => true]);
        $facilitator = $this->makeUser('facilitator');
        $this->actingAs($facilitator)->post(route('payments.submit', $category), ['receipt' => UploadedFile::fake()->image('r.jpg')]);
        $this->assertSame(1, PaymentSubmission::count());

        $this->actingAs($this->makeUser('teacher'))->delete(route('finance.categories.destroy', $category))
            ->assertRedirect(route('finance.categories.index'));

        $this->assertDatabaseMissing('payment_categories', ['id' => $category->id]);
        $this->assertSame(0, PaymentSubmission::count());
        $this->assertSame(0, StoredFile::count());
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

        $this->assertNotNull($admin->fresh());
        $this->assertNotNull($teacher->fresh());
        $this->assertNull(User::find($facilitator->id));
        $this->assertNotNull(User::find($other->id));
    }

    public function test_members_list_hides_edit_and_delete_for_higher_ranked_accounts(): void
    {
        $admin = $this->makeUser('admin');
        $facilitator = $this->makeUser('facilitator');

        $this->actingAs($admin)->get(route('members.index'))
            ->assertSee(route('members.edit', $facilitator))
            ->assertSee('Tick '.$facilitator->name)
            ->assertDontSee('Tick '.$admin->name);
        $this->actingAs($admin)->get(route('members.show', $facilitator))->assertSee('Delete account');

        $this->actingAs($this->makeUser('mt'))->get(route('members.index'))
            ->assertOk()
            ->assertSee(route('members.edit', $facilitator))
            ->assertDontSee(route('members.edit', $admin))
            ->assertDontSee('Tick '.$admin->name);
    }

    public function test_admin_can_set_a_specific_password_that_must_be_changed(): void
    {
        $admin = $this->makeUser('admin');
        $teacher = $this->makeUser('teacher', [], ['name' => 'Cikgu Kamal', 'email' => 'kamal@example.com']);

        $this->actingAs($admin)->put(route('members.update', $teacher), [
            'name' => 'Cikgu Kamal', 'email' => 'kamal@example.com', 'role' => 'teacher', 'status' => 'active',
            'new_password' => 'kamal123', 'must_change_password' => '1',
        ])->assertRedirect(route('members.show', $teacher));

        auth()->logout();
        $this->post(route('login'), ['email' => 'kamal@example.com', 'password' => 'kamal123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
    }

    public function test_deleted_initial_accounts_are_not_recreated_on_the_next_deploy(): void
    {
        $this->seed(InitialAccountsSeeder::class);
        $admin = tap(User::role('admin')->firstOrFail())->update(['must_change_password' => false]);
        $sarah = User::where('email', 'sarah@prs.local')->firstOrFail();

        $this->actingAs($admin)->delete(route('members.destroy', $sarah));
        $this->seed(InitialAccountsSeeder::class); // runs again on every boot

        $this->assertFalse(User::where('email', 'sarah@prs.local')->exists());
    }
}
