/* =====================================================================
   X-PRODUCTIONS — PAYMENT SCRIPT  (Member 4)
   Checkout and confirmation for customers, then the admin Payments and
   Bookings pages. INSTAPAY_PAYMENT_URL is the link customers pay through;
   check it belongs to the right person before going live.
   ===================================================================== */

const INSTAPAY_PAYMENT_URL = "https://ipn.eg/S/sandraosama77/instapay/7mc4ZU";

(function () {
  "use strict";

  const MAX_FILE_BYTES = 5 * 1024 * 1024;
  const ALLOWED_TYPES = ["image/png", "image/jpeg", "image/webp"];

  const el = (id) => document.getElementById(id);
  const { escapeHtml, plainText } = XP;      // plainText: for the tab title
  const fileSize = (bytes) => (bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(bytes / 1024)) + " KB");

  /* =====================  CHECKOUT  =====================
     Opening this page reserves the chosen tickets for 30 minutes. The server
     decides everything that matters: stock, prices, total and deadline. */
  const checkoutGrid = el("checkoutGrid");
  if (checkoutGrid) {
    const user = XP.store.getUser();
    const draft = XP.store.getDraft();
    const code = new URLSearchParams(location.search).get("code");   // an existing booking, from My Tickets or a reload
    const empty = el("checkoutEmpty");

    /* Nothing to pay for: say why, and where to go instead */
    const stop = (title, text, href, label) => {
      empty.innerHTML = `<h2>${title}</h2><p>${escapeHtml(text)}</p><a class="btn btn--primary btn--lg" href="${href}">${label}</a>`;
      empty.hidden = false;
    };
    const logIn = () => location.replace(`login.html?next=${encodeURIComponent("checkout.html" + location.search)}`);

    const load = async () => {
      if (!code && !(draft && draft.key)) { empty.hidden = false; return; }
      if (!user) { logIn(); return; }

      let booking;
      try {
        booking = code ? await XP.fetchBooking(code) : await XP.holdTickets(draft);
      } catch (error) {
        if (error.status === 401) logIn();
        else if (!error.status || error.status >= 500) { empty.hidden = false; XPUI.loadError(empty, () => location.reload()); }
        else if (code) stop("Booking not available", error.message, "my-tickets.html", "View My Tickets");
        else stop("Tickets not reserved", error.message, `booking.html?id=${encodeURIComponent(draft.eventId)}`, "Choose tickets again");
        return;
      }
      if (booking.status === "replaced") {
        stop("Reservation changed", "You changed this reservation, so there is nothing to pay here.", "my-tickets.html", "View My Tickets");
        return;
      }
      if (booking.status !== "held" && booking.status !== "expired") { location.replace("my-tickets.html"); return; }
      history.replaceState(null, "", `checkout.html?code=${encodeURIComponent(booking.code)}`);   // a reload shows the same hold
      show(booking, await XP.fetchEvent(booking.eventId).catch(() => null));
    };

    const show = (booking, event) => {
      checkoutGrid.hidden = false;
      document.title = `Checkout — ${plainText(booking.eventName)} — X-Productions`;

      /* Order summary, as the server reserved it */
      el("coEvent").innerHTML = `
        <div class="poster summary__thumb">${event && event.image ? `<img class="poster__img" data-fallback src="${XP.imageUrl(event.image, 300)}" alt="">` : ""}</div>
        <div><div class="summary__name">${booking.eventName}</div>
        <div class="summary__meta">${XP.formatDate(booking)} · ${booking.time}</div>
        <div class="summary__meta">${booking.venue}</div></div>`;
      el("coLines").innerHTML = booking.items.map((i) => `<div class="summary__line"><span>${i.qty} × ${i.name}</span><b>${XP.formatPrice(i.price * i.qty)}</b></div>`).join("");
      el("coTotal").textContent = XP.formatPrice(booking.total);
      el("payAmount").textContent = XP.formatPrice(booking.total);
      el("coCustomer").textContent = `Booking for ${user.name} (${user.email})`;
      el("coEdit").href = `booking.html?id=${encodeURIComponent(booking.eventId)}`;
      XPUI.drawIcons(checkoutGrid);
      XPUI.watchImages(checkoutGrid);

      const payBtn = el("payBtn");
      const payMsg = el("payMsg");

      /* Time left on the hold, counted from the server's answer (the device clock may be wrong) */
      const deadline = Date.now() + booking.secondsLeft * 1000;
      let timer = 0;
      const expired = () => {
        clearInterval(timer);
        el("holdTimer").textContent = "Your reservation has expired.";
        payBtn.disabled = true;
        payMsg.classList.add("step__status--warn");
        payMsg.textContent = "Don't transfer money now. If you already paid, upload your screenshot below: it will be reviewed, but the tickets are no longer guaranteed.";
        el("coEdit").textContent = "Book again";
      };
      const tick = () => {
        const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
        el("holdTime").textContent = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, "0")}`;
        if (left === 0) expired();
      };
      if (booking.status === "held") { timer = setInterval(tick, 1000); tick(); }
      else expired();

      /* Step 1: open the InstaPay payment link in a NEW tab */
      payBtn.addEventListener("click", () => {
        payMsg.classList.remove("step__status--warn");
        window.open(INSTAPAY_PAYMENT_URL, "_blank", "noopener,noreferrer");
        payMsg.textContent = "Payment page opened in a new tab. When you're done, come back here and upload your screenshot below.";
      });

      /* Step 2: choose / replace / remove the payment screenshot */
      const input = el("proofInput");
      const upload = el("upload");
      const preview = el("proofPreview");
      const errorBox = el("proofError");
      const submit = el("submitProof");
      let selected = null;
      let previewUrl = "";

      /* Show or clear the error text and mark the file input as invalid for assistive technology */
      function setProofError(message) {
        errorBox.textContent = message;
        if (message) input.setAttribute("aria-invalid", "true");
        else input.removeAttribute("aria-invalid");
      }

      function clearFile() {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = ""; selected = null;
        input.value = "";
        preview.hidden = true;
        upload.classList.remove("has-file");
        submit.disabled = true;
      }

      input.addEventListener("change", () => {
        const file = input.files && input.files[0];
        if (!file) return;                       // user cancelled the file dialog: keep what we had
        setProofError("");
        if (!ALLOWED_TYPES.includes(file.type)) {
          clearFile(); setProofError("Please choose an image file (PNG, JPG or WebP)."); return;
        }
        if (file.size > MAX_FILE_BYTES) {
          clearFile(); setProofError("That image is larger than 5 MB. Please choose a smaller screenshot."); return;
        }
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        selected = file;
        previewUrl = URL.createObjectURL(file);
        el("proofImg").src = previewUrl;
        el("proofName").textContent = file.name;
        el("proofSize").textContent = fileSize(file.size);
        preview.hidden = false;
        upload.classList.add("has-file");
        submit.disabled = false;
      });
      el("proofRemove").addEventListener("click", () => { setProofError(""); clearFile(); });

      /* Submit: send the screenshot; the booking then waits for admin approval */
      let submitting = false;                    // one upload at a time, however often it is clicked
      submit.addEventListener("click", async () => {
        if (submitting) return;
        if (!selected) { setProofError("Please choose your payment screenshot first."); return; }
        submitting = true;
        submit.disabled = true;
        setProofError("");
        const form = new FormData();
        form.append("screenshot", selected);
        try {
          await XPApi.post(`bookings/${encodeURIComponent(booking.code)}/proof`, form);
          XP.store.setLastBookingId(booking.code);
          XP.store.clearDraft();
          location.href = "confirmation.html";
        } catch (error) {
          submitting = false;
          submit.disabled = false;
          setProofError(error.status === 401 ? "You were signed out. Log in again in another tab, then submit." : error.message);
        }
      });
    };

    load();
  }

  /* =====================  CONFIRMATION  ===================== */
  const confirmBox = el("confirmation");
  if (confirmBox) {
    const code = XP.store.getLastBookingId();

    const show = (booking, event) => {
      if (!booking) {
        confirmBox.innerHTML = `
          <div class="confirm__inner">
            <h1>Nothing to confirm</h1>
            <p class="confirm__text">We couldn't find a recent booking.</p>
            <div class="confirm__actions confirm__actions--spaced"><a class="btn btn--primary btn--lg" href="events.html">Browse events</a></div>
          </div>`;
        return;
      }
      let title = "You're All Set!";
      let text = "We've received your payment proof. Your booking is waiting for approval — you'll see it in My Tickets once it's reviewed.";
      if (booking.status !== "pending") {
        text = "See My Tickets for the latest on this booking.";
      } else if (!booking.ticketsReserved) {
        title = "Payment proof received";
        text = "Your reservation had run out and these tickets are no longer held. An admin will review your payment; if no tickets are available, your money is refunded.";
      }
      const count = booking.quantity;
      confirmBox.innerHTML = `
        <div class="confirm__inner">
          <div class="confirm__icon">${XPUI.iconSvg("check")}</div>
          <h1>${title}</h1>
          <p class="confirm__text">${text}</p>
          <div class="card confirm__card">
            <div class="poster confirm__thumb">${event && event.image ? `<img class="poster__img" data-fallback src="${XP.imageUrl(event.image, 300)}" alt="">` : ""}</div>
            <div>
              <div class="confirm__name">${booking.eventName}</div>
              <div class="confirm__rows">
                <span>${XP.formatDate(booking)} · ${booking.time}</span>
                <span>${count} ticket${count === 1 ? "" : "s"} · <b>${XP.formatPrice(booking.total)}</b></span>
                <span>Booking <b>${booking.code}</b></span>
                <span class="confirm__status">${XP.statusChip(booking.status)}</span>
              </div>
            </div>
          </div>
          <div class="confirm__actions">
            <a class="btn btn--primary btn--lg" href="my-tickets.html">View My Tickets</a>
            <a class="btn btn--ghost btn--lg" href="events.html">Browse More Events</a>
          </div>
        </div>`;
      XPUI.watchImages(confirmBox);
    };

    const load = async () => {
      let booking = null;
      try {
        if (code) booking = await XP.fetchBooking(code);
      } catch (error) {
        // signed out, or someone else's: nothing to show
        if (![401, 403, 404].includes(error.status)) { XPUI.loadError(confirmBox, load, "confirm__inner"); return; }
      }
      show(booking, booking ? await XP.fetchEvent(booking.eventId).catch(() => null) : null);
    };
    load();
  }

  /* =====================  ADMIN: PAYMENTS  ===================== */
  const paymentList = el("paymentList");
  if (paymentList && XPAdmin.isAdmin) {
    const reviewedList = el("reviewedList");
    const dialog = el("rejectDialog");
    let rejectingCode = null;
    let busy = false;                       // one decision at a time

    /* The screenshot is read through the API, which lets only an admin see it */
    function proofHtml(b) {
      const url = `../api/admin/bookings/${encodeURIComponent(b.code)}/proof`;
      return `
        <a class="proof" href="${url}" target="_blank" rel="noopener">
          <img src="${url}" alt="Payment screenshot for booking ${b.code}" loading="lazy">
        </a>`;
    }

    function warnings(b) {
      return [
        b.sameScreenshotAs.length ? `The same screenshot was also sent for ${b.sameScreenshotAs.join(", ")}.` : "",
        !b.ticketsReserved ? "Sent after the reservation ran out: approving only works if tickets are still available."
          : b.late ? "Sent after the reservation ran out." : "",
        b.eventStarted ? "This event has already started." : ""
      ].filter(Boolean).map((text) => `<p class="pay-card__warn">${text}</p>`).join("");
    }

    function cardHtml(b) {
      return `
        <article class="pay-card" data-code="${b.code}">
          <div>${proofHtml(b)}</div>
          <div>
            <div class="pay-card__code">${b.code}</div>
            <h3 class="pay-card__name">${b.customer.name}</h3>
            <div class="pay-card__sub">${b.customer.email}</div>
            <dl class="pay-card__list">
              <div><dt>Event</dt><dd>${b.eventName} · ${XP.formatDate(b)}</dd></div>
              <div><dt>Tickets</dt><dd>${XP.ticketsText(b.items)}</dd></div>
              <div><dt>Total</dt><dd class="pay-card__total">${XP.formatPrice(b.total)}</dd></div>
            </dl>
            ${warnings(b)}
          </div>
          <div class="pay-card__actions">
            <button class="btn btn--ok" type="button" data-action="approve">Approve</button>
            <button class="btn btn--bad" type="button" data-action="reject">Reject</button>
          </div>
        </article>`;
    }

    function resultHtml(b) {
      let extra = "";
      if (b.status === "rejected") {
        extra = ` <small class="muted">${b.rejectionReason}</small>`;
        if (b.refundStatus === "due") extra += `<br><button class="link-btn" type="button" data-refund="${b.code}">Mark refund as sent</button>`;
        if (b.refundStatus === "refunded") extra += `<br><small class="muted">Refunded</small>`;
      }
      if (b.checkedInAt) extra = ` <small class="muted">Checked in</small>`;
      return XP.statusChip(b.status) + extra;
    }

    async function render() {
      let all;
      try {
        all = await XP.fetchAdminBookings();
      } catch (error) {
        XPUI.loadError(paymentList, render);
        return;
      }
      const pending = all.filter((b) => b.status === "pending");
      const reviewed = all.filter((b) => b.status !== "pending");
      el("pendingCount").textContent = `${pending.length} pending`;
      paymentList.innerHTML = pending.length
        ? pending.map(cardHtml).join("")
        : `<div class="empty-box"><b>All caught up</b><p>There are no payments waiting for review.</p></div>`;
      paymentList.querySelectorAll(".proof img").forEach((img) => img.addEventListener("error", () => {
        img.parentElement.outerHTML = `<p class="muted">Screenshot file not available.</p>`;
      }));
      reviewedList.innerHTML = reviewed.length
        ? reviewed.map((b) => `<tr><td class="mono">${b.code}</td><td>${b.customer.name}</td><td>${b.eventName}</td><td>${XP.formatPrice(b.total)}</td><td>${resultHtml(b)}</td></tr>`).join("")
        : `<tr><td colspan="5" class="table__empty">Nothing reviewed yet.</td></tr>`;
      XPAdmin.refreshBadge();
    }

    /* Sends one decision, then shows what the server now says. A second decision is refused there too. */
    async function decide(code, action, body, done) {
      if (busy) return;
      busy = true;
      try {
        await XPApi.post(`admin/bookings/${encodeURIComponent(code)}/${action}`, body);
        XPAdmin.toast(`${code} ${done}.`);
      } catch (error) {
        XPAdmin.toast(`${code}: ${error.message}`);
      }
      await render();
      busy = false;
    }

    paymentList.addEventListener("click", (e) => {
      const btn = e.target.closest("button[data-action]");
      if (!btn || busy) return;
      const code = btn.closest(".pay-card").dataset.code;
      if (btn.dataset.action === "approve") {
        decide(code, "approve", {}, "approved");
      } else {
        rejectingCode = code;
        el("rejectForm").reset();
        el("rejectCode").textContent = code;
        dialog.showModal();
      }
    });

    reviewedList.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-refund]");
      if (!btn) return;
      const code = btn.dataset.refund;
      if (window.confirm(`Have you sent the money for ${code} back through InstaPay? This only records it.`)) {
        decide(code, "refund", {}, "marked as refunded");
      }
    });

    el("rejectForm").addEventListener("submit", (e) => {
      e.preventDefault();
      const body = { reason: el("rejectReason").value, moneyReceived: el("rejectMoney").value === "yes" };
      dialog.close();
      decide(rejectingCode, "reject", body, "rejected");
    });
    el("rejectCancel").addEventListener("click", () => dialog.close());

    render();
  }

  /* =====================  ADMIN: BOOKINGS  ===================== */
  const bookingRows = el("bookingRows");
  if (bookingRows && XPAdmin.isAdmin) {
    const search = el("bookingSearch");
    const statusFilter = el("statusFilter");
    const eventFilter = el("eventFilter");
    const message = (html) => { bookingRows.innerHTML = `<tr><td colspan="7" class="table__empty">${html}</td></tr>`; };
    let latest = 0;                         // answers to older searches are ignored
    let typing;

    async function render() {
      const request = ++latest;
      let list;
      try {
        list = await XP.fetchAdminBookings({ q: search.value.trim(), status: statusFilter.value, eventId: eventFilter.value });
      } catch (error) {
        if (request !== latest) return;
        el("bookingCount").textContent = "";
        message(escapeHtml(error.message));
        return;
      }
      if (request !== latest) return;
      el("bookingCount").textContent = `${list.length} booking${list.length === 1 ? "" : "s"}`;
      if (!list.length) { message("No bookings match your filters."); return; }
      bookingRows.innerHTML = list.map((b) => `<tr>
          <td class="mono">${b.code}</td>
          <td><b>${b.customer.name}</b><br><small class="muted">${b.customer.email}</small></td>
          <td>${b.eventName}<br><small class="muted">${XP.formatDate(b)}</small></td>
          <td>${b.quantity}<br><small class="muted">${XP.ticketsText(b.items)}</small></td>
          <td>${XP.formatPrice(b.total)}</td>
          <td>${XP.statusChip(b.status)}</td>
          <td class="muted">${b.submittedAt ? new Date(b.submittedAt).toLocaleDateString("en-CA") : "—"}</td></tr>`).join("");
    }

    search.addEventListener("input", () => { clearTimeout(typing); typing = setTimeout(render, 250); });
    [statusFilter, eventFilter].forEach((c) => c.addEventListener("change", render));
    XP.loadAdminEvents().then(
      () => XP.EVENTS.filter((e) => !e.deleted || e.bookings).forEach((e) =>
        eventFilter.insertAdjacentHTML("beforeend", `<option value="${e.id}">${e.name}</option>`)),
      () => XPAdmin.toast("Event details couldn't be loaded. Reload the page to try again.")
    );
    render();
  }
})();
