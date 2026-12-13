<?php

namespace App\Util;

/**
 * Masque une adresse e-mail pour l'afficher sans la révéler entièrement : « alice@example.test » → « a•••@example.test ».
 */
final class EmailMask
{
    public static function mask(string $email): string
    {
        $at = mb_strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '•••';
        }

        return mb_substr($email, 0, 1) . '•••' . mb_substr($email, $at);
    }
}
