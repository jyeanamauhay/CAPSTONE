<?php
declare(strict_types=1);

/**
 * One password rule for every place a password is set: client registration,
 * Admin creating or editing a staff account, and a user changing their own.
 *
 * A password must be 12 to 128 characters, contain at least one letter and one
 * number, not be a common password (also with numbers or symbols added at the
 * end, e.g. "Password123!"), not repeat or count one character ("aaaaaaaaaaaa",
 * "123456789012"), and not contain the account's own username or email name.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 128;

    /** Shown under password fields and in error messages. */
    public const RULE_TEXT = 'Use at least 12 characters with letters and numbers. Avoid common passwords and your own name or username.';

    /** Common and easily guessed passwords (compared in lower case, without trailing numbers and symbols). */
    private const COMMON = [
        'password', 'passw0rd', 'p@ssword', 'p@ssw0rd', 'password1', 'qwerty', 'qwertyuiop', 'asdfgh', 'asdfghjkl',
        'zxcvbnm', 'abc', 'abcd', 'abcdef', 'abcdefg', 'abcdefgh', 'iloveyou', 'iloveu', 'admin', 'administrator',
        'welcome', 'letmein', 'monkey', 'dragon', 'master', 'sunshine', 'princess', 'football', 'baseball',
        'superman', 'batman', 'trustno', 'shadow', 'michael', 'jesus', 'jesuschrist', 'god', 'love', 'mahalkita',
        'mahal', 'iloveyouu', 'changeme', 'default', 'secret', 'login', 'user', 'guest', 'root', 'test', 'test123',
        'staff', 'head', 'office', 'assessor', 'smartassess', 'smart', 'assess', 'mabini', 'batangas', 'philippines',
        'pilipinas', 'manila', 'municipal', 'municipalhall', 'mao', 'capstone', 'student', 'teacher', 'school',
        'computer', 'internet', 'google', 'facebook', 'samsung', 'apple', 'android', 'starwars', 'pokemon',
        'whatever', 'freedom', 'hello', 'helloworld', 'hellohello', 'qazwsx', 'zaq', 'zaqxsw', 'azerty',
    ];

    /**
     * The problem with $password, in plain words, or null when it is allowed.
     * $personal: the account's username, email and name, which the password must not contain.
     */
    public static function problem(string $password, array $personal = []): ?string
    {
        $length = mb_strlen($password, 'UTF-8');
        if ($length < self::MIN_LENGTH) {
            return 'The password must be at least ' . self::MIN_LENGTH . ' characters.';
        }
        if ($length > self::MAX_LENGTH || strlen($password) > 4096) {
            return 'The password must be at most ' . self::MAX_LENGTH . ' characters.';
        }
        if (!preg_match('/\p{L}/u', $password) || !preg_match('/\p{N}/u', $password)) {
            return 'The password must contain both letters and numbers.';
        }

        $lower = mb_strtolower($password, 'UTF-8');
        $core = preg_replace('/[\d\W_]+$/u', '', $lower) ?? $lower;
        $core = preg_replace('/^[\d\W_]+/u', '', $core) ?? $core;
        if (in_array($lower, self::COMMON, true) || in_array($core, self::COMMON, true)) {
            return 'This password is too common. Choose a less predictable password.';
        }
        if (count(array_unique(mb_str_split($lower, 1, 'UTF-8'))) <= 4) {
            return 'The password repeats too few different characters. Choose a less predictable password.';
        }
        if (self::isSequence($lower)) {
            return 'The password is a simple sequence. Choose a less predictable password.';
        }

        foreach (self::personalWords($personal) as $word) {
            if (str_contains($lower, $word)) {
                return 'The password must not contain your name, username or email address.';
            }
        }
        return null;
    }

    /** True for runs like "123456789012" or "abcdefghijkl" (either direction). */
    private static function isSequence(string $lower): bool
    {
        $chars = mb_str_split($lower, 1, 'UTF-8');
        $up = $down = 0;
        for ($i = 1, $n = count($chars); $i < $n; $i++) {
            $step = mb_ord($chars[$i]) - mb_ord($chars[$i - 1]);
            $up += $step === 1 ? 1 : 0;
            $down += $step === -1 ? 1 : 0;
        }
        return max($up, $down) >= count($chars) - 2;
    }

    /** Lower-case words of 4+ characters from the username, the email name and the person's name. */
    private static function personalWords(array $personal): array
    {
        $words = [];
        foreach ($personal as $value) {
            $value = mb_strtolower(trim((string) $value), 'UTF-8');
            if ($value === '') {
                continue;
            }
            if (str_contains($value, '@')) {
                $value = strstr($value, '@', true);
            }
            foreach (preg_split('/[^\p{L}\p{N}]+/u', $value) ?: [] as $part) {
                if (mb_strlen($part, 'UTF-8') >= 4) {
                    $words[] = $part;
                }
            }
        }
        return array_values(array_unique($words));
    }
}
