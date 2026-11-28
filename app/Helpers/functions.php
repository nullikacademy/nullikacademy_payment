<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Env;

if (!function_exists('jalali_date')) {
    /** Convert a Gregorian timestamp to a Jalali date string (Y/m/d). */
    function jalali_date(?int $timestamp = null): string
    {
        $timestamp ??= time();
        $gy = (int) date('Y', $timestamp);
        $gm = (int) date('n', $timestamp);
        $gd = (int) date('j', $timestamp);

        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $gDaysInMonth[$gm - 1];
        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    }
}

if (!function_exists('site_text')) {
    /**
     * Editable site text. Reads the value stored by the admin "متن‌ها"
     * section (settings key text_{key}), falling back to the default.
     */
    function site_text(string $key, string $default = ''): string
    {
        $value = \App\Models\Setting::get('text_' . $key, null);
        return ($value === null || $value === '') ? $default : (string) $value;
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);
        return $path === '' ? $root : $root . '/' . ltrim($path, '/');
    }
}

if (!function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (!function_exists('e')) {
    /** HTML-escape a string to prevent XSS. */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        $base = rtrim((string) config('app.url', ''), '/');
        return $base . '/assets/' . ltrim($path, '/');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = rtrim((string) config('app.url', ''), '/');
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION['__old'][$key] ?? $default;
    }
}

if (!function_exists('money_irt')) {
    /** Format an IRT (Toman) amount with Persian thousands separators. */
    function money_irt(int|float $amount): string
    {
        return to_persian_digits(number_format((float) $amount, 0, '.', '،'));
    }
}

if (!function_exists('to_persian_digits')) {
    function to_persian_digits(string $value): string
    {
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        return str_replace($en, $fa, $value);
    }
}

if (!function_exists('to_english_digits')) {
    function to_english_digits(string $value): string
    {
        $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        return str_replace(array_merge($fa, $ar), array_merge($en, $en), $value);
    }
}

if (!function_exists('normalize_mobile')) {
    /** Normalize an Iranian mobile number to 09xxxxxxxxx format. */
    function normalize_mobile(string $mobile): string
    {
        $mobile = to_english_digits(trim($mobile));
        $mobile = preg_replace('/\D/', '', $mobile) ?? '';
        if (str_starts_with($mobile, '98')) {
            $mobile = '0' . substr($mobile, 2);
        } elseif (str_starts_with($mobile, '9') && strlen($mobile) === 10) {
            $mobile = '0' . $mobile;
        }
        return $mobile;
    }
}

if (!function_exists('mobile_to_e164')) {
    /** Convert 09xxxxxxxxx to +989xxxxxxxxx (IPPanel format). */
    function mobile_to_e164(string $mobile): string
    {
        $mobile = normalize_mobile($mobile);
        return '+98' . substr($mobile, 1);
    }
}

if (!function_exists('contact_mobile')) {
    /**
     * Normalize a stored mobile and confirm it is a usable Iranian number.
     * Returns null when it is missing or malformed, so the contact-button
     * helpers can render nothing rather than a dead link.
     */
    function contact_mobile(?string $mobile): ?string
    {
        $normalized = normalize_mobile((string) $mobile);
        return preg_match('/^09\d{9}$/', $normalized) === 1 ? $normalized : null;
    }
}

if (!function_exists('contact_button')) {
    /** Shared markup for the round contact buttons on admin screens. */
    function contact_button(string $modifier, string $href, string $title, string $icon, string $attrs = ''): string
    {
        return '<a class="contact-btn contact-btn--' . e($modifier) . '" href="' . e($href) . '"'
            . ' title="' . e($title) . '" aria-label="' . e($title) . '"'
            . ($attrs === '' ? '' : ' ' . $attrs) . '>' . $icon . '</a>';
    }
}

if (!function_exists('call_button')) {
    /**
     * Click-to-call button for an Iranian mobile number, for admin screens.
     *
     * The href uses E.164 (+98…) so desktop softphones and mobile dialers
     * both resolve it, while the number stays plain text next to it so it
     * can still be selected and copied.
     */
    function call_button(?string $mobile, string $label = 'تماس با'): string
    {
        $normalized = contact_mobile($mobile);
        if ($normalized === null) {
            return '';
        }

        $icon = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"'
            . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6'
            . ' 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81'
            . 'a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7'
            . 'A2 2 0 0 1 22 16.92z"/></svg>';

        return contact_button(
            'call',
            'tel:+98' . substr($normalized, 1),
            $label . ' ' . to_persian_digits($normalized),
            $icon
        );
    }
}

if (!function_exists('telegram_button')) {
    /**
     * Open a Telegram chat with the customer, resolved by phone number.
     *
     * Per Telegram's link spec the t.me form is `t.me/+<phone_number>`,
     * where the number is international digits with no separators. The
     * https form is used rather than `tg://resolve?phone=` so it still
     * opens in a browser when the desktop app is not registered.
     *
     * Telegram only finds the person if that number has an account and
     * their privacy settings allow being found by phone number.
     */
    function telegram_button(?string $mobile, string $label = 'پیام در تلگرام به'): string
    {
        $normalized = contact_mobile($mobile);
        if ($normalized === null) {
            return '';
        }

        // Telegram's own glyph, drawn in currentColor so it picks up the
        // button's theme instead of the brand-blue disc in telegram.svg.
        $icon = '<svg viewBox="0 0 48 48" width="16" height="16" fill="currentColor"'
            . ' aria-hidden="true" focusable="false">'
            . '<path d="M10.9 23.6l21.3-8.2c1-.4 1.9.2 1.6 1.7l-3.6 17.1c-.3 1.2-1 1.5-2 .9l-5.6-4.1-2.7 2.6'
            . 'c-.3.3-.6.6-1.2.6l.4-5.9 10.7-9.7c.5-.4-.1-.6-.7-.2L15.6 26 10 24.2c-1.2-.4-1.2-1.2.9-1.6z"/></svg>';

        return contact_button(
            'tg',
            'https://t.me/+98' . substr($normalized, 1),
            $label . ' ' . to_persian_digits($normalized),
            $icon,
            'target="_blank" rel="noopener noreferrer"'
        );
    }
}
