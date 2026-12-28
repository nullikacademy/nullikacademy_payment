<?php
/** @var array $order @var array $history @var array $notes @var array $receipt @var array $statuses @var ?array $session_link @var bool $session_link_ready */
?>
<div class="page-head page-head--row">
  <div>
    <h1 class="page-title">سفارش <span dir="ltr"><?= e($order['order_number']) ?></span></h1>
    <p class="page-sub"><span class="badge badge--<?= e($order['status']) ?>"><?= e($statuses[$order['status']] ?? $order['status']) ?></span></p>
  </div>
  <div style="display:flex;gap:10px">
    <button class="btn btn--ghost btn--sm" id="deleteOrderBtn" data-delete-order="<?= (int) $order['id'] ?>" style="color:var(--danger);border-color:rgba(239,68,68,0.4)">حذف سفارش</button>
    <a href="<?= e(url('admin/orders')) ?>" class="btn btn--ghost btn--sm">بازگشت</a>
  </div>
</div>

<div class="detail-grid">
  <section class="glass detail-card">
    <h2 class="detail-card__title">اطلاعات مشتری و سفارش</h2>
    <dl class="detail-list">
      <div><dt>نام</dt><dd><?= e($order['first_name'] . ' ' . $order['last_name']) ?></dd></div>
      <div><dt>موبایل</dt><dd><span class="call-cell"><?= call_button($order['mobile']) ?><?= telegram_button($order['mobile']) ?><?= e(to_persian_digits($order['mobile'])) ?></span></dd></div>
      <div><dt>ابزار</dt><dd><?= e($order['tool_name']) ?></dd></div>
      <div><dt>پلن</dt><dd><?= e($order['plan_name']) ?></dd></div>
      <div><dt>مبلغ</dt><dd><?= e(money_irt((int) $order['price_irt'])) ?> تومان (<?= e(to_persian_digits((string) $order['price_usdt'])) ?> USDT)</dd></div>
      <div><dt>ایمیل</dt><dd dir="ltr"><?= e($order['email'] ?? '—') ?></dd></div>
      <?php if (in_array($order['mode_type'], ['email_password', 'session_id'], true)): ?>
      <div><dt>رمز عبور</dt><dd class="reveal" dir="ltr">
        <span class="reveal__masked" data-real="<?= e($order['password_plain']) ?>">••••••••</span>
        <button class="reveal__btn" type="button">نمایش</button>
      </dd></div>
      <?php endif; ?>
      <?php if ($order['mode_type'] === 'organization_id'): ?>
      <div><dt>شناسه سازمانی</dt><dd dir="ltr"><?= e($order['organization_id'] ?? '—') ?></dd></div>
      <?php endif; ?>
      <?php if ($order['mode_type'] === 'session_id'): ?>
      <div><dt>نشست ChatGPT</dt><dd><?= !empty($order['session_json']) ? 'ثبت شده ✓' : 'ثبت نشده (مشتری رد کرد)' ?></dd></div>
      <?php if ($order['session_expires']): ?>
      <div><dt>انقضای نشست</dt><dd dir="ltr"><?= e($order['session_expires']) ?></dd></div>
      <?php endif; ?>
      <?php endif; ?>
      <div><dt>تاریخ ثبت</dt><dd><?= e(to_persian_digits($order['created_at'])) ?></dd></div>
      <div><dt>IP</dt><dd dir="ltr"><?= e($order['ip_address'] ?? '—') ?></dd></div>
    </dl>
  </section>

  <section class="glass detail-card">
    <h2 class="detail-card__title">رسید پرداخت</h2>
    <?php if ($receipt): ?>
    <a href="<?= e(url('admin/receipts/' . $receipt['token'])) ?>" target="_blank" rel="noopener" class="receipt-thumb">
      <img src="<?= e(url('admin/receipts/' . $receipt['token'])) ?>" alt="رسید پرداخت">
    </a>
    <?php else: ?>
    <p class="page-sub">رسیدی بارگذاری نشده است.</p>
    <?php endif; ?>
  </section>

  <?php if ($order['mode_type'] === 'session_id'): ?>
  <section class="glass detail-card detail-card--wide">
    <h2 class="detail-card__title">توکن نشست ChatGPT</h2>
    <p class="page-sub">برای فعال‌سازی اکانت مشتری، این توکن را دانلود یا کپی کنید.
      <?php if ($order['session_expires']): ?>انقضا: <strong dir="ltr"><?= e($order['session_expires']) ?></strong><?php endif; ?>
    </p>
    <?php if (!empty($order['session_json'])): ?>
    <div class="session-token" id="sessionToken" data-filename="session-<?= e($order['order_number']) ?>.json">
      <textarea class="input session-token__area" dir="ltr" readonly rows="6" spellcheck="false"><?= e($order['session_json']) ?></textarea>
      <div class="session-token__actions">
        <button type="button" class="btn btn--ghost btn--sm" id="sessionCopyBtn">کپی</button>
        <button type="button" class="btn btn--primary btn--sm" id="sessionDownloadBtn">دانلود فایل JSON</button>
      </div>
    </div>
    <?php else: ?>
    <p class="page-sub">مشتری این مرحله را رد کرد؛ برای فعال‌سازی از ایمیل و رمز عبور استفاده کنید.</p>
    <?php endif; ?>

    <div class="session-request" id="sessionRequest" data-order="<?= (int) $order['id'] ?>">
      <h3 class="session-request__title">درخواست فایل نشست جدید از مشتری</h3>
      <p class="page-sub">
        یک لینک یک‌بار مصرف می‌سازد که مشتری با آن فایل <span dir="ltr">session.json</span> تازه را
        بارگذاری می‌کند. لینک پس از استفاده یا پس از <?= e(to_persian_digits((string) \App\Models\SessionLink::ttlHours())) ?> ساعت از کار می‌افتد.
      </p>

      <?php if ($session_link_ready): ?>
      <button type="button" class="btn btn--ghost btn--sm" id="sessionLinkBtn">ساخت لینک بارگذاری</button>
      <?php else: ?>
      <p class="field__error session-request__missing">
        این قابلیت هنوز روی دیتابیس نصب نشده است. روی سرور دستور
        <code dir="ltr">php database/migrate.php</code> را اجرا کنید.
      </p>
      <?php endif; ?>

      <div class="session-request__result" id="sessionLinkResult"<?= $session_link ? '' : ' hidden' ?>>
        <input type="text" class="input session-request__url" id="sessionLinkUrl" dir="ltr" readonly
               value="<?= $session_link ? e(url('session/' . $session_link['token'])) : '' ?>">
        <div class="session-token__actions">
          <button type="button" class="btn btn--ghost btn--sm" id="sessionLinkCopyBtn">کپی لینک</button>
          <a class="btn btn--ghost btn--sm" id="sessionLinkOpen" href="<?= $session_link ? e(url('session/' . $session_link['token'])) : '#' ?>" target="_blank" rel="noopener">باز کردن</a>
          <?= telegram_button($order['mobile'], 'ارسال لینک در تلگرام به') ?>
        </div>
        <p class="page-sub session-request__expiry" id="sessionLinkExpiry">
          <?= $session_link ? 'اعتبار لینک تا ' . e(to_persian_digits(substr((string) $session_link['expires_at'], 0, 16))) : '' ?>
        </p>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <section class="glass detail-card">
    <h2 class="detail-card__title">تغییر وضعیت</h2>
    <form id="statusForm" data-order="<?= (int) $order['id'] ?>">
      <select name="status" class="input">
        <?php foreach ($statuses as $key => $label): ?>
        <option value="<?= e($key) ?>" <?= $order['status'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="note" class="input" placeholder="یادداشت تغییر وضعیت (اختیاری)">
      <button type="submit" class="btn btn--primary btn--block">به‌روزرسانی وضعیت</button>
    </form>
  </section>

  <section class="glass detail-card">
    <h2 class="detail-card__title">یادداشت‌های داخلی</h2>
    <form id="noteForm" data-order="<?= (int) $order['id'] ?>">
      <textarea name="note" class="input" rows="3" placeholder="یادداشت جدید..."></textarea>
      <button type="submit" class="btn btn--ghost btn--sm">افزودن یادداشت</button>
    </form>
    <ul class="note-list" id="noteList">
      <?php foreach ($notes as $n): ?>
      <li class="note-item">
        <p><?= e($n['note']) ?></p>
        <span class="note-item__meta"><?= e($n['admin_name'] ?? 'ادمین') ?> · <?= e(to_persian_digits(substr($n['created_at'], 0, 16))) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="glass detail-card detail-card--wide">
    <h2 class="detail-card__title">تاریخچه وضعیت</h2>
    <ul class="timeline">
      <?php foreach ($history as $h): ?>
      <li class="timeline__item">
        <span class="timeline__dot"></span>
        <div>
          <strong><?= e($statuses[$h['to_status']] ?? $h['to_status']) ?></strong>
          <?php if ($h['note']): ?><p class="timeline__note"><?= e($h['note']) ?></p><?php endif; ?>
          <span class="timeline__time"><?= e(to_persian_digits(substr($h['created_at'], 0, 16))) ?></span>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
