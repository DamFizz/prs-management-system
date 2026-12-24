<?php

namespace App\Support;

/**
 * Short names for greetings and map labels. "Muhammad", "Nur" or "Siti" are shared by half the
 * club, so the name people actually go by is the next one: "MUHAMMAD ARIF HAKIM BIN ..." → "Arif".
 */
class PersonName
{
    private const TITLES = ['cikgu', 'cik', 'encik', 'en', 'puan', 'pn', 'ustaz', 'ustazah', 'dr', 'tuan'];

    private const SHARED = ['muhammad', 'muhamad', 'mohammad', 'mohamad', 'mohammed', 'mohamed', 'muhd', 'mohd', 'md', 'ahmad', 'nur', 'nurul', 'noor', 'nor', 'siti'];

    private const PARENT = ['bin', 'binti', 'bt', 'b', 'a/l', 'a/p'];

    public static function short(string $name): string
    {
        $words = self::words($name);

        if ($words === []) {
            return trim($name);
        }

        $title = count($words) > 1 && in_array(self::key($words[0]), self::TITLES, true) ? array_shift($words) : null;
        $next = isset($words[1]) ? self::key($words[1]) : null;
        $pick = in_array(self::key($words[0]), self::SHARED, true) && $next !== null && ! in_array($next, self::PARENT, true)
            ? $words[1]
            : $words[0];

        return trim(self::nice($title ?? '').' '.self::nice($pick));
    }

    public static function initials(string $name): string
    {
        $words = array_values(array_filter(self::words($name), fn (string $w) => ! in_array(self::key($w), self::PARENT, true)));

        return mb_strtoupper(implode('', array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice($words, 0, 2)))) ?: '?';
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        return preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function key(string $word): string
    {
        return rtrim(mb_strtolower($word), '.');
    }

    /** Names typed in all capitals (or none) are easier to read as "Arif". */
    private static function nice(string $word): string
    {
        $shouting = mb_strlen($word) > 2 && $word === mb_strtoupper($word);

        return $shouting || $word === mb_strtolower($word) ? mb_convert_case($word, MB_CASE_TITLE) : $word;
    }
}
