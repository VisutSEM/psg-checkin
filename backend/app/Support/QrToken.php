<?php

namespace App\Support;

class QrToken
{
    /** Static, non-expiring per-branch QR token signed with the branch secret. */
    public static function make(int $branchId, string $secret): string
    {
        return "$branchId." . hash_hmac('sha256', (string) $branchId, $secret);
    }

    public static function valid(string $token, int $branchId, string $secret): bool
    {
        return hash_equals(self::make($branchId, $secret), $token);
    }
}
