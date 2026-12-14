<?php

namespace App\Support;

class ContentFilter
{
    /** @var list<string> */
    private const TERMS = [
        'kill yourself',
        'kys',
        'nigger',
        'faggot',
        'rape',
        'child porn',
        'cp ',
    ];

    public static function isObjectionable(?string $text): bool
    {
        $hay = strtolower(trim((string) $text));
        if ($hay === '') {
            return false;
        }

        foreach (self::TERMS as $term) {
            if (str_contains($hay, $term)) {
                return true;
            }
        }

        return false;
    }
}
