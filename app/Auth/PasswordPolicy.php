<?php
declare(strict_types=1);

namespace MediFlow\Auth;

final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    /** @return string|null error message, or null if the password is acceptable */
    public static function check(string $password, array $context = []): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'Password must be at least ' . self::MIN_LENGTH . ' characters.';
        }
        if (mb_strlen($password) > 128) {
            return 'Password may not exceed 128 characters.';
        }
        if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password must include upper-case and lower-case letters and a number.';
        }
        $lower = mb_strtolower($password);
        foreach ($context as $word) {
            $word = mb_strtolower(trim((string) $word));
            if (mb_strlen($word) >= 4 && str_contains($lower, $word)) {
                return 'Password must not contain your name, email or the hospital name.';
            }
        }
        foreach (['password', 'mediflow', '12345678', 'qwerty', 'welcome', 'hospital', 'admin123'] as $weak) {
            if (str_contains($lower, $weak)) {
                return 'Password is too easy to guess. Please choose another.';
            }
        }
        return null;
    }
}
