<?php

namespace App\Support;

/** Indian mobile: exactly 10 digits when provided. */
final class Phone
{
    /** @return list<string> */
    public static function optional(): array
    {
        return ['nullable', 'digits:10'];
    }

    /** @return list<string> */
    public static function required(): array
    {
        return ['required', 'digits:10'];
    }
}
