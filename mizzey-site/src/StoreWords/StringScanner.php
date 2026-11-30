<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * Reads the translatable strings of the site's own code: every call to a translation function in a PHP file (with
 * PHP's own tokenizer) or in a script, with the function it stands in and the translators' note above it.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class StringScanner
{
    public const DOMAIN = 'mizzey-site';

    /** What each argument of a translation function is: s the text, p its plural, c its context, d the domain. */
    public const CALLS = [
        '__' => 'sd', '_e' => 'sd', 'esc_html__' => 'sd', 'esc_html_e' => 'sd', 'esc_attr__' => 'sd', 'esc_attr_e' => 'sd', 'translate' => 'sd',
        '_x' => 'scd', '_ex' => 'scd', 'esc_html_x' => 'scd', 'esc_attr_x' => 'scd', 'translate_with_gettext_context' => 'scd',
        '_n' => 'sp-d', '_nx' => 'sp-cd', '_n_noop' => 'spd', '_nx_noop' => 'spcd',
    ];

    private const BLANK = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    /**
     * @return list<array{context:string,single:string,plural:string,where:string,note:string}> In the file's order;
     *         `where` is the named function each stands in, or ''.
     */
    public static function php(string $code): array
    {
        $found   = [];
        $tokens  = token_get_all($code);
        $count   = count($tokens);
        $depth   = 0;
        $open    = []; // The named functions open here: [name, the depth of its body].
        $pending = '';
        $note    = ['', -9];
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                if ($token === '{') {
                    ++$depth;
                    if ($pending !== '') {
                        $open[]  = [$pending, $depth];
                        $pending = '';
                    }
                } elseif ($token === '}') {
                    if ($open !== [] && end($open)[1] === $depth) {
                        array_pop($open);
                    }
                    --$depth;
                } elseif ($token === ';') {
                    $pending = ''; // An abstract or interface method.
                }
                continue;
            }
            [$id, $text, $line] = $token;
            $name               = ltrim($text, '\\');
            if ($id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                ++$depth;
            } elseif ($id === T_COMMENT && preg_match('/translators:\s*(.*?)\s*(\*\/)?$/s', $text, $m) === 1) {
                $note = [$m[1], $line];
            } elseif ($id === T_FUNCTION) {
                $next = self::step($tokens, $i, 1);
                if (($tokens[$next][1] ?? $tokens[$next] ?? '') === '&') {
                    $next = self::step($tokens, $next, 1);
                }
                if (is_array($tokens[$next] ?? null) && ! isset(self::CALLS[$tokens[$next][1]]) && $tokens[$next][0] === T_STRING) {
                    $pending = $tokens[$next][1];
                }
            } elseif (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED], true) && isset(self::CALLS[$name])) {
                $before = $tokens[self::step($tokens, $i, -1)] ?? null;
                $next   = self::step($tokens, $i, 1);
                if (($tokens[$next] ?? null) !== '(' || is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                    continue;
                }
                $string = self::string(self::CALLS[$name], self::arguments($tokens, $next));
                if ($string !== null) {
                    $found[] = $string + ['where' => $open === [] ? '' : end($open)[0], 'note' => $line - $note[1] <= 3 ? $note[0] : ''];
                }
            }
        }

        return $found;
    }

    /** @return list<array{context:string,single:string,plural:string,where:string,note:string}> */
    public static function script(string $code): array
    {
        $found = [];
        $one   = <<<'RE'
        /^(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)"|([^,)'"]+))\s*(,|\))\s*/s
        RE;
        preg_match_all('/(?<![\w$])(?:i18n\.)?(__|_x|_nx?)\(\s*/', $code, $calls, PREG_OFFSET_CAPTURE);
        foreach ($calls[0] as $i => [$call, $at]) {
            $rest = substr($code, $at + strlen($call));
            $args = [];
            while (preg_match(trim($one), $rest, $m) === 1) {
                $args[] = trim($m[3]) !== '' ? null : stripslashes($m[1] . $m[2]);
                $rest   = substr($rest, strlen($m[0]));
                if ($m[4] === ')') {
                    break;
                }
            }
            $string = self::string(self::CALLS[$calls[1][$i][0]], $args);
            if ($string !== null) {
                $found[] = $string + ['where' => '', 'note' => ''];
            }
        }

        return $found;
    }

    /**
     * @param list<?string> $args
     * @return array{context:string,single:string,plural:string}|null
     */
    private static function string(string $shape, array $args): ?array
    {
        $out = ['context' => '', 'single' => '', 'plural' => ''];
        $as  = ['s' => 'single', 'p' => 'plural', 'c' => 'context'];
        foreach (str_split($shape) as $i => $part) {
            if ($part === 'd' && ($args[$i] ?? null) !== self::DOMAIN) {
                return null;
            }
            if (isset($as[$part])) {
                $out[$as[$part]] = (string) ($args[$i] ?? '');
            }
        }

        return $out['single'] === '' ? null : $out;
    }

    /**
     * The arguments of a call: the text of one that is only string literals, null for any other.
     *
     * @param array<int,mixed> $tokens
     * @return list<?string>
     */
    private static function arguments(array $tokens, int $open): array
    {
        $args  = [];
        $value = '';
        $plain = true;
        $level = 1;
        for ($i = $open + 1; isset($tokens[$i]) && $level > 0; $i++) {
            $token = $tokens[$i];
            if (is_array($token)) {
                if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $value .= self::literal($token[1]);
                } elseif (! in_array($token[0], self::BLANK, true)) {
                    $plain = false;
                }
                continue;
            }
            if (in_array($token, ['(', '[', '{'], true)) {
                ++$level;
                $plain = false;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                --$level;
            } elseif ($token !== ',' && $token !== '.') {
                $plain = false;
            }
            if ($level === 0 || $level === 1 && $token === ',') {
                $args[] = $plain ? $value : null;
                $value  = '';
                $plain  = true;
            }
        }

        return $args;
    }

    private static function literal(string $token): string
    {
        $body = substr($token, 1, -1);

        return $token[0] === "'" ? strtr($body, ["\\'" => "'", '\\\\' => '\\']) : stripcslashes($body);
    }

    /**
     * The place of the next (1) or the previous (-1) token that is neither space nor a comment.
     *
     * @param array<int,mixed> $tokens
     */
    private static function step(array $tokens, int $i, int $by): int
    {
        do {
            $i += $by;
        } while (is_array($tokens[$i] ?? null) && in_array($tokens[$i][0], self::BLANK, true));

        return $i;
    }
}
