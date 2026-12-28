<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Controller;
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
 * Both routes sit behind AdminAuthMiddleware, and the POST behind CSRF, so
 * this is no more exposed than the rest of the panel.
 */
final class DatabaseController extends Controller
{
    /** GET /admin/database */
    public function index(Request $request): never
    {
        $runner = new MigrationRunner();

        $this->view('admin/database', [
            'title'   => 'دیتابیس | مدیریت',
            'admin'   => (new AuthService())->user(),
            'applied' => $runner->applied(),
            'pending' => $runner->pending(),
            'tables'  => $runner->tables(),
        ], 'admin/layouts/admin');
    }

    /** POST /admin/database/migrate */
    public function migrate(Request $request): never
    {
        $this->ensureCsrf($request);

        $runner = new MigrationRunner();
        $pending = $runner->pending();

        if ($pending === []) {
            Response::success(['applied' => []], 'دیتابیس به‌روز است؛ مهاجرت تازه‌ای وجود ندارد.');
        }

        $result = $runner->run();
        $adminId = (new AuthService())->id();

        Logger::audit('migrations_run', [
            'admin_id' => $adminId,
            'applied'  => $result['applied'],
            'failed'   => $result['failed']['migration'] ?? null,
        ]);

        if ($result['failed'] !== null) {
            // The applied list still goes back: knowing how far it got is the
            // difference between a clear retry and a guess about the schema.
            Response::json([
                'success' => false,
                'message' => 'مهاجرت ' . $result['failed']['migration'] . ' با خطا متوقف شد: ' . $result['failed']['error'],
                'data'    => ['applied' => $result['applied'], 'failed' => $result['failed']['migration']],
            ], 500);
        }

        Response::success(
            ['applied' => $result['applied']],
            count($result['applied']) . ' مهاجرت با موفقیت اجرا شد.'
        );
    }
}
