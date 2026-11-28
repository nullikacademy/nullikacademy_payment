/* Nullik Academy — Multi-step checkout engine */
(function () {
  "use strict";

  var EYE_SVG = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF_SVG = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

  var el = {};
  var current = 1;
  var totalSteps = 6;
  var plan = null;
  var tool = null;
  var resendTimer = null;
  var sessionUrl = "https://chatgpt.com/api/auth/session";
  var sessionFallback = false;

  function $(id) { return document.getElementById(id); }

  function cache() {
    el.modal = $("checkout");
    el.body = document.body;
    el.steps = Array.prototype.slice.call(el.modal.querySelectorAll(".cstep"));
    el.segs = Array.prototype.slice.call(el.modal.querySelectorAll(".progress-seg"));
    // step 1
    el.mobileInput = $("mobileInput");
    el.sendOtpBtn = $("sendOtpBtn");
    // step 2
    el.otpInputs = $("otpInputs");
    el.otpBoxes = Array.prototype.slice.call(el.otpInputs.querySelectorAll(".otp-box"));
    el.otpMobileLabel = $("otpMobileLabel");
    el.resendBtn = $("resendOtpBtn");
    el.editMobileBtn = $("editMobileBtn");
    el.countdown = $("otpCountdown");
    // step 3
    el.firstName = $("firstNameInput");
    el.lastName = $("lastNameInput");
    el.personalNext = $("personalNextBtn");
    // step 4
    el.accountTitle = $("accountTitle");
    el.email = $("emailInput");
    el.emailField = $("emailField");
    el.password = $("passwordInput");
    el.passwordField = $("passwordField");
    el.passwordToggle = $("passwordToggle");
    el.orgField = $("orgField");
    el.org = $("orgInput");
    el.sessionPanel = $("sessionPanel");
    el.sessionInput = $("sessionInput");
    el.openSessionBtn = $("openSessionBtn");
    el.sessionFallbackBtn = $("sessionFallbackBtn");
    el.sessionRevertRow = $("sessionRevertRow");
    el.sessionRevertBtn = $("sessionRevertBtn");
    el.accountNext = $("accountNextBtn");
    var step4 = el.modal.querySelector('[data-step="4"]');
    if (step4 && step4.getAttribute("data-session-url")) {
      sessionUrl = step4.getAttribute("data-session-url");
    }
    // step 5
    el.reviewCard = $("reviewCard");
    el.payNote = $("payNote");
    el.paidBtn = $("paidBtn");
    // step 6
    el.uploader = $("uploader");
    el.receiptInput = $("receiptInput");
    el.placeholder = $("uploaderPlaceholder");
    el.preview = $("receiptPreview");
    el.submitBtn = $("submitOrderBtn");
  }

  /* ---------- Navigation ---------- */
  function goto(step) {
    current = Math.max(1, Math.min(totalSteps, step));
    el.steps.forEach(function (s) {
      s.classList.toggle("is-active", Number(s.getAttribute("data-step")) === current);
    });
    el.segs.forEach(function (seg) {
      var n = Number(seg.getAttribute("data-seg"));
      seg.classList.toggle("is-active", n === current);
      seg.classList.toggle("is-done", n < current);
    });
    el.modal.querySelector(".checkout__dialog").scrollTop = 0;
  }

  function open(selectedPlan, selectedTool) {
    plan = selectedPlan; tool = selectedTool;

    sessionFallback = false;
    if (el.sessionInput) el.sessionInput.value = "";
    applyAccountMode();

    el.accountTitle.textContent = "اطلاعات حساب " + tool.name + " خود را وارد کنید";
    el.payNote.innerHTML = 'لطفا مبلغ <b class="pay-note__amount">' + plan.price_irt_formatted +
      ' تومان</b> به شماره کارت یا شماره شبای بالا واریز نمایید.';

    el.modal.classList.add("is-open");
    el.modal.setAttribute("aria-hidden", "false");
    el.body.classList.add("is-locked");

    if (NULLIK.state.verifiedMobile) {
      el.mobileInput.value = UI.toPersian(NULLIK.state.verifiedMobile);
      // Skip mobile+OTP; also skip name if we already know the customer.
      goto(NULLIK.state.userHasName ? 4 : 3);
    } else {
      goto(1);
    }
  }

  /* Trigger the primary action of the current step (keyboard Enter). */
  function primaryAction() {
    switch (current) {
      case 1: sendOtp(false); break;
      case 2: verifyOtp(); break;
      case 3: personalNext(); break;
      case 4: accountNext(); break;
      case 5: goto(6); break;
      case 6: if (!el.submitBtn.disabled) submitOrder(); break;
    }
  }

  function close() {
    el.modal.classList.remove("is-open");
    el.modal.setAttribute("aria-hidden", "true");
    el.body.classList.remove("is-locked");
  }

  /* ---------- Step 1: mobile ---------- */
  function validMobile(v) { return /^(?:0|98|\+98)?9\d{9}$/.test(v); }
  function normalizeMobile(v) {
    v = UI.toEnglish(v).replace(/\D/g, "");
    if (v.indexOf("98") === 0 && v.length === 12) v = "0" + v.slice(2);
    else if (v.charAt(0) === "9" && v.length === 10) v = "0" + v;
    return v;
  }

  function sendOtp(resend) {
    var raw = UI.toEnglish(el.mobileInput.value).replace(/\D/g, "");
    if (!validMobile(raw)) { UI.setError("mobileError", "شماره موبایل معتبر نیست."); return; }
    UI.setError("mobileError", "");
    var mobile = normalizeMobile(raw);
    var btn = resend ? el.resendBtn : el.sendOtpBtn;
    btn.disabled = true;

    API.post("send-otp", { mobile: mobile }).then(function (res) {
      btn.disabled = false;
      if (res.ok && res.data.success) {
        NULLIK.state.pendingMobile = mobile;
        el.otpMobileLabel.textContent = UI.toPersian(mobile);
        startCountdown(res.data.data.resend_cooldown || NULLIK.otp.cooldown);
        if (!resend) { goto(2); el.otpBoxes[0].focus(); }
        UI.toast("کد تأیید ارسال شد", "success");
        if (res.data.data.debug_code) UI.toast("کد تست: " + res.data.data.debug_code, "success");
      } else {
        UI.setError("mobileError", res.data.message || "خطا در ارسال کد.");
      }
    });
  }

  /* ---------- Step 2: OTP ---------- */
  function startCountdown(seconds) {
    clearInterval(resendTimer);
    var remaining = seconds;
    el.resendBtn.disabled = true;
    el.countdown.textContent = UI.toPersian(remaining);
    resendTimer = setInterval(function () {
      remaining--;
      el.countdown.textContent = UI.toPersian(remaining);
      if (remaining <= 0) { clearInterval(resendTimer); el.resendBtn.disabled = false; }
    }, 1000);
  }

  function otpValue() {
    return el.otpBoxes.map(function (b) { return UI.toEnglish(b.value); }).join("");
  }

  function verifyOtp() {
    var code = otpValue();
    if (code.length !== NULLIK.otp.length) return;
    API.post("verify-otp", { mobile: NULLIK.state.pendingMobile, code: code }).then(function (res) {
      if (res.ok && res.data.success) {
        el.otpInputs.classList.remove("is-error");
        el.otpInputs.classList.add("is-success");
        NULLIK.state.verifiedMobile = NULLIK.state.pendingMobile;
        var user = (res.data.data && res.data.data.user) || {};
        NULLIK.state.userHasName = !!user.has_name;
        if (user.has_name) {
          el.firstName.value = user.first_name || "";
          el.lastName.value = user.last_name || "";
        }
        UI.toast("شماره تأیید شد", "success");
        // Returning customers skip the name step and go straight to account.
        var nextStep = user.has_name ? 4 : 3;
        setTimeout(function () { goto(nextStep); }, 500);
      } else {
        el.otpInputs.classList.add("is-error");
        var msg = res.data.message || "کد نادرست است.";
        if (res.data.remaining != null) msg += " (" + UI.toPersian(res.data.remaining) + " تلاش باقی‌مانده)";
        UI.setError("otpError", msg);
        el.otpBoxes.forEach(function (b) { b.value = ""; b.classList.remove("is-filled"); });
        el.otpBoxes[0].focus();
        setTimeout(function () { el.otpInputs.classList.remove("is-error"); }, 600);
      }
    });
  }

  function initOtpBoxes() {
    el.otpBoxes.forEach(function (box, i) {
      box.addEventListener("input", function () {
        box.value = UI.toEnglish(box.value).replace(/\D/g, "").slice(0, 1);
        box.classList.toggle("is-filled", box.value !== "");
        UI.setError("otpError", "");
        if (box.value && i < el.otpBoxes.length - 1) el.otpBoxes[i + 1].focus();
        if (otpValue().length === NULLIK.otp.length) verifyOtp();
      });
      box.addEventListener("keydown", function (e) {
        if (e.key === "Backspace" && !box.value && i > 0) el.otpBoxes[i - 1].focus();
      });
      box.addEventListener("paste", function (e) {
        e.preventDefault();
        var text = UI.toEnglish((e.clipboardData || window.clipboardData).getData("text")).replace(/\D/g, "");
        el.otpBoxes.forEach(function (b, j) { b.value = text[j] || ""; b.classList.toggle("is-filled", !!text[j]); });
        if (text.length >= NULLIK.otp.length) verifyOtp();
      });
    });
  }

  /* ---------- Step 3: personal ---------- */
  function validateName(v) { return /^[؀-ۿ\sA-Za-z‌]+$/.test(v.trim()) && v.trim().length > 0; }
  function personalNext() {
    var ok = true;
    if (!validateName(el.firstName.value)) { UI.setError("firstNameError", "نام را به‌درستی وارد کنید."); ok = false; }
    else UI.setError("firstNameError", "");
    if (!validateName(el.lastName.value)) { UI.setError("lastNameError", "نام خانوادگی را به‌درستی وارد کنید."); ok = false; }
    else UI.setError("lastNameError", "");
    if (ok) goto(4);
  }

  /* ---------- Step 4: account ---------- */
  function validEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); }
  function isSessionPlan() { return !!plan && plan.mode_type === "session_id"; }

  /* Show the right field combination for the plan's account mode. */
  function applyAccountMode() {
    var org = plan.mode_type === "organization_id";
    var session = isSessionPlan() && !sessionFallback;
    var pwd = plan.mode_type === "email_password" || (isSessionPlan() && sessionFallback);

    if (el.emailField) el.emailField.hidden = session;   // pure session needs no email
    el.passwordField.hidden = !pwd;
    el.orgField.hidden = !org;
    if (el.sessionPanel) el.sessionPanel.hidden = !session;
    if (el.sessionRevertRow) el.sessionRevertRow.hidden = !(isSessionPlan() && sessionFallback);
  }

  /* Validate a pasted ChatGPT session blob and pull the email out of it. */
  function parseSession(text) {
    var raw = (text || "").trim();
    if (!raw) return { ok: false, message: "محتوای صفحهٔ نشست را وارد کنید." };
    var data;
    try { data = JSON.parse(raw); }
    catch (e) { return { ok: false, message: "محتوای واردشده JSON معتبر نیست. کل صفحه را دوباره کپی کنید." }; }
    if (!data || typeof data !== "object" || Array.isArray(data)) {
      return { ok: false, message: "محتوای نشست معتبر نیست." };
    }
    if (!data.accessToken && !data.user) {
      return { ok: false, message: "به‌نظر می‌رسد در ChatGPT وارد نشده‌اید. ابتدا لاگین کنید و دوباره تلاش کنید." };
    }
    return {
      ok: true,
      email: (data.user && data.user.email) ? String(data.user.email) : "",
      expires: data.expires || ""
    };
  }

  function accountNext() {
    if (isSessionPlan() && !sessionFallback) {
      var parsed = parseSession(el.sessionInput.value);
      if (!parsed.ok) { UI.setError("sessionError", parsed.message); return; }
      UI.setError("sessionError", "");
      buildReview();
      goto(5);
      return;
    }

    var ok = true;
    if (!validEmail(el.email.value.trim())) { UI.setError("emailError", "ایمیل معتبر نیست."); ok = false; }
    else UI.setError("emailError", "");

    if (plan.mode_type === "organization_id") {
      if (!el.org.value.trim()) { UI.setError("orgError", "شناسه سازمانی الزامی است."); ok = false; }
      else UI.setError("orgError", "");
    } else {
      if (el.password.value.length < 4) { UI.setError("passwordError", "رمز عبور حداقل ۴ کاراکتر باشد."); ok = false; }
      else UI.setError("passwordError", "");
    }
    if (ok) { buildReview(); goto(5); }
  }

  /* ---------- Step 5: review ---------- */
  function buildReview() {
    var rows = [
      ["ابزار", tool.name],
      ["پلن", plan.name],
      ["مدت", plan.duration]
    ];
    if (isSessionPlan() && !sessionFallback) {
      var parsed = parseSession(el.sessionInput.value);
      if (parsed.email) rows.push(["ایمیل", parsed.email]);
      rows.push(["__session__", ""]);
    } else {
      rows.push(["ایمیل", el.email.value.trim()]);
      if (plan.mode_type === "organization_id") rows.push(["شناسه سازمانی", el.org.value.trim()]);
      else rows.push(["__password__", el.password.value]);
    }

    var html = rows.map(function (r) {
      if (r[0] === "__password__") {
        return '<div class="review-row"><span>رمز عبور</span>' +
          '<span class="review-row__pwd"><span id="reviewPwd" data-real="' + escapeHtml(r[1]) + '">••••••••</span>' +
          '<button type="button" id="reviewPwdToggle" class="icon-btn" aria-label="نمایش رمز">' + EYE_SVG + '</button></span></div>';
      }
      if (r[0] === "__session__") {
        return '<div class="review-row"><span>روش حساب</span><span>توکن نشست ChatGPT ✓</span></div>';
      }
      return '<div class="review-row"><span>' + r[0] + "</span><span dir=\"auto\">" + escapeHtml(r[1]) + "</span></div>";
    }).join("");

    html += '<div class="review-row review-row--total"><span>مبلغ قابل پرداخت</span><span>' +
      plan.price_irt_formatted + " تومان</span></div>";

    el.reviewCard.innerHTML = html;

    var toggle = $("reviewPwdToggle");
    if (toggle) {
      toggle.addEventListener("click", function () {
        var span = $("reviewPwd");
        var shown = span.getAttribute("data-shown") === "1";
        span.textContent = shown ? "••••••••" : span.getAttribute("data-real");
        span.setAttribute("data-shown", shown ? "0" : "1");
        toggle.innerHTML = shown ? EYE_SVG : EYE_OFF_SVG;
      });
    }
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  /* ---------- Step 6: receipt ---------- */
  function handleFile(file) {
    if (!file) return;
    var allowed = ["image/jpeg", "image/png", "image/webp"];
    if (allowed.indexOf(file.type) === -1) { UI.setError("receiptError", "فرمت فایل مجاز نیست."); return; }
    if (file.size > 10 * 1024 * 1024) { UI.setError("receiptError", "حجم فایل بیش از ۱۰ مگابایت است."); return; }
    UI.setError("receiptError", "");

    var reader = new FileReader();
    reader.onload = function (e) {
      el.preview.src = e.target.result;
      el.preview.hidden = false;
      el.placeholder.hidden = true;
    };
    reader.readAsDataURL(file);

    var fd = new FormData();
    fd.append("receipt", file);
    fd.append("_token", NULLIK.csrf);
    el.submitBtn.disabled = true;
    el.uploader.classList.add("is-loading");

    API.upload("upload-receipt", fd).then(function (res) {
      el.uploader.classList.remove("is-loading");
      if (res.ok && res.data.success) {
        NULLIK.state.receiptToken = res.data.data.token;
        el.submitBtn.disabled = false;
        UI.toast("رسید بارگذاری شد", "success");
      } else {
        UI.setError("receiptError", res.data.message || "خطا در بارگذاری.");
      }
    });
  }

  function submitOrder() {
    if (!NULLIK.state.receiptToken) { UI.setError("receiptError", "ابتدا رسید را بارگذاری کنید."); return; }
    el.submitBtn.disabled = true;
    el.submitBtn.textContent = "در حال ثبت...";

    var payload = {
      plan_id: plan.id,
      mobile: NULLIK.state.verifiedMobile,
      first_name: el.firstName.value.trim(),
      last_name: el.lastName.value.trim(),
      receipt_token: NULLIK.state.receiptToken
    };
    if (isSessionPlan() && !sessionFallback) {
      payload.account_method = "session";
      payload.session_token = el.sessionInput.value.trim();
      var parsed = parseSession(el.sessionInput.value);
      if (parsed.email) payload.email = parsed.email;
    } else if (plan.mode_type === "organization_id") {
      payload.email = el.email.value.trim();
      payload.organization_id = el.org.value.trim();
    } else {
      if (isSessionPlan()) payload.account_method = "password";
      payload.email = el.email.value.trim();
      payload.password = el.password.value;
    }

    API.post("order/create", payload).then(function (res) {
      if (res.ok && res.data.success) {
        window.location.href = NULLIK.baseUrl + "/success/" + encodeURIComponent(res.data.data.order.order_number);
      } else {
        el.submitBtn.disabled = false;
        el.submitBtn.textContent = "ثبت نهایی سفارش";
        UI.toast(res.data.message || "خطا در ثبت سفارش", "error");
      }
    });
  }

  /* ---------- Copy buttons (bank card) ---------- */
  function initCopyButtons() {
    Array.prototype.forEach.call(document.querySelectorAll(".copy-btn"), function (btn) {
      btn.addEventListener("click", function () {
        UI.copy(btn.getAttribute("data-copy")).then(function () {
          btn.classList.add("is-copied");
          var old = btn.textContent; btn.textContent = "کپی شد";
          UI.toast("کپی شد", "success");
          setTimeout(function () { btn.classList.remove("is-copied"); btn.textContent = old; }, 1500);
        });
      });
    });
  }

  /* ---------- Bind ---------- */
  function bind() {
    el.sendOtpBtn.addEventListener("click", function () { sendOtp(false); });
    el.resendBtn.addEventListener("click", function () { sendOtp(true); });
    el.editMobileBtn.addEventListener("click", function () { clearInterval(resendTimer); goto(1); el.mobileInput.focus(); });
    el.mobileInput.addEventListener("input", function () {
      el.mobileInput.value = UI.toPersian(UI.toEnglish(el.mobileInput.value).replace(/\D/g, "").slice(0, 11));
    });
    initOtpBoxes();

    el.personalNext.addEventListener("click", personalNext);
    el.accountNext.addEventListener("click", accountNext);
    el.passwordToggle.addEventListener("click", function () {
      el.password.type = el.password.type === "password" ? "text" : "password";
    });

    if (el.openSessionBtn) {
      el.openSessionBtn.addEventListener("click", function () {
        window.open(sessionUrl, "_blank", "noopener");
      });
    }
    if (el.sessionFallbackBtn) {
      el.sessionFallbackBtn.addEventListener("click", function () {
        sessionFallback = true;
        applyAccountMode();
        UI.setError("sessionError", "");
        el.email.focus();
      });
    }
    if (el.sessionRevertBtn) {
      el.sessionRevertBtn.addEventListener("click", function () {
        sessionFallback = false;
        applyAccountMode();
        UI.setError("emailError", "");
        UI.setError("passwordError", "");
      });
    }

    el.paidBtn.addEventListener("click", function () { goto(6); });

    el.uploader.addEventListener("click", function () { el.receiptInput.click(); });
    el.uploader.addEventListener("keydown", function (e) { if (e.key === "Enter") el.receiptInput.click(); });
    el.receiptInput.addEventListener("change", function () { handleFile(el.receiptInput.files[0]); });
    ["dragover", "dragenter"].forEach(function (ev) {
      el.uploader.addEventListener(ev, function (e) { e.preventDefault(); el.uploader.classList.add("is-drag"); });
    });
    ["dragleave", "drop"].forEach(function (ev) {
      el.uploader.addEventListener(ev, function (e) { e.preventDefault(); el.uploader.classList.remove("is-drag"); });
    });
    el.uploader.addEventListener("drop", function (e) {
      if (e.dataTransfer.files.length) handleFile(e.dataTransfer.files[0]);
    });

    el.submitBtn.addEventListener("click", submitOrder);

    Array.prototype.forEach.call(el.modal.querySelectorAll("[data-prev]"), function (b) {
      b.addEventListener("click", function () { goto(current - 1); });
    });
    Array.prototype.forEach.call(el.modal.querySelectorAll("[data-checkout-close]"), function (b) {
      b.addEventListener("click", close);
    });
    document.addEventListener("keydown", function (e) {
      if (!el.modal.classList.contains("is-open")) return;
      if (e.key === "Escape") { close(); return; }
      if (e.key === "Enter") {
        var tag = (e.target.tagName || "").toLowerCase();
        if (tag === "textarea") return;            // allow newlines in textareas
        e.preventDefault();
        primaryAction();
      }
    });

    initCopyButtons();
  }

  function init() {
    if (!$("checkout")) return;
    cache();
    bind();
    window.Checkout = { open: open, close: close };
  }

  if (document.readyState !== "loading") init();
  else document.addEventListener("DOMContentLoaded", init);
})();
