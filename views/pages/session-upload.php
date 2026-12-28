<?php
/**
 * Customer-facing page behind a one-time session link.
 *
 * @var array  $order       order_number, first_name, tool_name only
 * @var string $state       form | success | expired
 * @var string $error       validation message to show above the form
 * @var string $support_url
 */
?>
<section class="success">
  <div class="container">
    <div class="success__card glass session-upload">

      <?php if ($state === 'success'): ?>
        <div class="success__check" aria-hidden="true">
          <svg viewBox="0 0 80 80" width="88" height="88">
            <circle cx="40" cy="40" r="36" fill="none" stroke="#22C55E" stroke-width="4" opacity="0.25"/>
            <circle class="success__ring" cx="40" cy="40" r="36" fill="none" stroke="#22C55E" stroke-width="4" stroke-linecap="round"/>
            <path class="success__tick" d="M25 41l11 11 20-22" fill="none" stroke="#22C55E" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </div>
        <h1 class="success__title">فایل نشست ذخیره شد</h1>
        <p class="success__msg">
          ممنون <?= e($order['first_name']) ?> عزیز؛ نشست جدید شما دریافت و رمزنگاری شد.
          همکاران ما فعال‌سازی اکانت را ادامه می‌دهند.
        </p>
        <div class="success__order">
          <span class="success__order-label">شماره سفارش</span>
          <span class="success__order-number" dir="ltr"><?= e($order['order_number']) ?></span>
        </div>
        <a href="<?= e($support_url) ?>" class="btn btn--primary btn--block" target="_blank" rel="noopener">
          <img src="<?= e(asset('images/telegram.svg')) ?>" alt="" width="22" height="22">
          ارتباط با پشتیبانی
        </a>

      <?php elseif ($state === 'expired'): ?>
        <h1 class="success__title">این لینک دیگر معتبر نیست</h1>
        <p class="success__msg">
          لینک بارگذاری نشست یک‌بار مصرف است و پس از استفاده یا پس از مهلت تعیین‌شده
          از کار می‌افتد. برای دریافت لینک تازه با پشتیبانی تماس بگیرید.
        </p>
        <div class="success__order">
          <span class="success__order-label">شماره سفارش</span>
          <span class="success__order-number" dir="ltr"><?= e($order['order_number']) ?></span>
        </div>
        <a href="<?= e($support_url) ?>" class="btn btn--primary btn--block" target="_blank" rel="noopener">
          <img src="<?= e(asset('images/telegram.svg')) ?>" alt="" width="22" height="22">
          درخواست لینک جدید از پشتیبانی
        </a>

      <?php else: ?>
        <h1 class="success__title">بارگذاری نشست <?= e($order['tool_name']) ?></h1>
        <p class="success__msg">
          <?= e($order['first_name']) ?> عزیز، برای ادامهٔ فعال‌سازی سفارش
          <span dir="ltr"><?= e($order['order_number']) ?></span>
          فایل نشست تازه را بارگذاری کنید.
        </p>

        <div class="session-panel">
          <div class="session-panel__head">
            <h2 class="session-panel__title">چطور فایل نشست را بگیرم؟</h2>
          </div>
          <ol class="session-steps">
            <li>با مرورگر <b>Google Chrome</b> در <span dir="ltr">chatgpt.com</span> وارد اکانت خود باشید.</li>
            <li>روی دکمهٔ زیر بزنید تا صفحهٔ نشست در تب جدید باز شود.</li>
            <li>آن صفحه را به صورت فایل ذخیره کنید و اینجا بارگذاری کنید، یا کل محتوای آن را کپی و در کادر پایین بچسبانید.</li>
          </ol>

          <a href="https://chatgpt.com/api/auth/session" class="btn btn--ghost btn--block" target="_blank" rel="noopener">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            باز کردن صفحهٔ نشست ChatGPT
          </a>

          <?php if ($error !== ''): ?>
          <p class="field__error session-upload__error" role="alert"><?= e($error) ?></p>
          <?php endif; ?>

          <form method="post" enctype="multipart/form-data" class="session-upload__form">
            <?= csrf_field() ?>

            <div class="field">
              <label class="field__label" for="sessionFile">فایل نشست (session.json)</label>
              <input type="file" id="sessionFile" name="session_file" class="input session-upload__file"
                     accept=".json,application/json,text/plain">
            </div>

            <div class="field">
              <label class="field__label" for="sessionText">یا محتوای نشست را اینجا بچسبانید</label>
              <textarea id="sessionText" name="session_text" class="input session-panel__textarea" dir="ltr"
                        rows="5" spellcheck="false"
                        placeholder='{"user":{...},"accessToken":"...","expires":"..."}'></textarea>
              <p class="field__help">این محتوا رمزنگاری‌شده نگهداری می‌شود و فقط برای فعال‌سازی اکانت شما استفاده می‌شود.</p>
            </div>

            <button type="submit" class="btn btn--primary btn--block">ذخیره نشست</button>
          </form>

          <p class="field__help session-upload__note">
            این لینک یک‌بار مصرف است؛ پس از ذخیره شدن فایل، دیگر باز نمی‌شود.
          </p>
        </div>
      <?php endif; ?>

    </div>
  </div>
</section>
