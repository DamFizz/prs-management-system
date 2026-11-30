<?php

namespace App\Support;

use App\Models\PaymentRosterEntry;
use Illuminate\Support\Str;

/**
 * Reads a payment list the way the finance team already writes it in WhatsApp, e.g.
 *
 *     YURAN PRS 2026 ( RM 20 )
 *     TAHUN 2 SVM
 *     1. MUHAMAD FARIS ZAFRI : *RM 20 full✅*
 *     2. MUHAMAD SYAFIQ HAIKAL
 *     4. MUHAMMAD UQAIEL NABHAN : *RM10✅half*
 *     9. FATIHAH UMAIRA
 *     *RM 20✅full*
 *
 * Section lines ("TAHUN 2 SVM", "1S KPD") become the group; a numbered line is a person; a line
 * that only holds an amount belongs to the person above it; "- Januari - Jun : RM 10" style notes
 * are ignored. A name with nothing after it is "not paid".
 */
final class PaymentListParser
{
    private const PAID_WORDS = '/(✅|✔|☑|\bfull\b|\bpenuh\b|\bpaid\b|\blunas\b|\bsettle|\bdah bayar\b|\bsudah bayar\b)/iu';

    private const HALF_WORDS = '/\b(half|separuh|sebahagian|partial|baki)\b/iu';

    /** e.g. "1S KPD", "2S ETN 2", "TAHUN 2 SVM" at the end of a line, used as the group. */
    private const TRAILING_GROUP = '/\s+(\d{1,2}[A-Z]{1,2}\s+[A-Z]{2,5}(?:\s+\d)?)$/u';

    /**
     * @return array{title: ?string, amount: ?float, rows: list<array{name: string, key: string, group: ?string, paid: ?float, full: bool, half: bool, marked: bool, line: string}>}
     */
    public static function parse(string $text): array
    {
        $title = null;
        $amount = null;
        $group = null;
        $rows = [];

        foreach (preg_split('/\R/u', $text) as $raw) {
            $line = self::clean($raw);

            if ($line === '' || preg_match('/^[-•·–]/u', $line)) {
                continue; // blank or a note such as "- Januari - Jun : RM 10"
            }

            if (preg_match('/^(\d{1,3})\s*[.)]?\s+(.+)$/u', $line, $m) && preg_match('/[A-Za-z]{2}/', $m[2])
                && ! preg_match('/^\d[A-Z]{1,2}\s+[A-Z]{2,5}(\s+\d)?$/u', $line)) {
                $rows[] = self::person($m[2], $group, $line);

                continue;
            }

            // A line with only the payment, under the name it belongs to.
            if ($rows !== [] && self::isPaymentOnly($line) && ! $rows[array_key_last($rows)]['marked']) {
                $rows[array_key_last($rows)] = self::applyPayment($rows[array_key_last($rows)], $line);

                continue;
            }

            // Title with the full amount, before any names: "YURAN PRS 2026 ( RM 20 )".
            if ($rows === [] && $title === null && preg_match('/RM\s*(\d+(?:[.,]\d{1,2})?)/iu', $line, $m)) {
                $title = self::titleCase(trim((string) preg_replace('/\(?\s*RM\s*\d+(?:[.,]\d{1,2})?\s*\)?/iu', '', $line), ' :-'));
                $amount = (float) str_replace(',', '.', $m[1]);

                continue;
            }

            if (mb_strlen($line) <= 60 && ! str_contains($line, ':')) {
                $group = trim($line, ' :-');
            }
        }

        return ['title' => $title ?: null, 'amount' => $amount, 'rows' => self::dedupe($rows)];
    }

    /** "YURAN PRS 2026" → "Yuran PRS 2026": short all-caps words are kept as acronyms. */
    private static function titleCase(string $text): string
    {
        return implode(' ', array_map(
            fn (string $w) => preg_match('/^[A-Z]{2,3}$/', $w) ? $w : Str::title(mb_strtolower($w)),
            preg_split('/\s+/u', $text) ?: [],
        ));
    }

    private static function clean(string $line): string
    {
        $line = str_replace(['*', '_', '~', "\u{00A0}"], ['', ' ', '', ' '], $line);

        return trim((string) preg_replace('/\s+/u', ' ', $line));
    }

    private static function isPaymentOnly(string $line): bool
    {
        return (bool) preg_match('/RM\s*\d|✅|✔/iu', $line) && ! preg_match('/[A-Za-z]{3,}\s+[A-Za-z]{3,}\s+[A-Za-z]{3,}/u', preg_replace('/\b(RM|full|half|paid|penuh|separuh)\b/iu', '', $line));
    }

    /**
     * @return array{name: string, key: string, group: ?string, paid: ?float, full: bool, half: bool, marked: bool, line: string}
     */
    private static function person(string $text, ?string $group, string $line): array
    {
        // Split "NAME : payment" or "NAME RM20 ✅".
        $payment = '';
        if (preg_match('/^(.*?)\s*(?::|RM\s*\d|✅|✔)(.*)$/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
            $name = $m[1][0];
            $payment = mb_substr($text, mb_strlen($name));
        } else {
            $name = $text;
        }

        $ownGroup = null;
        if (preg_match('/\(([^)]+)\)\s*$/u', $name, $g)) {
            $ownGroup = trim($g[1]);
            $name = trim(mb_substr($name, 0, mb_strlen($name) - mb_strlen($g[0])));
        } elseif (preg_match(self::TRAILING_GROUP, $name, $g)) {
            $ownGroup = $g[1];
            $name = trim(mb_substr($name, 0, mb_strlen($name) - mb_strlen($g[0])));
        } elseif (preg_match('/^(.+?)\s+[-–]\s+(.{2,20})$/u', $name, $g)) {
            [$name, $ownGroup] = [trim($g[1]), trim($g[2])];
        }

        // A dangling "BINTI" / "BIN" at the end means the rest of the name was not written.
        $name = trim((string) preg_replace('/\s+(BIN|BINTI|BT)$/iu', '', trim($name, ' :-')));

        $row = [
            'name' => (string) preg_replace_callback('/\b(Bin|Binti|Bt|Bte)\b/u', fn ($m) => mb_strtolower($m[1]), Str::title(mb_strtolower($name))),
            'key' => PaymentRosterEntry::keyFor($name),
            'group' => $ownGroup ?? $group,
            'paid' => null, 'full' => false, 'half' => false, 'marked' => false,
            'line' => $line,
        ];

        return trim($payment, ' :') !== '' ? self::applyPayment($row, $payment) : $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{name: string, key: string, group: ?string, paid: ?float, full: bool, half: bool, marked: bool, line: string}
     */
    private static function applyPayment(array $row, string $text): array
    {
        if (preg_match('/RM\s*(\d+(?:[.,]\d{1,2})?)/iu', $text, $m)) {
            $row['paid'] = (float) str_replace(',', '.', $m[1]);
        }

        $row['half'] = (bool) preg_match(self::HALF_WORDS, $text);
        $row['full'] = ! $row['half'] && (bool) preg_match('/\b(full|penuh|lunas|settle\w*)\b/iu', $text);
        $row['marked'] = $row['paid'] !== null || (bool) preg_match(self::PAID_WORDS, $text) || $row['half'];
        $row['line'] .= ' '.trim($text);

        return $row;
    }

    /**
     * The same person listed twice keeps the line with more information.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function dedupe(array $rows): array
    {
        $byKey = [];

        foreach ($rows as $row) {
            if ($row['key'] === '') {
                continue;
            }

            if (! isset($byKey[$row['key']]) || ($row['marked'] && ! $byKey[$row['key']]['marked'])) {
                $byKey[$row['key']] = $row;
            }
        }

        return array_values($byKey);
    }
}
