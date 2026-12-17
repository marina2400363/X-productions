/* =====================================================================
   X-PRODUCTIONS — ADMIN SHELL SCRIPT
   Shared by EVERY admin page: builds the sidebar and top bar, offers a
   small toast, and runs the dashboard, event management and ticket scanner
   pages. (The Payments and Bookings pages are in payment.js.)
   Load order: data.js → main.js → api.js → admin.js → payment.js
   The server already refuses these pages to anyone who is not an admin.
   ===================================================================== */

const XPAdmin = (function () {
  "use strict";

  const body = document.body;
  const ROOT = body.dataset.root || "../";
  const PAGE = body.dataset.page || "";

  const LINKS = [
    { group: "Overview" },
    { key: "dashboard", label: "Dashboard", icon: "grid", href: "dashboard.html" },
    { group: "Manage" },
    { key: "events", label: "Events", icon: "calendar", href: "events.html" },
    { key: "bookings", label: "Users & Bookings", icon: "users", href: "bookings.html" },
    { key: "payments", label: "Payments", icon: "card", href: "payments.html", badge: true },
    { group: "Entry" },
    { key: "qr-scanner", label: "QR Scanner", icon: "qr", href: "qr-scanner.html" }
  ];

  function sidebarHtml(user) {
    const nav = LINKS.map((l) => l.group
      ? `<div class="admin__label">${l.group}</div>`
      : `<a class="admin__link" href="${l.href}"${l.key === PAGE ? ' aria-current="page"' : ""}><span data-icon="${l.icon}"></span>${l.label}${l.badge ? `<span class="admin__badge" id="adminBadge" hidden></span>` : ""}</a>`).join("");
    return `
      <a class="brand admin__brand" href="dashboard.html"><span class="brand__mark">${XPUI.LOGO_MARK}</span><span class="brand__name">X-Admin</span></a>
      <nav aria-label="Admin">${nav}</nav>
      <div class="admin__foot">
        <a class="admin__link" href="${ROOT}index.html"><span data-icon="external"></span>View customer site</a>
        <a class="admin__link" href="#" id="adminSignOut" role="button"><span data-icon="logout"></span>Sign out</a>
        <div class="admin__user"><b>${user ? XP.escapeHtml(user.name) : "Admin"}</b><small>Signed in as admin</small></div>
      </div>`;
  }

  /* ---------- build the shell ---------- */
  const user = XP.store.getUser();
  const isAdmin = !!user && user.role === "admin";
  const sidebar = document.getElementById("adminSidebar");
  const topbar = document.getElementById("adminTopbar");
  const main = document.getElementById("main");

  if (sidebar) sidebar.innerHTML = sidebarHtml(user);
  if (topbar) {
    topbar.innerHTML = `
      <button class="icon-btn admin__burger" id="adminBurger" type="button" aria-label="Open menu" aria-controls="adminSidebar"><span data-icon="menu"></span></button>`;
  }

  /* The server only sends these pages to an admin (admin/gate.php). This is a fallback message. */
  if (!isAdmin && main) {
    main.innerHTML = `
      <div class="empty-box">
        <b>Admin sign-in required</b>
        <p>Log in with an admin account to open this page.</p>
        <a class="btn btn--primary" href="${ROOT}pages/login.html">Go to login</a>
      </div>`;
  }

  const signOut = document.getElementById("adminSignOut");
  if (signOut) {
    signOut.addEventListener("click", (e) => {
      e.preventDefault();
      XPApi.signOut(`${ROOT}pages/login.html`);
    });
  }

  /* Mobile sidebar */
  const burger = document.getElementById("adminBurger");
  const scrim = document.getElementById("adminScrim");
  if (burger) {
    burger.addEventListener("click", () => body.classList.toggle("admin-nav-open"));
    if (scrim) scrim.addEventListener("click", () => body.classList.remove("admin-nav-open"));
    document.addEventListener("keydown", (e) => { if (e.key === "Escape") body.classList.remove("admin-nav-open"); });
  }
  XPUI.drawIcons(document);

  /* ---------- helpers for page scripts ---------- */
  let toastTimer;
  function toast(message) {
    let box = document.getElementById("adminToast");
    if (!box) {
      box = document.createElement("div");
      box.id = "adminToast"; box.className = "toast";
      box.setAttribute("role", "status"); box.setAttribute("aria-live", "polite");
      document.body.appendChild(box);
    }
    box.textContent = message;
    box.classList.add("toast--show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => box.classList.remove("toast--show"), 3500);
  }

  /* Pending payments in the sidebar; no count (undefined) hides the badge */
  function showBadge(count) {
    const badge = document.getElementById("adminBadge");
    if (!badge) return;
    badge.textContent = count;
    badge.hidden = count === undefined;
  }
  function refreshBadge() {
    if (!isAdmin) return;
    XP.fetchStatistics().then((s) => showBadge(s.pendingPayments), () => showBadge());
  }
  if (!document.getElementById("stats")) refreshBadge();     // the dashboard fills it from its own figures

  /* =====================================================================
     PAGE LOGIC — each block only runs when its page's elements exist
     ===================================================================== */

  const el = (id) => document.getElementById(id);

  /* ---------------------------------------------------------------
     DASHBOARD
     --------------------------------------------------------------- */
  if (isAdmin && el("stats")) {
    const stat = (label, value, sub, href) => `
      <${href ? `a href="${href}"` : "div"} class="stat">
        <span class="stat__label">${label}</span><b class="stat__value">${value}</b><span class="stat__sub">${sub}</span>
      </${href ? "a" : "div"}>`;

    const drawDashboard = (figures, bookings) => {
      showBadge(figures.pendingPayments);
      const hidden = XP.EVENTS.filter((e) => !e.deleted && e.status === "draft").length;
      el("stats").innerHTML =
        stat("Total events", figures.totalEvents, hidden ? `${hidden} hidden from customers` : "All visible", "events.html") +
        stat("Total bookings", figures.totalBookings, `${figures.approvedBookings} approved`, "bookings.html") +
        stat("Tickets sold", figures.ticketsSold.toLocaleString("en-US"), "From approved bookings") +
        stat("Revenue", XP.formatPrice(figures.revenue), figures.refundsDue ? `${figures.refundsDue} refund${figures.refundsDue === 1 ? "" : "s"} due` : "Approved payments") +
        stat("Pending approvals", figures.pendingPayments, figures.pendingPayments ? "Review payments →" : "Nothing waiting", "payments.html");

      /* Revenue by event: horizontal bars drawn with plain HTML/CSS */
      const byEvent = {};
      bookings.filter((b) => b.status === "approved").forEach((b) => {
        byEvent[b.eventId] = byEvent[b.eventId] || { name: b.eventName, total: 0 };
        byEvent[b.eventId].total += b.total;
      });
      const rows = Object.values(byEvent).sort((a, b) => b.total - a.total).slice(0, 6);
      el("revenueChart").innerHTML = rows.length ? rows.map((row, i) => `<div class="bar">
          <div class="bar__label"><span>${row.name}</span><b>${XP.formatPrice(row.total)}</b></div>
          <div class="bar__track"><div class="bar__fill${i === 0 ? " bar__fill--top" : ""}" style="width:${Math.max(3, (row.total / rows[0].total) * 100)}%"></div></div>
        </div>`).join("") : `<p class="muted">No approved bookings yet.</p>`;

      /* Bookings by status: one stacked bar + legend */
      const parts = [["approved", figures.approvedBookings], ["pending", figures.pendingPayments], ["rejected", figures.rejectedBookings]];
      const total = parts.reduce((n, [, count]) => n + count, 0) || 1;
      /* colours come from CSS classes; only the data-driven width stays inline */
      el("statusBar").innerHTML = parts.map(([k, n]) => n ? `<span class="segbar__${k}" style="width:${(n / total) * 100}%"></span>` : "").join("");
      el("statusLegend").innerHTML = parts.map(([k, n]) =>
        `<li><i class="legend__${k}"></i>${XP.STATUS[k].label}<b>${n}</b></li>`).join("");

      /* Latest bookings */
      el("latestRows").innerHTML = bookings.length ? bookings.slice(0, 5).map((b) =>
        `<tr><td class="mono">${b.code}</td><td>${b.customer.name}</td><td>${b.eventName}</td><td>${XP.formatPrice(b.total)}</td><td>${XP.statusChip(b.status)}</td></tr>`).join("")
        : `<tr><td colspan="5" class="table__empty">No bookings yet.</td></tr>`;
    };

    const loadDashboard = () => Promise.all([XP.fetchStatistics(), XP.fetchAdminBookings(), XP.loadAdminEvents()])
      .then(([figures, bookings]) => drawDashboard(figures, bookings), () => XPUI.loadError(el("stats"), loadDashboard));
    loadDashboard();
  }

  /* ---------------------------------------------------------------
     EVENT MANAGEMENT
     --------------------------------------------------------------- */
  if (isAdmin && el("eventRows")) {
    const rowsBox = el("eventRows");
    const dialog = el("eventDialog");
    const form = el("eventForm");
    const tierRows = el("tierRows");
    const errorBox = el("eventFormError");
    let editing = null;         // the event as it was when the form opened; null = adding
    let deleting = null;
    let busy = false;           // one request at a time: no double saves
    const saveButton = form.querySelector('[type="submit"]');
    const cancelButton = el("eventCancel");
    const addButton = el("addEvent");
    const deleteButton = el("deleteForm").querySelector('[type="submit"]');

    const tableMessage = (html) => { rowsBox.innerHTML = `<tr><td colspan="5" class="table__empty">${html}</td></tr>`; };

    /* Events and categories from the database, then the table */
    async function refresh() {
      try {
        const [cities] = await Promise.all([XP.loadCategories(), XP.loadAdminEvents()]);
        const select = el("fCategory");
        if (!select.options.length) {
          XP.CATEGORIES.forEach((c) => select.insertAdjacentHTML("beforeend", `<option value="${c.key}">${c.eventLabel}</option>`));
        }
        addButton.disabled = false;
        renderTable();
      } catch (error) {
        tableMessage(`Couldn't load the events. <button class="link-btn" type="button" data-retry>Try again</button>`);
      }
    }

    /* What to tell the admin when a change was not accepted */
    function explain(error) {
      if (error.status === 401 || error.status === 403) return "Your admin session has ended. Log in again in another tab, then retry.";
      if (error.status === 409 && /changed since/.test(error.message)) {
        return "This event changed since you opened it (perhaps a ticket was booked). Close this window and open Edit again to see the latest version.";
      }
      return Object.values(error.fields || {})[0] || error.message;
    }

    /* "8:00 PM" -> "20:00" (the time input uses 24-hour values) */
    function to24(text) {
      const m = /^(\d{1,2}):(\d{2})\s*(AM|PM)$/i.exec(text || "");
      if (!m) return "20:00";
      let h = Number(m[1]) % 12; if (m[3].toUpperCase() === "PM") h += 12;
      return String(h).padStart(2, "0") + ":" + m[2];
    }
    const availabilityOptions = (current) => [["on-sale", "On sale"], ["sold-out", "Sold out"], ["draft", "Hidden (draft)"]]
      .map(([v, l]) => `<option value="${v}"${v === current ? " selected" : ""}>${l}</option>`).join("");

    function renderTable() {
      rowsBox.innerHTML = XP.EVENTS.filter((e) => !e.deleted).map((e) => {
        const left = e.tiers.reduce((n, t) => n + t.remaining, 0);
        const tickets = e.tiers.length
          ? `${e.tiers.length} categor${e.tiers.length === 1 ? "y" : "ies"} · from ${XP.formatPrice(XP.minPrice(e))}<br><small class="muted">${left.toLocaleString("en-US")} left</small>`
          : "No ticket categories";
        return `<tr data-id="${e.id}">
          <td><b>${e.name}</b><br><small class="muted">${e.categoryLabel} · ${e.venue}</small></td>
          <td>${XP.formatDate(e)}<br><small class="muted">${e.time}</small></td>
          <td>${tickets}</td>
          <td><label class="sr-only" for="av-${e.id}">Availability of ${e.name}</label>
            <select class="field__input field__input--sm" id="av-${e.id}" data-availability>${availabilityOptions(e.status)}</select></td>
          <td class="row-actions"><button class="btn btn--ghost btn--sm" type="button" data-edit>Edit</button><button class="btn btn--bad btn--sm" type="button" data-delete>Delete</button></td>
        </tr>`;
      }).join("") || `<tr><td colspan="5" class="table__empty">No events yet. Add your first event.</td></tr>`;
    }
    /* ----- tier rows inside the form ----- */
    /* The tier's texts are already HTML-escaped, so they go into value="…" as they are */
    function addTierRow(tier) {
      const t = tier || { name: "", price: "", remaining: "", note: "" };
      const row = document.createElement("div");
      row.className = "tier-row";
      if (t.id) row.dataset.tierId = t.id;
      row.innerHTML = `
        <input class="field__input" aria-label="Category name" placeholder="Standard" value="${t.name}" data-f="name">
        <input class="field__input" aria-label="Price in EGP" type="number" min="1" step="1" placeholder="650" value="${t.price}" data-f="price">
        <input class="field__input" aria-label="Tickets available" type="number" min="0" step="1" placeholder="200" value="${t.remaining}" data-f="remaining">
        <input class="field__input" aria-label="Note" placeholder="Reserved seating" value="${t.note}" data-f="note">
        <button class="icon-btn" type="button" aria-label="Remove category" data-remove-tier><span data-icon="close"></span></button>`;
      tierRows.appendChild(row);
      XPUI.drawIcons(row);
    }
    el("addTier").addEventListener("click", () => addTierRow());
    tierRows.addEventListener("click", (e) => {
      if (!e.target.closest("[data-remove-tier]")) return;
      if (tierRows.children.length > 1) e.target.closest(".tier-row").remove();
      else errorBox.textContent = "An event needs at least one ticket category.";
    });

    function openForm(event) {
      editing = event || null;
      errorBox.textContent = "";
      el("eventDialogTitle").textContent = event ? "Edit event" : "Add event";
      form.reset();
      tierRows.innerHTML = "";
      if (event) {
        el("fName").value = XP.plainText(event.name);
        el("fArtist").value = XP.plainText(event.artist || "");
        el("fCategory").value = event.category;
        el("fDate").value = event.date;
        el("fTime").value = to24(event.time);
        el("fCity").value = XP.plainText(event.city);
        el("fVenue").value = XP.plainText(event.venue);
        el("fDescription").value = XP.plainText((event.description || []).join("\n\n"));
        el("fImage").value = XP.plainText(event.image || "");
        el("fStatus").value = event.status;
        event.tiers.forEach(addTierRow);
      } else {
        addTierRow({ name: "Standard", price: "", remaining: "", note: "" });
      }
      dialog.showModal();
      el("fName").focus();
    }

    /* aria-invalid marks the field the error message is about; it clears as soon as the user edits it */
    form.addEventListener("input", (e) => e.target.removeAttribute("aria-invalid"));

    function fail(message, field) {
      errorBox.textContent = message;
      if (field) { field.setAttribute("aria-invalid", "true"); field.focus(); }
    }
    /* The input a server message is about, e.g. "tiers.1.price" */
    function fieldFor(key) {
      const tier = /^tiers\.(\d+)\.(\w+)$/.exec(key || "");
      if (tier) return tierRows.children[tier[1]] && tierRows.children[tier[1]].querySelector(`[data-f="${tier[2]}"]`);
      return ["name", "artist", "category", "date", "time", "city", "venue", "description", "image", "status"].includes(key)
        ? form.elements[key] : null;
    }
    function setBusy(on) {
      busy = on;
      [saveButton, cancelButton, deleteButton, el("deleteCancel")].forEach((b) => { b.disabled = on; });
      saveButton.textContent = on ? "Saving…" : "Save event";
    }
    [dialog, el("deleteDialog")].forEach((d) => d.addEventListener("cancel", (e) => { if (busy) e.preventDefault(); }));

    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      if (busy) return;
      form.querySelectorAll("[aria-invalid]").forEach((i) => i.removeAttribute("aria-invalid"));
      errorBox.textContent = "";
      const f = form.elements;
      const name = f.name.value.trim();
      const venue = f.venue.value.trim();
      if (!name) return fail("Please enter the event name.", f.name);
      if (!f.date.value) return fail("Please choose the event date.", f.date);
      if (!venue) return fail("Please enter the venue.", f.venue);

      const tiers = [];
      for (const row of tierRows.children) {
        const get = (k) => row.querySelector(`[data-f="${k}"]`);
        const tierName = get("name").value.trim();
        const price = Number(get("price").value);
        const remaining = Number(get("remaining").value);
        if (!tierName) return fail("Every ticket category needs a name.", get("name"));
        if (!Number.isInteger(price) || price < 1) return fail(`"${tierName}": enter a price of at least 1 EGP (whole number).`, get("price"));
        if (get("remaining").value === "" || !Number.isInteger(remaining) || remaining < 0) return fail(`"${tierName}": tickets available must be 0 or more (whole number).`, get("remaining"));
        const tier = { name: tierName, price, remaining, note: get("note").value.trim() };
        if (row.dataset.tierId) tier.id = row.dataset.tierId;       // an existing category keeps its id
        tiers.push(tier);
      }
      if (!tiers.length) return fail("Add at least one ticket category.");

      /* The schedule, doors info, venue note and address are not on this form: the server keeps them */
      const body = {
        name, venue, artist: f.artist.value, category: f.category.value, city: f.city.value,
        date: f.date.value, time: f.time.value, description: f.description.value,
        image: f.image.value.trim(), status: f.status.value, tiers
      };
      const existing = editing;
      setBusy(true);
      try {
        if (existing) await XPApi.put(`admin/events/${existing.id}`, Object.assign(body, { version: existing.version }));
        else await XPApi.post("admin/events", body);
      } catch (error) {
        setBusy(false);
        const field = fieldFor(Object.keys(error.fields || {})[0]);
        const unsure = !error.status && !existing ? " Check the list before saving again, in case it was saved." : "";
        fail(explain(error) + unsure, field);
        if (error.status === 409 || !error.status) refresh();
        return;
      }
      setBusy(false);
      dialog.close();
      toast(existing ? `"${name}" updated.` : `"${name}" added.`);
      await refresh();
    });

    cancelButton.addEventListener("click", () => dialog.close());
    addButton.addEventListener("click", () => openForm(null));

    /* ----- table actions: edit, delete, availability ----- */
    rowsBox.addEventListener("click", (e) => {
      if (e.target.closest("[data-retry]")) { tableMessage("Loading events…"); refresh(); return; }
      const row = e.target.closest("tr[data-id]");
      if (!row || busy) return;
      const event = XP.getEvent(row.dataset.id);
      if (e.target.closest("[data-edit]")) openForm(event);
      if (e.target.closest("[data-delete]")) {
        deleting = event;
        const n = event.bookings;
        el("deleteText").textContent = `"${XP.plainText(event.name)}" will be removed from the customer site.` +
          (n ? ` Its ${n} booking${n === 1 ? "" : "s"} stay${n === 1 ? "s" : ""} on record.` : "");
        el("deleteDialog").showModal();
      }
    });
    rowsBox.addEventListener("change", async (e) => {
      const select = e.target.closest("[data-availability]");
      if (!select || busy) return;
      const event = XP.getEvent(select.closest("tr").dataset.id);
      const label = select.options[select.selectedIndex].text;
      busy = true;
      select.disabled = true;
      try {
        await XPApi.patch(`admin/events/${event.id}/status`, { status: select.value, version: event.version });
        toast(`Availability updated: ${label}.`);
      } catch (error) {
        toast(error.status === 409 ? "This event changed meanwhile. The list was reloaded; choose again." : explain(error));
        select.value = event.status;
      }
      await refresh();
      select.disabled = false;
      busy = false;
    });
    el("deleteCancel").addEventListener("click", () => el("deleteDialog").close());
    el("deleteForm").addEventListener("submit", async (e) => {
      e.preventDefault();                   // close the dialog only when the server has answered
      if (busy) return;
      setBusy(true);
      try {
        await XPApi.del(`admin/events/${deleting.id}`, { version: deleting.version });
        toast("Event deleted.");
      } catch (error) {
        toast(error.status === 409 ? "Not deleted: the event changed meanwhile. Check it and try again." : explain(error));
      }
      setBusy(false);
      el("deleteDialog").close();
      await refresh();
    });

    addButton.disabled = true;
    tableMessage("Loading events…");
    refresh();
  }
  /* ---------------------------------------------------------------
     TICKET SCANNER
     The server admits an approved booking once. The field takes the QR
     ticket's text (typed, pasted or from a handheld scanner) or the
     booking code.
     --------------------------------------------------------------- */
  if (isAdmin && el("scanForm")) {
    const input = el("codeInput");
    const resultBox = el("scanResult");
    const historyBox = el("scanHistory");
    const scanButton = el("scanForm").querySelector('[type="submit"]');
    const history = [];
    const LOOK = {
      valid: { icon: "check", chip: "chip--ok", title: "Valid ticket" },
      used: { icon: "clock", chip: "chip--warn", title: "Already used" },
      invalid: { icon: "close", chip: "chip--bad", title: "Invalid ticket" }
    };

    function describe(result, booking) {
      if (result === "admitted") return { type: "valid", detail: "Guest checked in. Let them through." };
      if (result === "already-used") {
        const when = new Date(booking.checkedInAt).toLocaleString("en-GB", { dateStyle: "medium", timeStyle: "short" });
        return { type: "used", detail: `Checked in on ${when}.` };
      }
      let detail = "This code doesn't match any booking.";
      if (booking) {
        detail = {
          approved: "This event was removed.",
          pending: "Payment is still pending approval — no valid ticket yet.",
          rejected: "Payment was rejected — no ticket was issued."
        }[booking.status] || "This booking was never paid — no ticket was issued.";
      }
      return { type: "invalid", detail };
    }

    function showResult(shown, type, detail, booking, title) {
      const look = LOOK[type];
      const who = booking ? `
        <dl class="result__list">
          <div><dt>Booking</dt><dd class="mono">${booking.code}</dd></div>
          <div><dt>Guest</dt><dd>${booking.customer.name}</dd></div>
          <div><dt>Event</dt><dd>${booking.eventName} · ${XP.formatDate(booking)}</dd></div>
          <div><dt>Admits</dt><dd>${booking.quantity} · ${XP.ticketsText(booking.items)}</dd></div>
        </dl>` : "";
      resultBox.className = `result result--${type}`;
      resultBox.innerHTML = `<div class="result__icon">${XPUI.iconSvg(look.icon)}</div><h2 class="result__title">${title || look.title}</h2><p>${detail}</p>${who}`;
      history.unshift(`<li><span class="mono">${booking ? booking.code : XP.escapeHtml(shown.slice(0, 16) || "—")}</span><span class="chip ${look.chip}">${title || look.title}</span></li>`);
      historyBox.innerHTML = history.slice(0, 8).join("");
    }

    el("scanForm").addEventListener("submit", async (e) => {
      e.preventDefault();
      if (scanButton.disabled) return;
      const typed = input.value.trim();
      /* a QR ticket is 32 lower-case hex characters; booking codes are upper case */
      const ticket = /^[0-9a-f]{32}$/i.test(typed) ? typed.toLowerCase() : typed.toUpperCase();
      if (!ticket) { showResult("", "invalid", "Type or paste a ticket code first.", null, "No code entered"); return; }
      scanButton.disabled = true;
      try {
        const { result, booking } = await XP.checkIn(ticket);
        const { type, detail } = describe(result, booking);
        showResult(ticket, type, detail, booking);
      } catch (error) {
        showResult(ticket, "invalid", XP.escapeHtml(error.message), null, "Not checked");   // no answer: scan again
      }
      scanButton.disabled = false;
      input.focus();
      input.select();
    });
  }

  return { toast, refreshBadge, isAdmin };
})();
