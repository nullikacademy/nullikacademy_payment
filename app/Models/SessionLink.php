<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Model;
use PDOException;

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

    /** MySQL's "base table or view not found". */
    private const SQLSTATE_NO_TABLE = '42S02';

    /** Memoised answer to "has migration 0016 been run here?" */
    private static ?bool $installed = null;

    /**
     * Whether the session_links table exists.
     *
     * Code reaches a shared host by `git pull`, and the migration is a
     * separate step someone has to remember. Between the two, every query
     * here fails — and an order page that dies because an optional feature's
     * table is absent is a worse failure than the feature being missing. So
     * callers ask first, and the answer is remembered for the request.
     */
    public static function isInstalled(): bool
    {
        if (self::$installed !== null) {
            return self::$installed;
        }

        try {
            Database::select('SELECT 1 FROM session_links LIMIT 1');
            self::$installed = true;
        } catch (PDOException $e) {
            self::$installed = self::noteMissingTable($e);
        }

        return self::$installed;
    }

    /**
     * Record a missing table and return false; rethrow anything else.
     *
     * A connection failure or a permissions error must not be read as
     * "the feature is not installed" — that would hide a broken database
     * behind a tidy message.
     */
    private static function noteMissingTable(PDOException $e): bool
    {
        if ($e->getCode() !== self::SQLSTATE_NO_TABLE) {
            throw $e;
        }

        Logger::warning('session_links table is missing; run php database/migrate.php.');
        self::$installed = false;

        return false;
    }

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

    /**
     * The order's still-usable link, so a page reload shows the same URL.
     *
     * This is the one call made while simply viewing an order, so it absorbs
     * a missing table itself rather than making every caller probe first —
     * and the probe's answer is memoised either way, so isInstalled() after
     * this costs nothing.
     */
    public static function openForOrder(int $orderId): ?array
    {
        try {
            $rows = Database::select(
                'SELECT * FROM session_links
                 WHERE order_id = ? AND used_at IS NULL AND expires_at > NOW()
                 ORDER BY id DESC LIMIT 1',
                [$orderId]
            );
        } catch (PDOException $e) {
            self::noteMissingTable($e);
            return null;
        }

        self::$installed = true;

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
