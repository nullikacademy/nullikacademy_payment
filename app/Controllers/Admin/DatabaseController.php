<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\MigrationRunner;

/**
 * Applies pending database migrations from the admin panel.
 *
 * A cPanel account usually has no shell, so `php database/migrate.php` is
 * not available to the person who has to run it. This is the same runner
 * behind a page: it applies the repository's own migration files, in order,
 * and nothing else — it takes no SQL from the request, and the destructive
 * `fresh` path is CLI-only and not reachable here.
 *
 * It works without JavaScript on purpose. This page exists to rescue a
 * deployment whose database is behind its code, which is exactly the
 * situation where a stale cached script or an unrelated error in another
 * page's JS would leave the one button that matters doing nothing.
 *
 * Both routes sit behind AdminAuthMiddleware, and writes behind CSRF, so
 * this is no more exposed than the rest of the panel.
 */
final class DatabaseController extends Controller
{
    /** GET /admin/database */
    public function index(Request $request): never
    {
        $this->render();
    }

    /** POST /admin/database/migrate */
    public function migrate(Request $request): never
    {
        $wantsJson = $request->isAjax();

        // Verified here rather than through ensureCsrf(), which always answers
        // JSON: this arrives as an ordinary form post and must come back as
        // the page.
        if (!Csrf::verify($request)) {
            if ($wantsJson) {
                Response::error('توکن امنیتی نامعتبر است. صفحه را تازه‌سازی کنید.', 419);
            }
            $this->render(['type' => 'error', 'message' => 'توکن امنیتی نامعتبر است. صفحه را تازه‌سازی کنید و دوباره تلاش کنید.']);
        }

        $runner = new MigrationRunner();

        if ($runner->pending() === []) {
            $message = 'دیتابیس به‌روز است؛ مهاجرت تازه‌ای وجود ندارد.';
            if ($wantsJson) {
                Response::success(['applied' => []], $message);
            }
            $this->render(['type' => 'success', 'message' => $message]);
        }

        $result = $runner->run();

        Logger::audit('migrations_run', [
            'admin_id' => (new AuthService())->id(),
            'applied'  => $result['applied'],
            'failed'   => $result['failed']['migration'] ?? null,
        ]);

        if ($result['failed'] !== null) {
            // How far it got is reported either way: that is the difference
            // between a clear retry and a guess about the schema.
            $message = 'مهاجرت ' . $result['failed']['migration'] . ' با خطا متوقف شد: ' . $result['failed']['error'];
            if ($result['applied'] !== []) {
                $message .= ' (اجرا شده تا این لحظه: ' . implode('، ', $result['applied']) . ')';
            }

            if ($wantsJson) {
                Response::json([
                    'success' => false,
                    'message' => $message,
                    'data'    => ['applied' => $result['applied'], 'failed' => $result['failed']['migration']],
                ], 500);
            }
            $this->render(['type' => 'error', 'message' => $message]);
        }

        $message = count($result['applied']) . ' مهاجرت با موفقیت اجرا شد: ' . implode('، ', $result['applied']);
        if ($wantsJson) {
            Response::success(['applied' => $result['applied']], $message);
        }
        $this->render(['type' => 'success', 'message' => $message]);
    }

    /**
     * Render the page against the database's current state.
     *
     * Always re-read after a run, so what the page shows is what the
     * database says rather than what the previous request hoped.
     *
     * @param array{type:string,message:string}|null $flash
     */
    private function render(?array $flash = null): never
    {
        $runner = new MigrationRunner();

        $this->view('admin/database', [
            'title'   => 'دیتابیس | مدیریت',
            'admin'   => (new AuthService())->user(),
            'applied' => $runner->applied(),
            'pending' => $runner->pending(),
            'tables'  => $runner->tables(),
            'flash'   => $flash,
        ], 'admin/layouts/admin');
    }
}
