<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

final class Otp extends Model
{
    protected static string $table = 'otps';

    /**
     * The newest code for a mobile, with expiry and age answered by the
     * database rather than by PHP.
     *
     * `expires_at` and `created_at` are written on the database's clock
     * (NOW()), and on shared hosting that clock is often not the one
     * date_default_timezone_set() gives PHP. Reading those columns back and
     * running strtotime() on them parses database time as app time, so every
     * comparison is wrong by the offset between the two — which is why this
     * returns `is_expired` and `age_seconds` instead of the raw timestamps
     * for callers to do arithmetic on.
     */
    public static function latestForMobile(string $mobile): ?array
    {
        return Database::selectOne(
            'SELECT *,
                    (expires_at <= NOW()) AS is_expired,
                    TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_seconds
             FROM otps WHERE mobile = ? ORDER BY id DESC LIMIT 1',
            [$mobile]
        );
    }

    public static function store(string $mobile, string $codeHash, int $expirySeconds, string $ip): int
    {
        // Invalidate previous unverified codes for this mobile.
        Database::affecting('DELETE FROM otps WHERE mobile = ? AND verified = 0', [$mobile]);

        return Database::insert(
            'INSERT INTO otps (mobile, code_hash, ip_address, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))',
            [$mobile, $codeHash, $ip, $expirySeconds]
        );
    }

    public static function incrementAttempts(int $id): void
    {
        Database::affecting('UPDATE otps SET attempts = attempts + 1 WHERE id = ?', [$id]);
    }

    public static function markVerified(int $id): void
    {
        Database::affecting('UPDATE otps SET verified = 1 WHERE id = ?', [$id]);
    }

    public static function purgeExpired(): int
    {
        return Database::affecting('DELETE FROM otps WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}
