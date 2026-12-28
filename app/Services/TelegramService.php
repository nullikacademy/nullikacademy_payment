<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Http;
use App\Core\Logger;
use App\Models\TelegramLog;
use App\Services\Crypto;

/**
 * Telegram Bot API integration for admin order notifications.
 * Docs: https://core.telegram.org/bots/api
 */
final class TelegramService
{
    public function notifyNewOrder(array $order): bool
    {
        return $this->send($order['id'] ?? null, fn (): string => $this->buildMessage($order));
    }

    /**
     * Tell the admin that a customer uploaded a replacement session.json
     * through a one-time link. The blob itself is a live credential and is
     * never put in the message, same as the password caveat in buildMessage().
     */
    public function notifySessionUploaded(array $order, ?string $expires = null): bool
    {
        return $this->send($order['id'] ?? null, function () use ($order, $expires): string {
            $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

            $lines = [
                '🧩 <b>نشست ChatGPT جدید بارگذاری شد</b>',
                '',
                '🔢 <b>شماره سفارش:</b> ' . $esc($order['order_number'] ?? ''),
                '👤 <b>مشتری:</b> ' . $esc(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')),
                '📱 <b>موبایل:</b> ' . $esc($order['mobile'] ?? ''),
            ];
            if ($expires !== null && $expires !== '') {
                $lines[] = '⏳ <b>انقضای نشست:</b> ' . $esc($expires);
            }
            $lines[] = '🔐 توکن در پنل مدیریت: ' . url('admin/orders/' . (int) ($order['id'] ?? 0));

            return implode("\n", $lines);
        });
    }

    /**
     * Send one message to the admin chat and log the attempt.
     *
     * The message is built lazily so an unconfigured bot costs nothing —
     * buildMessage() decrypts a password to compose its body.
     *
     * @param callable():string $compose
     */
    private function send(?int $orderId, callable $compose): bool
    {
        $cfg = Config::get('services.telegram');
        if (empty($cfg['bot_token']) || empty($cfg['chat_id'])) {
            Logger::warning('Telegram not configured; notification skipped.');
            TelegramLog::record($orderId, null, '', 'failed', 'not_configured');
            return false;
        }

        $message = $compose();
        $url = "https://api.telegram.org/bot{$cfg['bot_token']}/sendMessage";

        $response = Http::postJson($url, [
            'chat_id'                  => $cfg['chat_id'],
            'text'                     => $message,
            'parse_mode'               => 'HTML',
            'disable_web_page_preview' => true,
        ]);

        $ok = $response['ok'] && (($response['json']['ok'] ?? false) === true);
        TelegramLog::record(
            $orderId,
            (string) $cfg['chat_id'],
            $message,
            $ok ? 'sent' : 'failed',
            $response['body']
        );

        if (!$ok) {
            Logger::error('Telegram send failed.', ['status' => $response['status']]);
        }

        return $ok;
    }

    private function buildMessage(array $order): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $mode = $order['mode_type'] ?? '';
        $receiptUrl = '—';
        if (!empty($order['receipt_token'])) {
            $receiptUrl = url('admin/receipts/' . $order['receipt_token']);
        }

        // Account lines vary by mode. The session token is a live credential,
        // so — like the password caveat — it is never put in the message body;
        // the admin opens the panel to read it.
        $accountLines = [];
        if ($mode === 'organization_id') {
            $accountLines[] = '🏢 <b>شناسه سازمانی:</b> ' . $esc($order['organization_id'] ?? '—');
        } else {
            $password = (!empty($order['password_enc'])) ? $esc(Crypto::decrypt($order['password_enc'])) : '—';
            $accountLines[] = '🔑 <b>رمز عبور:</b> ' . $password;
            if ($mode === 'session_id') {
                $accountLines[] = !empty($order['session_token_enc'])
                    ? '🧩 <b>نشست ChatGPT:</b> ثبت شد — در پنل مدیریت'
                    : '🧩 <b>نشست ChatGPT:</b> رد شد';
            }
        }

        $lines = array_merge([
            '🛒 <b>سفارش جدید در نالیک آکادمی</b>',
            '',
            '🔢 <b>شماره سفارش:</b> ' . $esc($order['order_number'] ?? ''),
            '👤 <b>مشتری:</b> ' . $esc(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? '')),
            '📱 <b>موبایل:</b> ' . $esc($order['mobile'] ?? ''),
            '🧰 <b>ابزار:</b> ' . $esc($order['tool_name'] ?? ''),
            '📦 <b>پلن:</b> ' . $esc($order['plan_name'] ?? ''),
            '💵 <b>مبلغ:</b> ' . $esc(number_format((float) ($order['price_irt'] ?? 0))) . ' تومان (' . $esc($order['price_usdt'] ?? 0) . ' USDT)',
            '📧 <b>ایمیل:</b> ' . $esc($order['email'] ?? '—'),
        ], $accountLines, [
            '🧾 <b>رسید:</b> ' . $receiptUrl,
            '📅 <b>تاریخ:</b> ' . $esc($order['created_at'] ?? date('Y-m-d H:i:s')),
        ]);

        return implode("\n", $lines);
    }
}
