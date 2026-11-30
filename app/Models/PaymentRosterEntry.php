<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One person on a category's payment list (imported or updated by the finance team).
 */
#[Fillable(['category_id', 'user_id', 'name', 'name_key', 'group_name', 'amount_paid', 'status', 'note', 'updated_by'])]
class PaymentRosterEntry extends Model
{
    protected $table = 'payment_roster';

    public const PAID = 'paid';

    public const PARTIAL = 'partial';

    public const UNPAID = 'unpaid';

    /** @var array<string, array{label: string, tone: string}> */
    public const STATUSES = [
        self::PAID => ['label' => 'Paid', 'tone' => 'green'],
        self::PARTIAL => ['label' => 'Partly paid', 'tone' => 'amber'],
        self::UNPAID => ['label' => 'Not paid', 'tone' => 'red'],
    ];

    protected function casts(): array
    {
        return ['amount_paid' => 'decimal:2'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PaymentCategory::class, 'category_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status]['tone'] ?? 'gray';
    }

    /**
     * Comparable form of a name: upper case, no punctuation and without the words "bin / binti",
     * so "Aaina Durrani binti" and "AAINA DURRANI" give the same key.
     */
    public static function keyFor(string $name): string
    {
        $name = Str::upper(Str::ascii($name));
        $name = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Z0-9 ]+/', ' ', $name)));

        // Drop the "bin / binti" words but keep the father's name, so two different "Fatin binti …"
        // stay two people; a list without the father's name still matches by prefix (matchUser).
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/(?<=\S)\s+(BIN|BINTI|BT|BTE)(?=\s|$)/', ' ', $name)));
    }

    /** Status for an amount, given what is due (null = no fixed amount, e.g. shirts). */
    public static function statusFor(float $paid, ?float $due, bool $markedFull = false): string
    {
        if ($markedFull || ($due !== null && $due > 0 && $paid >= $due)) {
            return self::PAID;
        }

        if ($paid > 0) {
            return $due === null ? self::PAID : self::PARTIAL;
        }

        return self::UNPAID;
    }

    /**
     * Accounts that look most like this line's name, best first — shown at the top of the
     * "link to account" picker so the right person is one tap away.
     *
     * @param  Collection<int, User>  $accounts
     * @return Collection<int, User>
     */
    public function suggestedAccounts(Collection $accounts, int $limit = 3): Collection
    {
        return self::suggestFor($this->name_key, $accounts, $limit);
    }

    /**
     * @param  Collection<int, User>  $accounts
     * @return Collection<int, array{user: User, shared: int, percent: float}>
     */
    public static function scoreAccounts(string $nameKey, Collection $accounts): Collection
    {
        $words = array_filter(self::matchWords($nameKey), fn ($w) => strlen($w) > 2);

        return $accounts->map(function (User $u) use ($words, $nameKey) {
            $key = self::keyFor($u->name);
            similar_text($nameKey, $key, $percent);

            return ['user' => $u, 'shared' => count(array_intersect($words, self::matchWords($key))), 'percent' => $percent];
        })
            ->filter(fn (array $s) => $s['shared'] > 0 || $s['percent'] >= 60)
            ->sortByDesc(fn (array $s) => $s['shared'] * 100 + $s['percent'])->values();
    }

    /**
     * @param  Collection<int, User>  $accounts
     * @return Collection<int, User>
     */
    public static function suggestFor(string $nameKey, Collection $accounts, int $limit = 3): Collection
    {
        return self::scoreAccounts($nameKey, $accounts)->take($limit)->pluck('user')->values();
    }

    /**
     * Find the PRS account for a listed name, if there is exactly one clear match.
     *
     * @param  Collection<int, User>  $users
     */
    public static function matchUser(string $nameKey, Collection $users): ?User
    {
        $listed = self::matchWords($nameKey);

        if ($listed === []) {
            return null;
        }

        $candidates = $users->map(fn (User $u) => ['user' => $u, 'words' => self::matchWords(self::keyFor($u->name))])
            ->filter(fn (array $c) => $c['words'] !== []);

        // Strongest rule first; a rule only counts when it points at exactly one account.
        $rules = [
            fn (array $a) => $a === $listed,
            // "MUHAMMAD ARIF HAKIM" vs "Muhammad Arif Hakim bin Salleh" (or the other way round).
            fn (array $a) => count($listed) >= 2 && count($a) >= 2 && (self::startsWith($a, $listed) || self::startsWith($listed, $a)),
            // "AIMAN FARHAN" vs "MUHAMMAD AIMAN FARHAN BIN MOHD RIDZUAN": every listed word, in order.
            fn (array $a) => count($listed) >= 2 && count($a) >= 2 && (self::inOrder($listed, $a) || self::inOrder($a, $listed)),
        ];

        foreach ($rules as $rule) {
            $hits = $candidates->filter(fn (array $c) => $rule($c['words']));

            if ($hits->count() === 1) {
                return $hits->first()['user'];
            }

            if ($hits->count() > 1) {
                return null; // ambiguous — let a person decide
            }
        }

        return null;
    }

    /**
     * Words used for matching people: the key, with the usual spelling variants made equal
     * (MOHD / MUHAMAD / MOHAMMAD → MUHAMMAD, NOOR → NUR, ABD → ABDUL) and single letters dropped.
     *
     * @return list<string>
     */
    public static function matchWords(string $key): array
    {
        $aliases = [
            'MOHD' => 'MUHAMMAD', 'MUHD' => 'MUHAMMAD', 'MUHAMAD' => 'MUHAMMAD', 'MOHAMAD' => 'MUHAMMAD',
            'MOHAMMAD' => 'MUHAMMAD', 'MOHAMMED' => 'MUHAMMAD', 'MOHAMED' => 'MUHAMMAD', 'MUHAMMED' => 'MUHAMMAD',
            'MUHAMMMAD' => 'MUHAMMAD', 'MHD' => 'MUHAMMAD', 'NOOR' => 'NUR', 'NOR' => 'NUR', 'ABD' => 'ABDUL',
        ];

        $words = array_filter(explode(' ', $key), fn (string $w) => strlen($w) > 1);

        return array_values(array_map(fn (string $w) => $aliases[$w] ?? $w, $words));
    }

    /** @param list<string> $haystack @param list<string> $prefix */
    private static function startsWith(array $haystack, array $prefix): bool
    {
        return count($prefix) <= count($haystack) && array_slice($haystack, 0, count($prefix)) === $prefix;
    }

    /** Every word of $needle appears in $haystack, in the same order. */
    private static function inOrder(array $needle, array $haystack): bool
    {
        $i = 0;

        foreach ($haystack as $word) {
            if ($i < count($needle) && $needle[$i] === $word) {
                $i++;
            }
        }

        return $i === count($needle);
    }
}
