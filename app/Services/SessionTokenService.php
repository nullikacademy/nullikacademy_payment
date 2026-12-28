<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * The single authority on whether a ChatGPT session blob is acceptable, and
 * the only writer of orders.session_token_enc.
 *
 * Two paths reach it: the customer pasting a session during checkout
 * (Api\OrderController) and the customer uploading a replacement later
 * through a one-time link (SessionUploadController). They must agree, so
 * neither re-implements the rules.
 */
final class SessionTokenService
{
    /**
     * Plaintext ceiling. The encrypted value lands in a TEXT column, so this
     * keeps the base64 ciphertext within TEXT's 64 KB limit while comfortably
     * fitting any real session payload.
     */
    public const MAX_BYTES = 45000;

    /**
     * @return array{ok:bool,message:string}
     */
    public function validate(string $json): array
    {
        $json = trim($json);

        if ($json === '') {
            return ['ok' => false, 'message' => 'محتوای نشست خالی است.'];
        }

        if (strlen($json) > self::MAX_BYTES) {
            return [
                'ok'      => false,
                'message' => 'محتوای نشست بیش از حد بزرگ است. مطمئن شوید فقط محتوای صفحهٔ نشست را کپی کرده‌اید.',
            ];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded) || (!isset($decoded['accessToken']) && !isset($decoded['user']))) {
            return [
                'ok'      => false,
                'message' => 'توکن نشست معتبر نیست. مطمئن شوید در ChatGPT وارد شده‌اید و کل محتوای صفحه را کپی کرده‌اید.',
            ];
        }

        return ['ok' => true, 'message' => ''];
    }

    /** The session's own expiry, when it declares one. */
    public function expiryOf(string $json): ?string
    {
        $decoded = json_decode($json, true);
        if (is_array($decoded) && !empty($decoded['expires'])) {
            return (string) $decoded['expires'];
        }
        return null;
    }

    /** Encrypt a validated blob onto the order, replacing whatever was there. */
    public function saveForOrder(int $orderId, string $json): void
    {
        Database::affecting(
            'UPDATE orders SET session_token_enc = ? WHERE id = ?',
            [Crypto::encrypt(trim($json)), $orderId]
        );
    }
}
