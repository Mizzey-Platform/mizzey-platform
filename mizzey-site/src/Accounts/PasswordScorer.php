<?php

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * The zxcvbn score with its one slow step done quickly (specs/068 FR-013). Undoing letter swaps ("4" for "a") tries
 * every mix of swaps, and for each the library looks up every piece of the password in every word list. Here each piece
 * is looked up once per mix, and only a real word goes on to the lists. A password that repeats a part still has that part
 * judged the library's way (its RepeatMatch), at most 20 characters of it. The answer is the library's own, piece by piece and in its order; only the time changes.
 *
 * Loaded by PasswordRules::score() once the library is: its classes are extended here.
 */
final class PasswordScorer extends \ZxcvbnPhp\Zxcvbn
{
    public function __construct()
    {
        parent::__construct();
        $this->matcher = new class () extends \ZxcvbnPhp\Matcher {
            protected function getMatchers(): array
            {
                return array_map(
                    static fn (string $class): string => \ZxcvbnPhp\Matchers\L33tMatch::class === $class ? LetterSwaps::class : $class,
                    parent::getMatchers()
                );
            }
        };
    }
}

/** The library's letter swap step: each piece is looked up once, and only one that is a word goes to the word lists. */
final class LetterSwaps extends \ZxcvbnPhp\Matchers\L33tMatch
{
    /** @var array<array-key, int> Every word of the library's lists, and the bytes of the longest. */
    private static array $known = [];
    private static int $longest = 0;

    /** The bytes of the longest word of all, the shopper's own included. */
    private static int $limit = 0;

    /** @var array<array-key, int> The shopper's own words, for the password being judged. */
    private static array $own = [];

    /** @var array{0:string,1:list<array{0:int,1:int,2:string}>} The mix last cut, and its pieces that are words: first, last, text. */
    private static array $cut = ['', []];

    public static function match(string $password, array $userInputs = [], array $rankedDictionaries = []): array
    {
        if ([] === self::$known) {
            foreach (static::getRankedDictionaries() as $words) {
                self::$known += $words;
            }
            self::$longest = max(array_map('strlen', array_map('strval', array_keys(self::$known))));
        }
        self::$own = array_flip(array_map('mb_strtolower', $userInputs));
        self::$limit = max([self::$longest, ...array_map('strlen', array_map('strval', array_keys(self::$own)))]);
        self::$cut = ['', []];

        return parent::match($password, $userInputs, $rankedDictionaries);
    }

    /**
     * @param array<array-key, int> $dict
     * @return list<array{begin:int,end:int,token:string,matched_word:string,rank:int}>
     */
    protected static function dictionaryMatch(string $password, array $dict): array
    {
        if ($password !== self::$cut[0]) {
            self::$cut = [$password, self::words(mb_strtolower($password))];
        }
        $found = [];
        foreach (self::$cut[1] as [$first, $last, $word]) {
            if (isset($dict[$word])) {
                $found[] = ['begin' => $first, 'end' => $last, 'token' => mb_substr($password, $first, $last - $first + 1), 'matched_word' => $word, 'rank' => $dict[$word]];
            }
        }

        return $found;
    }

    /** @return list<array{0:int,1:int,2:string}> */
    private static function words(string $lower): array
    {
        $letters = mb_str_split($lower);
        $length  = count($letters);
        $words   = [];
        for ($first = 0; $first < $length; $first++) {
            $word = '';
            for ($last = $first; $last < $length; $last++) {
                $word .= $letters[$last];
                if (isset(self::$known[$word]) || isset(self::$own[$word])) {
                    $words[] = [$first, $last, $word];
                } elseif (strlen($word) > self::$limit) {
                    break;
                }
            }
        }

        return $words;
    }
}
