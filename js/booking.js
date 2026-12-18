/* =====================================================================
   X-PRODUCTIONS — TICKET SELECTION SCRIPT  (Member 3)
   pages/booking.html: choose ticket categories and quantities, see the
   total, then continue to checkout. The selection is saved as a "draft"
   (XP.store.setDraft); checkout.html then reserves it on the server.
   ===================================================================== */

(function () {
  "use strict";

  const root = document.getElementById("booking");
  if (!root) return;

  const MAX_PER_TIER = 8;
  const MAX_TOTAL = 10;

  const params = new URLSearchParams(location.search);
  const draft = XP.store.getDraft();
  const wanted = params.get("id") || (draft && draft.eventId);

  async function load() {
    try {
      const event = await XP.fetchEvent(wanted);     // null for unknown, hidden and deleted events
      show(event, event ? await ownHold(event) : null);
    } catch (error) {
      XPUI.loadError(root, load, "not-found");
    }
  }

  /* Tickets this customer already holds are still theirs to choose, so they count as available */
  async function ownHold(event) {
    if (!XP.store.getUser()) return null;
    const list = await XP.fetchBookings().catch(() => []);          // e.g. an admin account
    const hold = list.find((b) => b.status === "held" && b.eventId === event.id);
    if (!hold) return null;
    const held = {};
    hold.items.forEach((i) => { held[i.id] = i.qty; });
    event.tiers.forEach((t) => { t.remaining += held[t.id] || 0; });
    event.status = "on-sale";
    return held;
  }

  function show(event, held) {
    if (event && event.status === "sold-out") {
      root.innerHTML = `
      <div class="not-found">
        <h1>${event.name} is sold out</h1>
        <p>All tickets for this event have been taken.</p>
        <a class="btn btn--primary" href="events.html">Browse other events</a>
      </div>`;
      return;
    }

    if (!event) {
      document.title = "Event not found — X-Productions";
      root.innerHTML = `
      <div class="not-found">
        <h1>Choose an event first</h1>
        <p>Pick an event to see its tickets.</p>
        <a class="btn btn--primary" href="events.html">Browse events</a>
      </div>`;
      return;
    }

    /* Quantities per tier id: the choice being made, else what is already held, else one ticket. */
    const quantities = {};
    const maxFor = (tier) => Math.min(MAX_PER_TIER, tier.remaining);
    const firstOpen = event.tiers.find((t) => t.remaining > 0);
    event.tiers.forEach((t) => {
      const chosen = draft && draft.eventId === event.id ? draft.quantities : held;
      const wantedQty = chosen ? (chosen[t.id] || 0) : (t === firstOpen ? 1 : 0);
      quantities[t.id] = Math.min(wantedQty, maxFor(t));      // stock may have changed since the draft
    });

    const totalTickets = () => Object.values(quantities).reduce((a, b) => a + b, 0);
    /* The chosen tiers, for the summary */
    const items = () => event.tiers
      .filter((t) => quantities[t.id] > 0)
      .map((t) => ({ name: t.name, price: t.price, qty: quantities[t.id] }));

    document.title = `Tickets for ${XP.plainText(event.name)} — X-Productions`;

    root.innerHTML = `
    <nav class="crumb" aria-label="Breadcrumb">
      <a href="events.html">Events</a><span aria-hidden="true">/</span>
      <a href="event-details.html?id=${encodeURIComponent(event.id)}">${event.name}</a><span aria-hidden="true">/</span><span>Tickets</span>
    </nav>
    <h1 class="booking__title">Your tickets</h1>
    <ol class="steps" aria-label="Booking steps">
      <li class="steps__item steps__item--on">Your tickets</li><li class="steps__item">Checkout</li><li class="steps__item">All set</li>
    </ol>

    <div class="booking">
      <section aria-labelledby="tiersTitle">
        <h2 class="sr-only" id="tiersTitle">Choose ticket categories</h2>
        <div id="tierList">
          ${event.tiers.map((t) => `
              <div class="tq" data-tier="${t.id}">
                <div class="tq__info">
                  <div class="tq__name">${t.name}</div>
                  <div class="tq__note">${t.note}</div>
                  <div class="tq__left${t.low ? " tq__left--low" : ""}">${t.low ? `Only ${t.remaining} left` : `${t.remaining.toLocaleString("en-US")} left`}</div>
                </div>
                <div class="tq__price">${XP.formatPrice(t.price)}</div>
                <div class="qty" role="group" aria-label="Quantity for ${t.name}">
                  <button type="button" data-step="-1" aria-label="Fewer ${t.name} tickets">−</button>
                  <output aria-live="polite">0</output>
                  <button type="button" data-step="1" aria-label="More ${t.name} tickets">+</button>
                </div>
              </div>`).join("")}
        </div>
        <p class="booking__limit">Up to ${MAX_TOTAL} tickets per booking.</p>
      </section>

      <aside class="summary card" aria-label="Booking summary">
        <div class="summary__event">
          <div class="poster summary__thumb">${event.image ? `<img class="poster__img" data-fallback src="${XP.imageUrl(event.image, 300)}" alt="">` : ""}</div>
          <div>
            <div class="summary__name">${event.name}</div>
            <div class="summary__meta">${XP.formatDate(event)} · ${event.time}</div>
            <div class="summary__meta">${event.venue}</div>
          </div>
        </div>
        <div class="summary__lines" id="summaryLines"></div>
        <div class="summary__total"><span>Total</span><b id="summaryTotal">EGP 0</b></div>
        <button class="btn btn--primary btn--lg" id="continueBtn" type="button">Continue to checkout</button>
        <p class="summary__note" id="summaryNote"></p>
      </aside>
    </div>`;
    XPUI.watchImages(root);

    const continueBtn = document.getElementById("continueBtn");
    const note = document.getElementById("summaryNote");

    function update() {
      // Quantity steppers
      root.querySelectorAll(".tq").forEach((row) => {
        const tier = event.tiers.find((t) => t.id === row.dataset.tier);
        const qty = quantities[tier.id];
        row.classList.toggle("tq--has", qty > 0);
        row.querySelector("output").textContent = qty;
        row.querySelector('[data-step="-1"]').disabled = qty === 0;
        row.querySelector('[data-step="1"]').disabled = qty >= maxFor(tier) || totalTickets() >= MAX_TOTAL;
      });

      // Summary
      const list = items();
      document.getElementById("summaryLines").innerHTML = list.length
        ? list.map((i) => `<div class="summary__line"><span>${i.qty} × ${i.name}</span><b>${XP.formatPrice(i.price * i.qty)}</b></div>`).join("")
        : `<p class="summary__empty">No tickets selected yet.</p>`;
      document.getElementById("summaryTotal").textContent = XP.formatPrice(list.reduce((sum, i) => sum + i.price * i.qty, 0));
      continueBtn.disabled = list.length === 0;
      note.textContent = totalTickets() >= MAX_TOTAL ? `You've reached the limit of ${MAX_TOTAL} tickets.` : "";
    }

    document.getElementById("tierList").addEventListener("click", (e) => {
      const btn = e.target.closest("button[data-step]");
      if (!btn || btn.disabled) return;
      const tier = event.tiers.find((t) => t.id === btn.closest(".tq").dataset.tier);
      quantities[tier.id] = Math.max(0, Math.min(maxFor(tier), quantities[tier.id] + Number(btn.dataset.step)));
      update();
    });

    continueBtn.addEventListener("click", () => {
      if (totalTickets() === 0) return;
      XP.store.setDraft({ eventId: event.id, quantities: Object.assign({}, quantities), key: XP.newRequestKey() });
      // Checkout needs to know who is booking, so ask guests to log in first and bring them back
      location.href = XP.store.getUser() ? "checkout.html" : "login.html?next=checkout.html";
    });

    update();
  }

  load();
})();

/* =====================================================================
   MY TICKETS  (pages/my-tickets.html)
   The signed-in customer's bookings from the server. Only an approved booking
   has a QR ticket; one QR admits everyone on the booking.
   ===================================================================== */
(function () {
  "use strict";

  const root = document.getElementById("myTickets");
  if (!root) return;

  const FILTERS = [["all", "All"], ["approved", "Approved"], ["pending", "Pending Approval"], ["rejected", "Rejected"]];
  let filter = "all";
  let bookings = [];
  let notice = "";               // why there is nothing to list, when the account can't book
  let eventsFailed = false;      // bookings are still shown if event details can't be loaded

  const user = XP.store.getUser();
  if (!user) {
    root.innerHTML = `
      <div class="gate">
        <h2>Log in to see your tickets</h2>
        <p>Your bookings and tickets appear here once you're signed in.</p>
        <a class="btn btn--primary btn--lg" href="login.html?next=my-tickets.html">Log in</a>
        <p>No account yet? <a class="gate__link" href="register.html">Create one</a></p>
      </div>`;
    return;
  }

  const locked = (text) => `<div class="ticket__qr"><div class="ticket__locked">${XPUI.iconSvg("lock")}</div><div>${text}</div></div>`;
  const message = (text, bad) => `<p class="ticket__msg${bad ? " ticket__msg--bad" : ""}">${text}</p>`;
  const payLink = (b, label) => `<a class="gate__link" href="checkout.html?code=${encodeURIComponent(b.code)}">${label}</a>`;
  const clock = (iso, options) => new Date(iso).toLocaleString("en-GB", options);

  /* The right-hand side and the note under a ticket, for each booking status */
  function stateHtml(b) {
    if (b.status === "approved") {
      const people = `${b.quantity} ${b.quantity === 1 ? "person" : "people"}`;
      return {
        side: `<div class="ticket__qr"><div class="ticket__qr-box"><img src="../api/bookings/${encodeURIComponent(b.code)}/qr" alt="QR ticket for booking ${b.code}"></div><div><b class="ticket__code">${b.code}</b><br>Admits ${people} · show at the gate</div></div>`,
        note: b.checkedInAt ? message(`Already used: checked in on ${clock(b.checkedInAt, { dateStyle: "medium", timeStyle: "short" })}.`) : ""
      };
    }
    if (b.status === "rejected") {
      const next = { due: "A refund is due: your money will be sent back through InstaPay.",
        refunded: "Your money has been refunded through InstaPay.", none: "You can book again with a clearer payment screenshot." };
      return { side: locked("No ticket issued"),
        note: message(`Payment not approved: ${b.rejectionReason}. ${next[b.refundStatus]}`, true) };
    }
    if (b.status === "held") {
      return { side: locked("Pay to get your ticket"),
        note: message(`Tickets reserved until ${clock(b.heldUntil, { hour: "2-digit", minute: "2-digit" })}. ${payLink(b, "Finish payment")}`) };
    }
    if (b.status === "expired") {
      return { side: locked("No ticket issued"),
        note: message(`Your reservation expired, so don't transfer money now. Already paid? ${payLink(b, "Upload your screenshot")}`, true) };
    }
    return { side: locked("Your QR ticket appears here after approval"),
      note: message(b.ticketsReserved
        ? "We're reviewing your payment proof. This is not a valid ticket yet."
        : "Your payment arrived after the reservation ran out, so these tickets are not held. It's being reviewed; if none are available you'll be refunded.") };
  }

  function ticketHtml(b) {
    const event = XP.getEvent(b.eventId);        // null when the event is deleted or hidden
    const st = XP.STATUS[b.status];
    const { side, note } = stateHtml(b);

    return `
      <article class="ticket" aria-label="${b.eventName}, ${st.label}">
        <div class="poster ticket__poster">
          ${event && event.image ? `<img class="poster__img" data-fallback src="${XP.imageUrl(event.image, 500)}" alt="">` : ""}
          <span class="ticket__status">${XP.statusChip(b.status)}</span>
        </div>
        <div class="ticket__main">
          <h2 class="ticket__name">${event ? `<a href="event-details.html?id=${encodeURIComponent(event.id)}">${b.eventName}</a>` : b.eventName}</h2>
          <div class="ticket__rows">
            <span>${XP.formatDate(b)} · ${b.time}</span><span>${b.venue}</span>
            <span>${XP.ticketsText(b.items)}</span>
            <span>Booking <b class="ticket__code">${b.code}</b></span>
          </div>
          <div class="ticket__foot"><span>${b.quantity} ticket${b.quantity === 1 ? "" : "s"}</span><b>${XP.formatPrice(b.total)}</b></div>
          ${note}
          ${event || eventsFailed ? "" : message("This event is no longer listed on the site.")}
        </div>
        ${side}
      </article>`;
  }

  function render() {
    const list = bookings.filter((b) => filter === "all" || b.status === filter);
    const counts = (s) => (s === "all" ? bookings.length : bookings.filter((b) => b.status === s).length);

    root.innerHTML = `
      <div class="tickets-head">
        <div><h1>My Tickets</h1><p>${XP.escapeHtml(user.name)} · ${XP.escapeHtml(user.email)}</p></div>
        <button class="btn btn--ghost btn--sm" id="signOut" type="button">Sign out</button>
      </div>
      <div class="ticket-filters" role="group" aria-label="Filter by status">
        ${FILTERS.map(([k, l]) => `<button type="button" data-filter="${k}" aria-pressed="${k === filter}">${l} (${counts(k)})</button>`).join("")}
      </div>
      ${list.length ? list.map(ticketHtml).join("") : `
        <div class="gate">
          <h2>${bookings.length ? "Nothing here" : "No tickets yet"}</h2>
          <p>${notice || (bookings.length ? "No bookings with this status." : "Book an event and it will appear here.")}</p>
          <a class="btn btn--primary" href="events.html">Browse events</a>
        </div>`}`;

    XPUI.watchImages(root);
    root.querySelector(".ticket-filters").addEventListener("click", (e) => {
      const btn = e.target.closest("button[data-filter]");
      if (btn) { filter = btn.dataset.filter; render(); }
    });
    document.getElementById("signOut").addEventListener("click", () => XPApi.signOut("../index.html"));
  }

  async function load() {
    try {
      bookings = await XP.fetchBookings();
    } catch (error) {
      if (error.status === 401) { location.replace("login.html?next=my-tickets.html"); return; }
      if (error.status !== 403) { XPUI.loadError(root, load); return; }
      notice = "Tickets are booked with a customer account.";
    }
    try {
      await XP.loadCatalogue();
      eventsFailed = false;
    } catch (error) {
      eventsFailed = true;          // posters and links are left out
    }
    render();
  }

  load();
})();
