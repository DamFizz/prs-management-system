<?php

namespace App\Services;

use App\Models\AttendanceLocation;
use App\Models\PaymentCategory;
use App\Models\PaymentSubmission;
use App\Models\Program;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deleting in PRS is permanent: the row and everything that only exists because of it (records,
 * receipts, links, logins) are removed for good. Nothing is kept in a recycle bin.
 *
 * Shared history that belongs to something else stays, minus the deleted item: a past attendance
 * session keeps its records when its location is deleted, and the audit log keeps its lines.
 */
class DataEraser
{
    public function deleteUser(User $user): void
    {
        DB::transaction(function () use ($user) {
            $receipts = PaymentSubmission::where('user_id', $user->id)->whereNotNull('receipt_file_id')->pluck('receipt_file_id');

            DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->webAuthnCredentials()->delete();
            $user->roles()->detach();
            $user->permissions()->detach();

            // Attendance records, payments, Telegram, push subscriptions, duty lists and
            // checkouts are removed by their foreign keys (cascade on delete).
            $user->delete();

            $this->deleteFiles($receipts->all());
        });
    }

    public function deleteCategory(PaymentCategory $category): void
    {
        DB::transaction(function () use ($category) {
            $files = PaymentSubmission::where('category_id', $category->id)->whereNotNull('receipt_file_id')->pluck('receipt_file_id')->all();

            if ($category->qr_file_id) {
                $files[] = $category->qr_file_id;
            }

            DB::table('payment_checkouts')->where('category_id', $category->id)->delete();
            PaymentSubmission::where('category_id', $category->id)->delete();
            $category->delete(); // its payment list goes with it (cascade)

            $this->deleteFiles($files);
        });
    }

    /**
     * One payment submission and its receipt. Its online checkout (if any) stays, unlinked.
     */
    public function deleteSubmission(PaymentSubmission $submission): void
    {
        DB::transaction(function () use ($submission) {
            $file = $submission->receipt_file_id;
            $submission->delete();
            $this->deleteFiles([$file]);
        });
    }

    public function deleteLocation(AttendanceLocation $location): void
    {
        $location->delete(); // past sessions keep their records, without a location
    }

    public function deleteProgram(Program $program): void
    {
        $program->delete(); // its activities go with it (cascade)
    }

    /**
     * @param  list<int|string>  $ids
     */
    private function deleteFiles(array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids) {
            StoredFile::whereIn('id', $ids)->delete();
        }
    }
}
