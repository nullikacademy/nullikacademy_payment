<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;
use App\Core\Model;

/**
 * A one-time, expiring link that lets a customer upload a fresh ChatGPT
 * session.json onto an order that is already saved.
 *
 * The token in the URL is the only secret the customer presents, so a row
 * is both single-use (`used_at`) and time-boxed (`expires_at`), and issuing
 * a new link for an order kills whichever one was still open.
 */
final class SessionLink extends Model
{
    protected static string $table = 'session_links';

    /** Default lifetime when nothing is configured. */
    private const FALLBACK_TTL_HOURS = 72;

    /**
     * Issue a fresh link for an order, retiring any link still open on it.
     *
     * Every timestamp on this table is written and compared by the database
     * (NOW(), DATE_ADD) rather than by PHP: the two clocks can sit in
     * different timezones on a shared host, and a lifetime computed on one
     * and checked against the other is wrong by the offset between them.
     *
     * @return array{id:int,token:string,expires_at:string}
     */
    public static function issue(int $orderId, ?int $adminId): array
    {
        self::expireOpenForOrder($orderId);

        $token = bin2hex(random_bytes(16));

        $id = Database::insert(
            'INSERT INTO session_links (order_id, token, created_by, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? HOUR))',
            [$orderId, $token, $adminId, self::ttlHours()]
        );

        $row = self::find($id);

        return [
            'id'         => $id,
            'token'      => $token,
            'expires_at' => (string) ($row['expires_at'] ?? ''),
        ];
    }

    /**
     * The link behind a token, only while it may still be used. A spent or
     * expired row is deliberately returned as null — callers distinguish
     * "unknown" from "no longer usable" via findByToken().
     */
    public static function findUsable(string $token): ?array
    {
        $rows = Database::select(
            'SELECT * FROM session_links
             WHERE token = ? AND used_at IS NULL AND expires_at > NOW()
             LIMIT 1',
            [$token]
        );
        return $rows[0] ?? null;
    }

    public static function findByToken(string $token): ?array
    {
        return self::firstWhere('token', $token);
    }

    /** The order's still-usable link, so a page reload shows the same URL. */
    public static function openForOrder(int $orderId): ?array
    {
        $rows = Database::select(
            'SELECT * FROM session_links
             WHERE order_id = ? AND used_at IS NULL AND expires_at > NOW()
             ORDER BY id DESC LIMIT 1',
            [$orderId]
        );
        return $rows[0] ?? null;
    }

    public static function markUsed(int $id, string $ip): void
    {
        Database::affecting(
            'UPDATE session_links SET used_at = NOW(), used_ip = ? WHERE id = ? AND used_at IS NULL',
            [$ip, $id]
        );
    }

    /** Retire every link still open on an order. */
    public static function expireOpenForOrder(int $orderId): void
    {
        Database::affecting(
            'UPDATE session_links SET expires_at = NOW() WHERE order_id = ? AND used_at IS NULL AND expires_at > NOW()',
            [$orderId]
        );
    }

    public static function ttlHours(): int
    {
        $hours = (int) Config::get('services.session_link.ttl_hours', self::FALLBACK_TTL_HOURS);
        return $hours > 0 ? $hours : self::FALLBACK_TTL_HOURS;
    }
}
