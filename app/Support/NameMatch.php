<?php

namespace App\Support;

use App\Models\PaymentRosterEntry;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Deciding when two names belong to the same person — used to stop people registering the same
 * person twice and to find accounts that already were.
 */
final class NameMatch
{
    /**
     * Same name, ignoring case, punctuation, "bin / binti" and MOHD/MUHAMAD-style spellings.
     * A shorter name that is the start of a longer one counts too ("Muhammad Iqbal Hafiz" vs
     * "Muhammad Arif Hakim bin Salleh") — but only from three words up, because two-word names
     * like "Muhammad Danish" are shared by different people.
     */
    public static function same(string $a, string $b): bool
    {
        $x = PaymentRosterEntry::matchWords(PaymentRosterEntry::keyFor($a));
        $y = PaymentRosterEntry::matchWords(PaymentRosterEntry::keyFor($b));

        if ($x === [] || $y === []) {
            return false;
        }

        if ($x === $y) {
            return true;
        }

        [$short, $long] = count($x) <= count($y) ? [$x, $y] : [$y, $x];

        return count($short) >= 3 && array_slice($long, 0, count($short)) === $short;
    }

    /**
     * An existing account (not deleted) with the same name, if any.
     */
    public static function existingAccount(string $name, ?int $ignoreId = null): ?User
    {
        return User::query()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'name', 'email', 'status', 'created_at'])
            ->first(fn (User $u) => self::same($name, $u->name));
    }

    /**
     * Groups of accounts that look like the same person registered more than once.
     *
     * @return Collection<int, Collection<int, User>>
     */
    public static function duplicateGroups(): Collection
    {
        $users = User::query()->orderBy('created_at')->get();
        $seen = [];
        $groups = collect();

        foreach ($users as $i => $user) {
            if (isset($seen[$user->id])) {
                continue;
            }

            $group = $users->slice($i + 1)->filter(fn (User $other) => ! isset($seen[$other->id]) && self::same($user->name, $other->name));

            if ($group->isNotEmpty()) {
                $group = $group->prepend($user)->values();
                $group->each(function (User $u) use (&$seen) {
                    $seen[$u->id] = true;
                });
                $groups->push($group);
            }
        }

        return $groups;
    }

    /** "ah***@gmail.com" — enough for someone to recognise their own email. */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('*', max(3, mb_strlen($local) - 2)).'@'.$domain;
    }
}
