<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Models\AdminNote;
use App\Models\Order;
use App\Models\SessionLink;
use App\Services\SessionTokenService;
use App\Services\TelegramService;

/**
 * The customer-facing end of a one-time session link.
 *
 * A ChatGPT session expires, and before this the blob could only arrive once,
 * during checkout. An admin issues a link from the order page; the customer
 * opens it, uploads (or pastes) a fresh session.json, and it replaces the
 * encrypted blob on that order.
 *
 * The token in the URL is the only thing authenticating the customer, so:
 * the link is single-use and time-boxed, the page discloses no more than the
 * order number and first name, and attempts are rate limited per IP so the
 * token space cannot be swept. Nothing is written to disk — the JSON goes
 * from the temp upload straight into the encrypted column.
 */
final class SessionUploadController extends Controller
{
    /** Page views and upload attempts allowed per IP per minute. */
    private const MAX_ATTEMPTS_PER_MINUTE = 20;

    /** GET /session/{token} */
    public function show(Request $request, string $token): never
    {
        $this->throttle($request);

        // Without migration 0016 there is no table and so no link; a 404 is
        // the truth here, and keeps a stray request off a fatal query.
        if (!SessionLink::isInstalled()) {
            Response::notFound();
        }

        $link = SessionLink::findByToken($token);
        if ($link === null) {
            Response::notFound();
        }

        $order = Order::find((int) $link['order_id']);
        if ($order === null) {
            Response::notFound();
        }

        $this->render(
            $order,
            SessionLink::findUsable($token) === null ? 'expired' : 'form'
        );
    }

    /** POST /session/{token} */
    public function store(Request $request, string $token): never
    {
        $this->throttle($request);

        // Without migration 0016 there is no table and so no link; a 404 is
        // the truth here, and keeps a stray request off a fatal query.
        if (!SessionLink::isInstalled()) {
            Response::notFound();
        }

        $link = SessionLink::findByToken($token);
        if ($link === null) {
            Response::notFound();
        }

        $order = Order::find((int) $link['order_id']);
        if ($order === null) {
            Response::notFound();
        }

        // Checked here rather than through ensureCsrf(), which answers JSON:
        // this is a plain form post from a phone browser, and a session that
        // lapsed while the page sat open must come back as the page itself,
        // with the file still there to re-submit, not as a wall of JSON.
        if (!Csrf::verify($request)) {
            $this->render($order, 'form', 'نشست مرورگر شما منقضی شده بود. لطفاً دوباره فایل را انتخاب و ارسال کنید.');
        }

        // Re-checked here, not only on GET: the link may have been spent or
        // expired between the page loading and the form being submitted.
        if (SessionLink::findUsable($token) === null) {
            $this->render($order, 'expired');
        }

        $json = $this->readSubmittedJson($request, $order);

        $service = new SessionTokenService();
        $result = $service->validate($json);
        if (!$result['ok']) {
            $this->render($order, 'form', $result['message']);
        }

        $service->saveForOrder((int) $order['id'], $json);
        SessionLink::markUsed((int) $link['id'], $request->ip());

        $expires = $service->expiryOf($json);

        AdminNote::add(
            (int) $order['id'],
            null,
            'سیستم',
            'مشتری از طریق لینک اختصاصی، فایل نشست ChatGPT جدیدی بارگذاری کرد.'
                . ($expires !== null ? ' انقضای نشست: ' . $expires : '')
        );

        Logger::audit('session_uploaded', [
            'order_id' => (int) $order['id'],
            'number'   => (string) $order['order_number'],
            'link_id'  => (int) $link['id'],
            'ip'       => $request->ip(),
        ]);

        try {
            (new TelegramService())->notifySessionUploaded($order, $expires);
        } catch (\Throwable $e) {
            Logger::error('Telegram session-upload notify failed.', ['error' => $e->getMessage()]);
        }

        $this->render($order, 'success');
    }

    /**
     * The submitted blob, from the file input or the paste fallback.
     *
     * The size is checked against the upload metadata before anything is read
     * off disk, and the MIME type is deliberately ignored: parsing the JSON in
     * SessionTokenService is the real check, and browsers label .json files
     * inconsistently.
     */
    private function readSubmittedJson(Request $request, array $order): string
    {
        $file = $request->file('session_file');

        if (is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ((int) $file['error'] !== UPLOAD_ERR_OK) {
                $this->render($order, 'form', 'بارگذاری فایل کامل نشد. دوباره تلاش کنید.');
            }
            if (!is_uploaded_file((string) $file['tmp_name'])) {
                $this->render($order, 'form', 'فایل نامعتبر است.');
            }
            if ((int) $file['size'] > SessionTokenService::MAX_BYTES) {
                $this->render(
                    $order,
                    'form',
                    'حجم فایل بیش از حد مجاز است. مطمئن شوید فقط فایل نشست را انتخاب کرده‌اید.'
                );
            }

            $contents = @file_get_contents((string) $file['tmp_name'], false, null, 0, SessionTokenService::MAX_BYTES + 1);
            if ($contents === false) {
                $this->render($order, 'form', 'خواندن فایل ممکن نبود. دوباره تلاش کنید.');
            }
            return $contents;
        }

        $pasted = (string) $request->input('session_text', '');
        if (trim($pasted) === '') {
            $this->render($order, 'form', 'فایل نشست را انتخاب کنید یا محتوای آن را در کادر زیر بچسبانید.');
        }
        return $pasted;
    }

    /** Render the page in one of its states: form, success, expired. */
    private function render(array $order, string $state, string $error = ''): never
    {
        $this->view('pages/session-upload', [
            'title'       => 'بارگذاری نشست ChatGPT | نالیک آکادمی',
            'description' => 'بارگذاری فایل نشست برای سفارش ' . $order['order_number'],
            'order'       => [
                'order_number' => (string) $order['order_number'],
                'first_name'   => (string) $order['first_name'],
                'tool_name'    => (string) $order['tool_name'],
            ],
            'state'       => $state,
            'error'       => $error,
            'support_url' => (string) Config::get('app.support_url'),
        ]);
    }

    private function throttle(Request $request): void
    {
        $key = 'session_link:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS_PER_MINUTE)) {
            Response::html(
                '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8">'
                . '<title>درخواست بیش از حد</title></head><body style="font-family:sans-serif;padding:2rem">'
                . '<h1>تعداد درخواست‌ها بیش از حد مجاز است</h1><p>چند دقیقه صبر کنید و دوباره تلاش کنید.</p>'
                . '</body></html>',
                429
            );
        }
        RateLimiter::hit($key, 60);
    }
}
