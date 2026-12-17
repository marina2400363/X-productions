/* =====================================================================
   X-PRODUCTIONS — LOGIN / REGISTER SCRIPT  (Member 3)
   Form validation, then the real registration and login through the PHP API.
   The server checks everything again; passwords are sent to it once and never
   stored in the browser. Needs data.js (XP.store), main.js and api.js.
   ===================================================================== */

(function () {
  "use strict";

  const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  /* ---------- small form helpers ---------- */
  function setError(input, message) {
    const box = document.getElementById(`${input.id}-error`);
    if (box) box.textContent = message || "";
    if (message) input.setAttribute("aria-invalid", "true");
    else input.removeAttribute("aria-invalid");
    return !message;
  }

  /* Each validator returns an error message, or "" when the value is fine */
  const rules = {
    name: (v) => (v.trim().length < 2 ? "Please enter your full name." : ""),
    email: (v) => (!v.trim() ? "Please enter your email address." : !EMAIL_PATTERN.test(v.trim()) ? "That email doesn't look right. Example: name@example.com" : ""),
    password: (v) => (!v ? "Please enter a password." : v.length < 8 ? "Use at least 8 characters." : ""),
  };

  /* Only allow redirecting to another page inside /pages (e.g. ?next=booking.html) */
  function nextPage(user) {
    const next = new URLSearchParams(location.search).get("next");
    if (next && /^[a-z-]+\.html(\?[\w=&%-]*)?$/i.test(next)) return next;
    return user.role === "admin" ? "../admin/dashboard.html" : "../index.html";
  }

  /* Sends the form, then redirects, or shows the server's messages under the fields */
  async function submit(form, path, data, showError) {
    const button = form.querySelector("[type='submit']");
    button.disabled = true;
    showError("");
    try {
      const { user } = await XPApi.post(path, data);
      form.reset();                                          // never keep the password around
      location.href = nextPage(user);
    } catch (error) {
      button.disabled = false;
      const names = Object.keys(error.fields || {}).filter((n) => form.elements[n]);
      names.forEach((n) => setError(form.elements[n], error.fields[n]));
      if (names.length) form.elements[names[0]].focus();
      else showError(error.message);
    }
  }

  /* Validate on blur so people get feedback as they go */
  function liveValidate(form, names) {
    names.forEach((n) => {
      const input = form.elements[n];
      input.addEventListener("blur", () => rules[n] && setError(input, rules[n](input.value)));
      input.addEventListener("input", () => input.hasAttribute("aria-invalid") && rules[n] && setError(input, rules[n](input.value)));
    });
  }

  const switchLink = document.querySelector(".auth__switch a");
  if (switchLink) switchLink.search = location.search;

  /* ---------- Login ---------- */
  const loginForm = document.getElementById("loginForm");
  if (loginForm) {
    const email = loginForm.elements.email;
    const password = loginForm.elements.password;
    const formError = document.getElementById("formError");
    liveValidate(loginForm, ["email", "password"]);

    loginForm.addEventListener("submit", (e) => {
      e.preventDefault();
      const okEmail = setError(email, rules.email(email.value));
      const okPass = setError(password, rules.password(password.value));
      formError.textContent = "";
      if (!okEmail || !okPass) {
        (okEmail ? password : email).focus();
        formError.textContent = "Please fix the highlighted fields.";
        return;
      }
      submit(loginForm, "auth/login", { email: email.value, password: password.value },
        (message) => { formError.textContent = message; });
    });

    document.getElementById("demoLogin").addEventListener("click", () => {
      email.value = XP.store.DEMO_USER.email;                // the password is still typed by hand
      setError(email, "");
      password.focus();
    });
  }

  /* ---------- Register ---------- */
  const registerForm = document.getElementById("registerForm");
  if (registerForm) {
    const f = registerForm.elements;
    const formError = document.getElementById("formError");
    liveValidate(registerForm, ["name", "email", "password"]);
    f.confirm.addEventListener("blur", () => setError(f.confirm, f.confirm.value !== f.password.value ? "The passwords don't match." : ""));

    registerForm.addEventListener("submit", (e) => {
      e.preventDefault();
      const results = [
        setError(f.name, rules.name(f.name.value)),
        setError(f.email, rules.email(f.email.value)),
        setError(f.password, rules.password(f.password.value)),
        setError(f.confirm, !f.confirm.value ? "Please repeat your password." : f.confirm.value !== f.password.value ? "The passwords don't match." : ""),
        setError(f.terms, f.terms.checked ? "" : "Please accept the terms to continue."),
      ];
      if (results.includes(false)) {
        registerForm.querySelector("[aria-invalid='true']").focus();
        return;
      }
      const data = { name: f.name.value, email: f.email.value, password: f.password.value,
        confirm: f.confirm.value, terms: f.terms.checked };
      submit(registerForm, "auth/register", data, (message) => { formError.textContent = message; formError.hidden = !message; });
    });
  }
})();
