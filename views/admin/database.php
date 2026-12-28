<?php
/**
 * @var array $applied  migrations already run
 * @var array $pending  migration names on disk that this database has not run
 * @var array $tables   tables currently present
 */
?>
<div class="page-head">
  <h1 class="page-title">دیتابیس</h1>
  <p class="page-sub">
    اجرای مهاجرت‌های دیتابیس بدون نیاز به خط فرمان. فقط فایل‌های موجود در
    <code dir="ltr">database/migrations</code> اجرا می‌شوند و هیچ دستور SQL دیگری پذیرفته نمی‌شود.
  </p>
</div>

<div class="detail-grid">
  <section class="glass detail-card detail-card--wide" id="migrationPanel">
    <h2 class="detail-card__title">مهاجرت‌های در انتظار</h2>

    <?php if ($pending === []): ?>
      <p class="page-sub" id="migrationEmpty">دیتابیس به‌روز است؛ مهاجرت تازه‌ای وجود ندارد. ✓</p>
    <?php else: ?>
      <p class="page-sub">
        <?= e(to_persian_digits((string) count($pending))) ?> مهاجرت هنوز روی این دیتابیس اجرا نشده است.
        تا زمانی که اجرا نشوند، قابلیت‌های مربوط به آن‌ها کار نمی‌کنند.
      </p>
      <ul class="migration-list" id="migrationPending">
        <?php foreach ($pending as $name): ?>
        <li class="migration-list__item migration-list__item--pending" dir="ltr"><?= e($name) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <div class="session-token__actions">
      <button type="button" class="btn btn--primary btn--sm" id="runMigrationsBtn"
              <?= $pending === [] ? 'disabled' : '' ?>>اجرای مهاجرت‌های در انتظار</button>
      <a href="<?= e(url('admin/database')) ?>" class="btn btn--ghost btn--sm">تازه‌سازی</a>
    </div>

    <p class="field__error migration-result" id="migrationResult"></p>
  </section>

  <section class="glass detail-card">
    <h2 class="detail-card__title">اجرا شده (<?= e(to_persian_digits((string) count($applied))) ?>)</h2>
    <ul class="migration-list">
      <?php foreach ($applied as $row): ?>
      <li class="migration-list__item" dir="ltr">
        <span><?= e($row['migration']) ?></span>
        <span class="migration-list__time"><?= e(substr((string) $row['ran_at'], 0, 16)) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="glass detail-card">
    <h2 class="detail-card__title">جدول‌ها (<?= e(to_persian_digits((string) count($tables))) ?>)</h2>
    <ul class="migration-list">
      <?php foreach ($tables as $table): ?>
      <li class="migration-list__item" dir="ltr"><?= e($table) ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
