<?php

namespace App\Http\Controllers;

use App\Models\PaymentRosterEntry;
use App\Models\User;
use App\Support\PaymentListParser;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Paste a list of PRS members and see who already has an account and who hasn't registered yet.
 * Nothing is saved — it's a checker.
 */
class RegistrationCheckController extends Controller
{
    public function create(): View
    {
        return view('members.check', ['result' => null, 'text' => '']);
    }

    public function check(Request $request): View
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:50000']]);
        $rows = $this->names($data['text']);

        if ($rows === []) {
            throw ValidationException::withMessages(['text' => 'No names found. Put one name per line.']);
        }

        $accounts = User::query()->get(['id', 'name', 'email', 'status']);
        $result = ['registered' => [], 'maybe' => [], 'missing' => []];

        foreach ($rows as $row) {
            $user = PaymentRosterEntry::matchUser($row['key'], $accounts);

            if ($user) {
                $result['registered'][] = $row + ['user' => $user];

                continue;
            }

            // Not an exact match: a close look-alike (2+ shared name words) is probably them with
            // a different spelling or a shorter name — worth a human look.
            $best = PaymentRosterEntry::scoreAccounts($row['key'], $accounts)->first();

            if ($best && $best['shared'] >= 2) {
                $result['maybe'][] = $row + ['user' => $best['user']];
            } else {
                $result['missing'][] = $row;
            }
        }

        return view('members.check', ['result' => $result, 'text' => $data['text']]);
    }

    /**
     * Names from the pasted list: numbered lines as in WhatsApp lists, or simply one name per line.
     *
     * @return list<array{name: string, key: string, group: ?string}>
     */
    private function names(string $text): array
    {
        $rows = PaymentListParser::parse($text)['rows'];

        if ($rows === []) {
            foreach (preg_split('/\R/u', $text) as $line) {
                $line = trim(str_replace(['*', '_'], '', $line));

                if ($line !== '' && ! str_starts_with($line, '-') && preg_match('/\pL{2}/u', $line)) {
                    $key = PaymentRosterEntry::keyFor($line);
                    $rows[$key] = ['name' => Str::title(mb_strtolower($line)), 'key' => $key, 'group' => null];
                }
            }
            $rows = array_values($rows);
        }

        return array_map(fn (array $r) => ['name' => $r['name'], 'key' => $r['key'], 'group' => $r['group']], $rows);
    }
}
