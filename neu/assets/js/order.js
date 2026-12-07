/* ==================================================================
   Bestellseite – Speisekarte, Filter, Warenkorb und Checkout
   ================================================================== */

import { boot, formatPrice, RESTAURANT } from './app.js?v=20261207c';
import { t, onLangChange, apply, ALLERGENS, getLang } from './i18n.js?v=20261207c';
import { icon, emoji } from './icons.js?v=20261207c';
import { loadMenu, flatten, normalize, dishName, dishShort } from './menu-data.js?v=20261207c';

boot();

/* ------------------------------------------------------------------
   WooCommerce-Anbindung

   Die Seite läuft im Livebetrieb auf derselben Domain wie WordPress,
   deshalb genügen relative Pfade: Session-Cookie und Nonce gelten
   dann automatisch. Zum Testen gegen eine andere Domain kann am
   <body> ein Attribut data-woo-origin gesetzt werden.
   ------------------------------------------------------------------ */
const WOO_ORIGIN = document.body.dataset.wooOrigin || '';
const WOO = {
  store: `${WOO_ORIGIN}/wp-json/wc/store/v1`,
  checkout: `${WOO_ORIGIN}/checkout/`,
};

/* ------------------------------------------------------------------
   Zustand
   ------------------------------------------------------------------ */
const CART_KEY = 'fuku:cart';

/*
 * Bestell-IDs: Bei einfachen Produkten ist das die Produkt-ID, bei
 * variablen (Mittagsmenü, Fondue) die ID der gewählten Variante. Die
 * Store API nimmt beides über denselben Weg entgegen, deshalb ist der
 * Warenkorb durchgehend eine Map<bestellId, menge>.
 *
 * Menüs mit freier Auswahl (Vorspeise und Hauptgericht nach Wahl) tragen
 * die Auswahl im Schlüssel: „723|croquette-printemps-2p|boeuf-aux-legumes“.
 * Die Schlüssel sind deshalb durchgehend Zeichenketten.
 */
const state = {
  menu: null,
  dishes: [],
  byId: new Map(), // Gericht-ID  → Gericht
  byOrderId: new Map(), // Bestell-ID  → { dish, choice, options? }
  picks: new Map(), // Varianten-ID mit freier Auswahl → { dish, choice }
  cart: loadCart(),
  query: '',
  filters: new Set(),
  activeSection: '',
};

function loadCart() {
  try {
    const raw = JSON.parse(localStorage.getItem(CART_KEY) || '{}');
    return new Map(Object.entries(raw).map(([id, qty]) => [String(id), Number(qty)]).filter(([, q]) => q > 0));
  } catch {
    return new Map();
  }
}

function saveCart() {
  try {
    localStorage.setItem(CART_KEY, JSON.stringify(Object.fromEntries(state.cart)));
  } catch {
    /* Speicher kann blockiert sein – der Warenkorb lebt dann nur in dieser Sitzung */
  }
}

const cartCount = () => [...state.cart.values()].reduce((a, b) => a + b, 0);

/** Gericht mit freier Auswahl (z. B. Mittagsmenü „Plats chauds“)? */
const isConfigurable = (dish) => dish.choices?.length === 1 && Boolean(dish.choices[0].pick);

/**
 * Eintrag zu einer Bestell-ID. Menüs mit freier Auswahl stehen nicht
 * vorab in byOrderId, sondern werden beim ersten Zugriff aus dem Schlüssel
 * aufgelöst – und nur, wenn es jede gewählte Option noch gibt.
 */
function entryFor(orderId) {
  const known = state.byOrderId.get(orderId);
  if (known) return known;

  const [id, ...values] = String(orderId).split('|');
  const base = state.picks.get(id);
  if (!base || values.length !== base.choice.pick.length) return null;

  const options = base.choice.pick.map((group, i) => group.options.find((o) => o.value === values[i]));
  if (options.some((o) => !o)) return null;

  const entry = { ...base, options };
  state.byOrderId.set(orderId, entry);
  return entry;
}

/** Name einer festen Variante („Menü 1“) in der aktuellen Sprache. */
const choiceLabel = (choice) => (getLang() === 'fr' ? choice.label : choice.t?.[getLang()]) || choice.label;

/** Zusatzzeile im Warenkorb: gewählte Variante bzw. gewählte Gerichte. */
const entryLabel = (entry) => {
  if (entry.options) return entry.options.map((o) => dishName(o, getLang())).join(' · ');
  return entry.choice ? choiceLabel(entry.choice) : '';
};

const unitPrice = (orderId) => {
  const entry = entryFor(orderId);
  if (!entry) return 0;
  return entry.choice?.price ?? entry.dish.price;
};

const cartTotal = () =>
  [...state.cart.entries()].reduce((sum, [orderId, qty]) => sum + unitPrice(orderId) * qty, 0);

/** Alle Bestell-IDs eines Gerichts (mehrere bei Varianten). */
const orderIdsOf = (dish) => (dish.choices?.length ? dish.choices.map((c) => String(c.id)) : [String(dish.id)]);

/** Gesamtmenge eines Gerichts über alle seine Varianten und Zusammenstellungen. */
const dishQty = (dish) =>
  [...state.cart.entries()].reduce((n, [orderId, qty]) => n + (entryFor(orderId)?.dish === dish ? qty : 0), 0);

/* ------------------------------------------------------------------
   Hilfen
   ------------------------------------------------------------------ */
const esc = (s) =>
  String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];


/* ------------------------------------------------------------------
   Speisekarte rendern
   ------------------------------------------------------------------ */
function dishMarkup(dish) {
  const qty = dishQty(dish);
  const multiChoice = (dish.choices?.length ?? 0) > 1 || isConfigurable(dish);

  // Allergene erscheinen bewusst nur in der Detailansicht und in der
  // Legende – auf der Karte würden die Nummern nur Lärm erzeugen.
  const tags = [
    dish.popular ? `<span class="tag tag--pop">${emoji('star')}${esc(t('order.filterPopular'))}</span>` : '',
    dish.veg ? `<span class="tag tag--veg">${emoji('sprout')}${esc(t('order.filterVeg'))}</span>` : '',
    dish.spicy ? `<span class="tag tag--spicy">${emoji('flame')}${esc(t('order.filterSpicy'))}</span>` : '',
  ]
    .filter(Boolean)
    .join('');

  const src = dish.thumb || dish.image;
  const thumb = src
    ? `<img src="${esc(src)}" alt="" loading="lazy" decoding="async" width="82" height="82" />`
    : `<span class="dish__thumb--empty" aria-hidden="true">福</span>`;

  return `
    <article class="dish" data-dish="${dish.id}" data-in-cart="${qty > 0}">
      <button class="dish__main" type="button" data-detail="${dish.id}" aria-label="${esc(t('order.details'))}: ${esc(dishName(dish, getLang()))}">
        <span class="dish__thumb">${thumb}</span>
        <span class="dish__body">
          <span class="dish__title">
            ${dish.code ? `<span class="dish__code">${esc(dish.code)}</span>` : ''}
            <span>${esc(dishShort(dish, getLang()))}</span>
          </span>
          ${dish.description ? `<span class="dish__desc">${esc(dish.description.replace(/\n/g, ' · '))}</span>` : ''}
          ${tags ? `<span class="dish__tags">${tags}</span>` : ''}
        </span>
      </button>

      <div class="dish__side">
        <span class="dish__price">${formatPrice(dish.price)}</span>
        ${control(dish, qty, multiChoice)}
      </div>
    </article>`;
}

/** Rechte Bedienelemente einer Gerichtkarte. */
function control(dish, qty, multiChoice) {
  if (dish.orderable === false) {
    return `<span class="dish__note">${esc(t('order.notOrderable'))}</span>`;
  }

  // Mehrere Varianten: erst auswählen, dann in den Warenkorb.
  if (multiChoice) {
    return `<button class="btn btn--ghost dish__choose" type="button" data-detail="${dish.id}">
        ${qty > 0 ? `<span class="dish__chosen">${qty}</span>` : icon('plus')}
        <span>${esc(t('order.choose'))}</span>
      </button>`;
  }

  return stepperMarkup(orderIdsOf(dish)[0], dishShort(dish, getLang()), qty);
}

function stepperMarkup(orderId, label, qty) {
  return `
    <div class="stepper" data-stepper="${orderId}" data-qty="${qty}">
      <button class="stepper__minus" type="button" data-dec="${orderId}" aria-label="${esc(t('order.remove'))}">
        ${icon('minus')}
      </button>
      <span class="stepper__count" data-count="${orderId}" aria-live="polite">${qty}</span>
      <button type="button" data-inc="${orderId}" aria-label="${esc(t('order.addTo', { name: label }))}">
        ${icon('plus')}
      </button>
    </div>`;
}

function visibleDishes() {
  const q = normalize(state.query);
  const terms = q ? q.split(' ').filter(Boolean) : [];

  return state.dishes.filter((dish) => {
    if (state.filters.has('popular') && !dish.popular) return false;
    if (state.filters.has('veg') && !dish.veg) return false;
    if (state.filters.has('spicy') && !dish.spicy) return false;
    if (!terms.length) return true;
    return terms.every((term) => dish.haystack.includes(term));
  });
}

function renderMenu() {
  const root = $('[data-menu-root]');
  const allowed = new Set(visibleDishes().map((d) => d.id));

  if (!allowed.size) {
    root.innerHTML = `
      <div class="empty">
        <span class="empty__mark" aria-hidden="true">福</span>
        <h3>${esc(t('order.noResults'))}</h3>
        <p>${esc(t('order.noResultsText'))}</p>
        <button class="btn btn--ghost" type="button" data-reset-filters>${esc(t('order.reset'))}</button>
      </div>`;
    renderCatNav([]);
    return;
  }

  const sections = state.menu.sections
    .map((section) => {
      const groups = section.groups
        .map((group) => ({ ...group, items: group.items.filter((i) => allowed.has(i.id)) }))
        .filter((g) => g.items.length);
      return { ...section, groups };
    })
    .filter((s) => s.groups.length);

  root.innerHTML = sections
    .map((section) => {
      const n = section.groups.reduce((a, g) => a + g.items.length, 0);
      const groups = section.groups
        .map(
          (group) => `
          <div class="menu-group">
            ${group.label ? `<div class="menu-group__head"><h3>${esc(group.label[getLang()] || group.label.fr)}</h3></div>` : ''}
            <div class="dish-list">${group.items.map((item) => dishMarkup(state.byId.get(item.id))).join('')}</div>
          </div>`,
        )
        .join('');

      return `
        <section class="menu-section" id="${section.id}" data-section="${section.id}">
          <div class="menu-section__head">
            <h2>${esc(section.label[getLang()] || section.label.fr)}</h2>
            <span>${esc(t('order.dishCount', { n }))}</span>
          </div>
          ${groups}
        </section>`;
    })
    .join('');

  renderCatNav(sections);
  observeSections();
}

function renderCatNav(sections) {
  const rail = $('[data-cat-rail]');
  const pills = $('[data-cat-pills]');

  const links = sections
    .map((section) => {
      const n = section.groups.reduce((a, g) => a + g.items.length, 0);
      const name = esc(section.label[getLang()] || section.label.fr);
      return { id: section.id, name, n, icon: section.icon };
    });

  rail.innerHTML = links
    .map(
      (l) => `<li><a href="#${l.id}" data-cat-link="${l.id}">${emoji(l.icon)}<span>${l.name}</span>
        <span class="cat-rail__n">${l.n}</span></a></li>`,
    )
    .join('');

  pills.innerHTML = links
    .map((l) => `<a href="#${l.id}" data-cat-link="${l.id}">${emoji(l.icon)}<span>${l.name}</span></a>`)
    .join('');

  // Die Links sind neu – die gemerkte Auswahl gilt nicht mehr, sonst
  // bliebe nach dem Filtern keine Kategorie markiert.
  state.activeSection = '';
}

/* ------------------------------------------------------------------
   Scrollspy für die Kategorienavigation
   ------------------------------------------------------------------ */
let spyBound = false;
let spyLast = 0;
let spyTimer = null;

/**
 * Bestimmt die aktive Kategorie aus den Positionen der Abschnitte.
 *
 * Bewusst rechnerisch statt über einen IntersectionObserver: die Abschnitte
 * sind unterschiedlich hoch, und beim Sprung zu einem Anker soll sofort die
 * richtige Kategorie markiert sein – nicht erst nach der nächsten Bewegung.
 */
function updateSpy() {
  const sections = $$('[data-section]');
  if (!sections.length) return;

  // Sichtbarer Bereich unterhalb von Kopfzeile und Suchleiste.
  const header = document.querySelector('.header')?.offsetHeight ?? 68;
  const bar = document.querySelector('.order-bar')?.offsetHeight ?? 0;
  const top = header + bar;
  const bottom = window.innerHeight;

  // Aktiv ist die Kategorie, die den grössten Teil des Sichtfelds füllt.
  // Das kommt ohne getunte Schwellwerte aus und bleibt auch dann richtig,
  // wenn ein Abschnitt nur wenige Gerichte hat.
  let best = sections[0];
  let bestVisible = -Infinity;

  for (const section of sections) {
    const rect = section.getBoundingClientRect();
    const visible = Math.min(rect.bottom, bottom) - Math.max(rect.top, top);
    if (visible > bestVisible) {
      bestVisible = visible;
      best = section;
    }
  }

  setActiveSection(best.dataset.section);
}

/* Drosselung über die Uhr statt über requestAnimationFrame: In einem
   Hintergrund-Tab pausiert rAF, und die Kategorie bliebe dann falsch
   markiert, sobald der Tab wieder in den Vordergrund kommt. */
function onScroll() {
  const now = Date.now();
  clearTimeout(spyTimer);

  if (now - spyLast >= 100) {
    spyLast = now;
    updateSpy();
  } else {
    spyTimer = setTimeout(() => {
      spyLast = Date.now();
      updateSpy();
    }, 100);
  }
}

function observeSections() {
  updateSpy();
  if (spyBound) return;
  spyBound = true;

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
}

function setActiveSection(id) {
  if (state.activeSection === id) return;
  state.activeSection = id;

  $$('[data-cat-link]').forEach((link) => {
    const active = link.dataset.catLink === id;
    link.setAttribute('aria-current', String(active));
    if (active) revealPill(link);
  });
}

/**
 * Schiebt die aktive Pille in den sichtbaren Bereich der Kategorienleiste.
 *
 * `scrollIntoView({ inline: 'center' })` ist hier unbrauchbar: Es scrollt
 * auch dann, wenn die Pille längst sichtbar ist, und rechnet den Innenabstand
 * der Leiste nicht mit – die erste Pille landete dadurch angeschnitten links
 * ausserhalb des Bildschirms. Deshalb wird nur bei Bedarf und nur um die
 * fehlende Strecke gescrollt.
 */
function revealPill(link) {
  const rail = link.closest('.cat-pills');
  if (!rail) return;

  const gap = 16; // etwas Luft, damit die Pille nicht am Rand klebt
  const railBox = rail.getBoundingClientRect();
  const pillBox = link.getBoundingClientRect();

  const missingLeft = pillBox.left - railBox.left - gap;
  const missingRight = pillBox.right - railBox.right + gap;

  // Nur eine Richtung kann fehlen; der Browser begrenzt scrollBy selbst.
  if (missingLeft < 0) rail.scrollBy({ left: missingLeft, behavior: 'smooth' });
  else if (missingRight > 0) rail.scrollBy({ left: missingRight, behavior: 'smooth' });
}

/* ------------------------------------------------------------------
   Warenkorb
   ------------------------------------------------------------------ */
function cartMarkup(variant) {
  const closeBtn =
    variant === 'sheet'
      ? `<button class="icon-btn sheet__close" type="button" data-sheet-close aria-label="${esc(t('cart.close'))}">
           ${icon('close')}
         </button>`
      : '';

  return `
    <div class="cart">
      <div class="cart__head">
        <h2 id="sheet-cart-title">${esc(t('cart.title'))}</h2>
        <span class="cart__count" data-cart-count>0</span>
        <button class="cart__clear" type="button" data-cart-clear>${esc(t('cart.clear'))}</button>
        ${closeBtn}
      </div>

      <div class="cart__body" data-cart-body></div>

      <div class="cart__foot">
        <div class="cart__error" data-cart-error data-show="false"></div>
        <div class="cart__totals">
          <div class="is-total">
            <span>${esc(t('cart.total'))}</span>
            <span data-cart-total>${formatPrice(0)}</span>
          </div>
        </div>
        <button class="btn btn--brand btn--lg btn--block" type="button" data-checkout>
          <span>${esc(t('cart.checkout'))}</span>
          ${icon('arrow')}
        </button>
        <p class="cart__note">${esc(t('cart.note'))}</p>
      </div>
    </div>`;
}

function mountCarts() {
  $$('[data-cart-mount]').forEach((node) => {
    node.innerHTML = cartMarkup(node.dataset.cartMount);
  });
  renderCart();
}

function renderCart() {
  const count = cartCount();
  const total = cartTotal();

  $$('[data-cart-count]').forEach((el) => {
    el.textContent = String(count);
  });
  $$('[data-cart-total]').forEach((el) => {
    el.textContent = formatPrice(total);
  });

  const lines = cartLines();

  const body = lines.length
    ? lines
        .map(
          ({ orderId, dish, qty, label }) => `
          <div class="cart-line" data-line="${esc(orderId)}">
            <span class="cart-line__qty">${qty}×</span>
            <span class="cart-line__name">
              ${esc(dishShort(dish, getLang()))}
              ${label ? `<small>${esc(label)}</small>` : dish.code ? `<small>${esc(dish.code)}</small>` : ''}
            </span>
            <span class="cart-line__end">
              <span class="cart-line__ctrl">
                <button type="button" data-dec="${orderId}" aria-label="${esc(t('order.remove'))}">${icon('minus')}</button>
                <button type="button" data-inc="${orderId}" aria-label="${esc(t('order.add'))}">${icon('plus')}</button>
              </span>
              <span class="cart-line__price">${formatPrice(unitPrice(orderId) * qty)}</span>
            </span>
          </div>`,
        )
        .join('')
    : `<div class="cart__empty">
         ${icon('cart')}
         <strong>${esc(t('cart.empty'))}</strong>
         <p>${esc(t('cart.emptyText'))}</p>
       </div>`;

  $$('[data-cart-body]').forEach((el) => {
    el.innerHTML = body;
  });

  $$('[data-checkout]').forEach((btn) => {
    btn.disabled = !lines.length;
    btn.style.opacity = lines.length ? '' : '0.45';
    btn.style.pointerEvents = lines.length ? '' : 'none';
  });

  $$('[data-cart-clear]').forEach((btn) => {
    btn.hidden = !lines.length;
  });

  const bar = $('[data-cart-bar]');
  if (bar) {
    bar.dataset.show = String(count > 0);
    document.body.classList.toggle('has-cart-bar', count > 0);
  }
}

/** Warenkorbzeilen mit aufgelöstem Gericht und ggf. gewählter Variante. */
function cartLines() {
  return [...state.cart.entries()]
    .map(([orderId, qty]) => {
      const entry = entryFor(orderId);
      return { orderId, qty, ...(entry || {}), label: entry ? entryLabel(entry) : '' };
    })
    .filter((l) => l.dish);
}

/** Aktualisiert nur die betroffenen Elemente statt der ganzen Liste. */
function syncOrderId(orderId) {
  const qty = state.cart.get(orderId) || 0;

  $$(`[data-stepper="${orderId}"]`).forEach((stepper) => {
    stepper.dataset.qty = String(qty);
    const count = $(`[data-count="${orderId}"]`, stepper);
    if (!count) return;
    count.textContent = String(qty);
    count.classList.remove('bump');
    void count.offsetWidth; // Animation neu starten
    if (qty > 0) count.classList.add('bump');
  });

  // Karte des zugehörigen Gerichts nachziehen (bei Varianten die Summe).
  const dish = entryFor(orderId)?.dish;
  if (!dish) return;
  const total = dishQty(dish);

  $$(`[data-dish="${dish.id}"]`).forEach((card) => {
    card.dataset.inCart = String(total > 0);
    const badge = $('.dish__chosen', card);
    const chooser = $('.dish__choose', card);
    if (!chooser) return;
    if (total > 0) {
      if (badge) badge.textContent = String(total);
      else chooser.insertAdjacentHTML('afterbegin', `<span class="dish__chosen">${total}</span>`);
      $('svg', chooser)?.remove();
    } else if (badge) {
      badge.replaceWith(document.createRange().createContextualFragment(icon('plus')));
    }
  });
}

function setQty(orderId, qty) {
  const next = Math.max(0, Math.min(99, qty));
  if (next === 0) state.cart.delete(orderId);
  else state.cart.set(orderId, next);

  saveCart();
  syncOrderId(orderId);
  renderCart();
  if (next > 0) warmUpCheckout();
}

const addOne = (orderId) => {
  setQty(orderId, (state.cart.get(orderId) || 0) + 1);
  const entry = entryFor(orderId);
  if (entry) {
    const short = dishShort(entry.dish, getLang());
    const label = entryLabel(entry);
    showToast(t('order.added', { name: label ? `${short} · ${label}` : short }));
  }
};

const removeOne = (orderId) => setQty(orderId, (state.cart.get(orderId) || 0) - 1);

/* ------------------------------------------------------------------
   Toast
   ------------------------------------------------------------------ */
let toastTimer = null;

function showToast(message) {
  const toast = $('[data-toast]');
  if (!toast) return;
  $('[data-toast-text]', toast).textContent = message;
  toast.dataset.show = 'true';
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => {
    toast.dataset.show = 'false';
  }, 2200);
}

/* ------------------------------------------------------------------
   Overlays
   ------------------------------------------------------------------ */
let lastFocus = null;

function openSheet(name) {
  lastFocus = document.activeElement;
  $('[data-scrim]').dataset.open = 'true';
  $(`[data-sheet="${name}"]`).dataset.open = 'true';
  document.body.classList.add('is-locked');
  $(`[data-sheet="${name}"]`).querySelector('button, [href], input')?.focus();
}

function closeSheets() {
  $('[data-scrim]').dataset.open = 'false';
  $$('[data-sheet]').forEach((s) => {
    s.dataset.open = 'false';
  });
  document.body.classList.remove('is-locked');
  lastFocus?.focus();
}

function openDetail(id) {
  const dish = state.byId.get(id);
  if (!dish) return;

  const allergens = dish.allergens.length
    ? `<div class="detail__allergens">
         <h3>${esc(t('allergens.title'))}</h3>
         <ul>${dish.allergens
           .map((code) => {
             const base = parseInt(code, 10);
             const name = ALLERGENS[base]?.[getLang()];
             return `<li><b>${esc(code)}</b> ${esc(name || '')}</li>`;
           })
           .join('')}</ul>
       </div>`
    : '';

  $('[data-detail-body]').innerHTML = `
    <button class="sheet__x" type="button" data-sheet-close aria-label="${esc(t('cart.close'))}">${icon('close')}</button>
    ${dish.image ? `<div class="detail__media"><img src="${esc(dish.image)}" alt="${esc(dish.name)}" /></div>` : ''}
    <div class="detail__body">
      <h2 id="detail-title">${dish.code ? `<span class="dish__code">${esc(dish.code)}</span> ` : ''}${esc(dishName(dish, getLang()))}</h2>
      ${dish.description ? `<p class="detail__desc">${esc(dish.description)}</p>` : ''}
      ${isConfigurable(dish) ? pickMarkup(dish) : variantMarkup(dish)}
      ${allergens}
    </div>
    ${detailFoot(dish)}`;

  openSheet('detail');
}

/** Auswahlliste für Gerichte mit mehreren Varianten. */
function variantMarkup(dish) {
  if ((dish.choices?.length ?? 0) < 2) return '';

  return `
    <div class="variants">
      <h3>${esc(t('order.variants'))}</h3>
      ${dish.choices
        .map(
          (choice) => `
          <div class="variant">
            <span class="variant__label">
              ${esc(choiceLabel(choice))}
              ${
                choice.items?.length
                  ? `<small class="variant__items">${choice.items.map((i) => esc(dishName(i, getLang()))).join('<br />')}</small>`
                  : ''
              }
            </span>
            <span class="variant__price">${formatPrice(choice.price ?? dish.price)}</span>
            ${stepperMarkup(
              String(choice.id),
              `${dishShort(dish, getLang())} · ${choiceLabel(choice)}`,
              state.cart.get(String(choice.id)) || 0,
            )}
          </div>`,
        )
        .join('')}
    </div>`;
}

/**
 * Freie Auswahl, etwa Vorspeise und Hauptgericht beim Mittagsmenü.
 * Rubriken und Gerichte kommen aus den Attributen des Produkts in
 * WooCommerce – ändert das Restaurant dort die Auswahl, ändert sie sich
 * hier mit dem nächsten Abgleich.
 */
function pickMarkup(dish) {
  return dish.choices[0].pick
    .map(
      (group, i) => `
      <div class="variants" role="group" aria-label="${esc(dishName(group, getLang()))}">
        <h3>${esc(dishName(group, getLang()))}</h3>
        <div class="variant-picks">
          ${group.options
            .map(
              (option) => `<button class="chip" type="button" data-pick="${i}" data-value="${esc(option.value)}" aria-pressed="false">
                ${esc(dishName(option, getLang()))}
              </button>`,
            )
            .join('')}
        </div>
      </div>`,
    )
    .join('');
}

/** Aktuelle Auswahl im Detailfenster; null, solange eine Rubrik fehlt. */
function pickedValues(dish) {
  const body = $('[data-detail-body]');
  const values = dish.choices[0].pick.map(
    (group, i) => $(`[data-pick="${i}"][aria-pressed="true"]`, body)?.dataset.value,
  );
  return values.every(Boolean) ? values : null;
}

function selectPick(button) {
  const body = $('[data-detail-body]');
  $$(`[data-pick="${button.dataset.pick}"]`, body).forEach((b) => b.setAttribute('aria-pressed', String(b === button)));

  const add = $('[data-pick-add]', body);
  const dish = add && state.byId.get(Number(add.dataset.pickAdd));
  if (!dish) return;
  const complete = Boolean(pickedValues(dish));
  add.disabled = !complete;
  add.style.opacity = complete ? '' : '0.45';
  $('[data-pick-hint]', body).hidden = complete;
}

function addPicked(dishId) {
  const dish = state.byId.get(dishId);
  const values = dish && pickedValues(dish);
  if (!values) return;
  closeSheets();
  addOne([dish.choices[0].id, ...values].join('|'));
}

function detailFoot(dish) {
  if (isConfigurable(dish)) {
    return `<div class="detail__foot">
        <span class="price">${formatPrice(dish.choices[0].price ?? dish.price)}</span>
        <span class="detail__hint" data-pick-hint>${esc(t('order.pickHint'))}</span>
        <button class="btn btn--brand" type="button" data-pick-add="${dish.id}" disabled style="opacity: 0.45">
          ${icon('plus')}
          <span>${esc(t('order.add'))}</span>
        </button>
      </div>`;
  }

  if (dish.orderable === false) {
    return `<div class="detail__foot">
        <span class="price">${formatPrice(dish.price)}</span>
        <span class="detail__hint">${esc(t('order.notOrderableHint'))}</span>
      </div>`;
  }

  // Bei mehreren Varianten sitzen die Mengenknöpfe in der Auswahlliste.
  if ((dish.choices?.length ?? 0) > 1) {
    return `<div class="detail__foot">
        <span class="price">${formatPrice(dish.price)}</span>
        <span class="detail__hint">${esc(t('order.variants'))}</span>
      </div>`;
  }

  const orderId = orderIdsOf(dish)[0];
  return `<div class="detail__foot">
      <span class="price">${formatPrice(dish.price)}</span>
      ${stepperMarkup(orderId, dishShort(dish, getLang()), state.cart.get(orderId) || 0)}
    </div>`;
}

/* ------------------------------------------------------------------
   Checkout – Warenkorb an WooCommerce übergeben
   ------------------------------------------------------------------ */
/*
 * Jede Anfrage an WordPress dauert auf dem Server rund eine Sekunde. Darum:
 * - Die Nonce wird schon geholt, sobald etwas im Warenkorb liegt, und nicht
 *   erst beim Klick auf „Zur Kasse“.
 * - Leeren und alle Gerichte gehen in EINER Sammelanfrage (/batch) hinüber.
 *   Der Endpunkt reicht die Nonce nur weiter, wenn sie in jeder Teilanfrage
 *   selbst steht (am 7.12.2026 auf testss.store geprüft).
 *
 * Bewusst OHNE den Kopf „Cart-Token“: Mit ihm legt WooCommerce den
 * Warenkorb in einer eigenen Sitzung ab, für die der Browser kein Cookie
 * bekommt – ein neuer Besucher stünde auf /checkout/ mit leerem Warenkorb
 * da. Ohne ihn setzt WooCommerce sein Sitzungs-Cookie, und die Kasse sieht
 * genau diesen Warenkorb (am 6.12.2026 gegen fuku.lu geprüft).
 */
const NONCE_MAX_ALTER = 10 * 60 * 1000;
let wooCart = null; // { promise, zeit }

/** Serverwarenkorb abfragen: liefert Nonce und Anzahl der Artikel. */
function fetchWooCart({ frisch = false } = {}) {
  if (!frisch && wooCart && Date.now() - wooCart.zeit < NONCE_MAX_ALTER) return wooCart.promise;
  const promise = fetch(`${WOO.store}/cart`, { credentials: 'include' }).then(async (res) => {
    if (!res.ok || !(res.headers.get('content-type') || '').includes('json')) {
      throw new Error(`Store API antwortet nicht richtig (${res.status})`);
    }
    const data = await res.json();
    return { nonce: res.headers.get('nonce') || '', items: Number(data.items_count) || 0 };
  });
  wooCart = { promise, zeit: Date.now() };
  promise.catch(() => {
    if (wooCart?.promise === promise) wooCart = null;
  });
  return promise;
}

/** Im Hintergrund vorbereiten, damit „Zur Kasse“ nicht warten muss. */
function warmUpCheckout() {
  if (!state.cart.size) return;
  const los = () => fetchWooCart().catch(() => {});
  if ('requestIdleCallback' in window) requestIdleCallback(los, { timeout: 2000 });
  else setTimeout(los, 300);
}

const wooItem = ({ dish, choice, options, qty }) => {
  const item = { id: choice ? choice.id : dish.id, quantity: qty };
  // Bei freier Auswahl verlangt WooCommerce die gewählten Werte je Attribut.
  if (options) item.variation = choice.pick.map((group, i) => ({ attribute: group.attribute, value: options[i].value }));
  return item;
};

/** Leeren und alle Gerichte in Sammelanfragen (je höchstens 25 Teile). */
async function pushBatch(lines, nonce) {
  const route = '/wc/store/v1';
  const teile = [
    { path: `${route}/cart/items`, method: 'DELETE', line: null },
    ...lines.map((line) => ({ path: `${route}/cart/add-item`, method: 'POST', body: wooItem(line), line })),
  ];

  const failed = [];
  for (let i = 0; i < teile.length; i += 25) {
    const stueck = teile.slice(i, i + 25);
    const res = await fetch(`${WOO.store}/batch`, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', Nonce: nonce },
      body: JSON.stringify({
        requests: stueck.map(({ path, method, body }) => ({ path, method, body, headers: { Nonce: nonce } })),
      }),
    });
    if (res.status !== 207 && res.status !== 200) throw new Error(`Sammelanfrage abgelehnt (${res.status})`);
    nonce = res.headers.get('nonce') || nonce;

    const antworten = (await res.json()).responses || [];
    if (antworten.length !== stueck.length) throw new Error('Sammelanfrage unvollständig beantwortet');
    antworten.forEach((antwort, j) => {
      const status = Number(antwort.status) || 0;
      const { line } = stueck[j];
      if (status === 401 || status === 403) throw new Error(`Nonce abgelehnt (${status})`);
      if (line && (status < 200 || status >= 300)) failed.push({ orderId: line.orderId, dish: line.dish, status });
      if (!line && status >= 300) throw new Error(`Warenkorb liess sich nicht leeren (${status})`);
    });
  }
  return failed;
}

/** Rückfallebene: einzeln nacheinander, wie bis Dezember 2026. */
async function pushOneByOne(lines, nonce) {
  const senden = async (pfad, optionen) => {
    const headers = { 'Content-Type': 'application/json' };
    if (nonce) headers.Nonce = nonce;
    const res = await fetch(`${WOO.store}${pfad}`, { ...optionen, headers, credentials: 'include' });
    nonce = res.headers.get('nonce') || nonce;
    return res;
  };

  await senden('/cart/items', { method: 'DELETE' });
  const failed = [];
  for (const line of lines) {
    const res = await senden('/cart/add-item', { method: 'POST', body: JSON.stringify(wooItem(line)) });
    if (!res.ok) failed.push({ orderId: line.orderId, dish: line.dish, status: res.status });
  }
  return failed;
}

async function pushToWooCommerce(lines) {
  let failed;
  try {
    const { nonce } = await fetchWooCart();
    failed = await pushBatch(lines, nonce);
  } catch (err) {
    // Abgelaufene Nonce, alter Server ohne /batch … – sicherer langsamer Weg.
    console.warn('Sammelanfrage nicht möglich, übertrage einzeln:', err);
    const { nonce } = await fetchWooCart({ frisch: true });
    failed = await pushOneByOne(lines, nonce);
  }

  if (failed.length === lines.length) throw new Error('Kein Artikel konnte übernommen werden');
  return failed;
}

/*
 * Der Warenkorb der Website bleibt nach „Zur Kasse“ stehen. Wer aus der Kasse
 * zurück auf die Website geht, findet seine Gerichte so wieder; ein erneutes
 * „Zur Kasse“ ersetzt den Serverwarenkorb, nichts landet doppelt.
 * Geleert wird er erst, wenn WooCommerce selbst nichts mehr im Warenkorb hat –
 * also nach der Bestellung (oder wenn der Gast ihn in der Kasse geleert hat).
 */
const UEBERGEBEN_KEY = 'fuku:uebergeben';

function markHandedOver() {
  try {
    localStorage.setItem(UEBERGEBEN_KEY, String(Date.now()));
  } catch {
    /* Speicher blockiert – dann bleibt der Warenkorb einfach stehen */
  }
}

async function reconcileAfterCheckout() {
  let markiert = null;
  try {
    markiert = localStorage.getItem(UEBERGEBEN_KEY);
  } catch {
    return;
  }
  if (!markiert) return;
  if (!state.cart.size) {
    localStorage.removeItem(UEBERGEBEN_KEY);
    return;
  }
  try {
    const { items } = await fetchWooCart({ frisch: true });
    if (items === 0) {
      state.cart.clear();
      saveCart();
      localStorage.removeItem(UEBERGEBEN_KEY);
      renderMenu();
      renderCart();
    }
  } catch {
    /* Shop nicht erreichbar – Warenkorb vorsichtshalber behalten */
  }
}

/** Sprache der Website an die Shop-Übersetzung (GTranslate) weitergeben. */
function passLanguageToShop() {
  const lang = getLang();
  const wert = `/en/${lang}`;
  const ablauf = `; path=/; max-age=${60 * 60 * 24 * 30}; SameSite=Lax`;
  document.cookie = `googtrans=${wert}${ablauf}`;
  // GTranslate setzt das Cookie teils auch für die ganze Domain – beide gleich halten.
  if (location.hostname.includes('.')) document.cookie = `googtrans=${wert}${ablauf}; domain=.${location.hostname.replace(/^www\./, '')}`;
  // Die neuere GTranslate-Bibliothek liest zuerst ihren eigenen Speicher und
  // richtet sich sonst nach der Browsersprache (am 7.12.2026 geprüft).
  try {
    localStorage.setItem('__GT_TRANSLATE_LANGS', JSON.stringify({ srcLang: 'en', tgtLang: lang }));
    localStorage.setItem('gt_autoswitch', '1');
  } catch {
    /* Speicher blockiert – dann gilt nur das Cookie */
  }
}

/** Bestellung als E-Mail-Text – Rückfallebene, falls die API nicht erreichbar ist. */
function orderMailto() {
  const lines = cartLines();

  const body = [
    `${t('cart.title')}:`,
    '',
    ...lines.map(
      ({ orderId, dish, choice, options, qty }) =>
        `${qty}× ${dish.code ? `${dish.code} ` : ''}${dish.name}${
          options ? ` (${options.map((o) => o.name).join(', ')})` : choice ? ` (${choice.label})` : ''
        } — ${formatPrice(
          unitPrice(orderId) * qty,
        )}`,
    ),
    '',
    `${t('cart.total')}: ${formatPrice(cartTotal())}`,
    '',
    '---',
    `${t('reserve.name')}:`,
    `${t('reserve.phone')}:`,
    `${t('cart.mailType')}:`,
    `${t('reserve.time')}:`,
  ].join('\n');

  return `mailto:${RESTAURANT.email}?subject=${encodeURIComponent(t('cart.mailSubject'))}&body=${encodeURIComponent(body)}`;
}

async function checkout(button) {
  const lines = cartLines();
  if (!lines.length) return;

  const label = $('span', button);
  const original = label.textContent;
  button.dataset.busy = 'true';
  label.textContent = t('cart.checkoutBusy');
  $$('[data-cart-error]').forEach((el) => {
    el.dataset.show = 'false';
  });

  try {
    const failed = await pushToWooCommerce(lines);
    if (failed.length) {
      // Nicht still weiterleiten: Die fehlenden Gerichte wären sonst einfach
      // nicht in der Bestellung. Der Gast entfernt sie und versucht es neu.
      button.dataset.busy = 'false';
      label.textContent = original;
      const namen = failed.map(({ dish }) => dishShort(dish, getLang())).join(', ');
      $$('[data-cart-error]').forEach((el) => {
        el.dataset.show = 'true';
        el.textContent = t('cart.unavailable', { items: namen });
      });
      return;
    }
    // Warenkorb der Website NICHT leeren (siehe reconcileAfterCheckout).
    markHandedOver();
    passLanguageToShop();
    window.location.href = WOO.checkout;
  } catch (err) {
    console.error('Checkout:', err);
    button.dataset.busy = 'false';
    label.textContent = original;

    $$('[data-cart-error]').forEach((el) => {
      el.dataset.show = 'true';
      el.innerHTML = `${esc(t('cart.error'))}
        <a href="${orderMailto()}" style="display:inline-block;margin-top:.4rem;font-weight:700;text-decoration:underline">
          ${esc(t('home.info.write'))}
        </a>`;
    });
  }
}

/* ------------------------------------------------------------------
   Allergen-Legende
   ------------------------------------------------------------------ */
function renderAllergenKey() {
  const list = $('[data-allergen-key]');
  if (!list) return;
  list.innerHTML = Object.entries(ALLERGENS)
    .map(([num, names]) => `<li><b>${num}</b><span>${esc(names[getLang()])}</span></li>`)
    .join('');
}

/* ------------------------------------------------------------------
   Ereignisse
   ------------------------------------------------------------------ */
function wireEvents() {
  // Mengen ändern und Details öffnen (Delegation für die ganze Seite)
  document.addEventListener('click', (event) => {
    const inc = event.target.closest('[data-inc]');
    if (inc) {
      addOne(inc.dataset.inc);
      return;
    }

    const dec = event.target.closest('[data-dec]');
    if (dec) {
      removeOne(dec.dataset.dec);
      return;
    }

    const pick = event.target.closest('[data-pick]');
    if (pick) {
      selectPick(pick);
      return;
    }

    const pickAdd = event.target.closest('[data-pick-add]');
    if (pickAdd) {
      addPicked(Number(pickAdd.dataset.pickAdd));
      return;
    }

    const detail = event.target.closest('[data-detail]');
    if (detail) {
      openDetail(Number(detail.dataset.detail));
      return;
    }

    if (event.target.closest('[data-cart-open]')) {
      openSheet('cart');
      return;
    }

    if (event.target.closest('[data-sheet-close]') || event.target.closest('[data-scrim]')) {
      closeSheets();
      return;
    }

    const clear = event.target.closest('[data-cart-clear]');
    if (clear) {
      if (state.cart.size && window.confirm(t('cart.clearConfirm'))) {
        const ids = [...state.cart.keys()];
        state.cart.clear();
        saveCart();
        ids.forEach(syncOrderId);
        renderCart();
      }
      return;
    }

    const checkoutBtn = event.target.closest('[data-checkout]');
    if (checkoutBtn) {
      checkout(checkoutBtn);
      return;
    }

    if (event.target.closest('[data-reset-filters]')) {
      state.filters.clear();
      state.query = '';
      $('#dish-search').value = '';
      $('[data-search]').dataset.filled = 'false';
      $$('[data-filter]').forEach((c) => c.setAttribute('aria-pressed', 'false'));
      renderMenu();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeSheets();
  });

  // Suche
  const search = $('#dish-search');
  let timer = null;
  search.addEventListener('input', () => {
    $('[data-search]').dataset.filled = String(search.value.length > 0);
    clearTimeout(timer);
    timer = setTimeout(() => {
      state.query = search.value;
      renderMenu();
    }, 140);
  });

  $('[data-search-clear]').addEventListener('click', () => {
    search.value = '';
    state.query = '';
    $('[data-search]').dataset.filled = 'false';
    renderMenu();
    search.focus();
  });

  // Filter: immer nur einer aktiv. Kombiniert ergäben „Beliebt“ und
  // „Vegetarisch“ eine leere Karte, das sah wie ein Fehler aus.
  $$('[data-filter]').forEach((chip) => {
    chip.addEventListener('click', () => {
      const key = chip.dataset.filter;
      const on = !state.filters.has(key);
      state.filters.clear();
      if (on) state.filters.add(key);
      $$('[data-filter]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip && on)));
      renderMenu();
    });
  });

  // Kategorie-Links: sanft scrollen, ohne die URL zu fluten
  document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-cat-link]');
    if (!link) return;
    event.preventDefault();
    const target = document.getElementById(link.dataset.catLink);
    if (!target) return;
    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    history.replaceState(null, '', `#${link.dataset.catLink}`);
  });
}

/**
 * Springt zu der in der URL genannten Kategorie (z. B. bestellen.html#sushi).
 *
 * Die Speisekarte entsteht erst nach dem Laden von menu.json, deshalb greift
 * der eingebaute Ankersprung des Browsers ins Leere. Zusätzlich verschieben
 * nachgeladene Bilder die Seitenhöhe, weshalb die Position nach dem
 * vollständigen Laden noch einmal nachgezogen wird.
 */
function jumpToHash() {
  if (!location.hash) return;
  const id = location.hash.slice(1);

  // #gericht-982: zum Gericht scrollen und seine Detailansicht öffnen
  // (z. B. aus dem Foto-Karussell der Startseite)
  const gericht = id.match(/^gericht-(\d+)$/);
  if (gericht) {
    const dishId = Number(gericht[1]);
    document.querySelector(`[data-dish="${dishId}"]`)?.scrollIntoView({ block: 'center', behavior: 'instant' });
    openDetail(dishId);
    return;
  }

  // Verhindert, dass der Browser danach auf die alte Position zurückspringt.
  if ('scrollRestoration' in history) history.scrollRestoration = 'manual';

  const jump = () => {
    const target = document.getElementById(id);
    if (!target) return;
    target.scrollIntoView({ block: 'start', behavior: 'instant' });
    updateSpy();
  };

  jump();
  // Nachgeladene Bilder verschieben die Seitenhöhe – danach nachjustieren.
  setTimeout(jump, 60);
  if (document.readyState !== 'complete') window.addEventListener('load', jump, { once: true });
}

/* ------------------------------------------------------------------
   Start
   ------------------------------------------------------------------ */
loadMenu()
  .then((menu) => {
    state.menu = menu;
    state.dishes = flatten(menu).map((dish) => ({
      ...dish,
      // Suchindex: Name, Nummer, Beschreibung und Gruppenname
      haystack: normalize(
        [
          dish.name,
          dish.code,
          dish.description,
          // Übersetzungen mit in den Suchindex: Wer „Lachs" tippt, soll
          // „Saumon" finden, unabhängig von der eingestellten Sprache.
          ...Object.values(dish.t || {}),
          Object.values(dish.groupLabel || {}).join(' '),
        ].join(' '),
      ),
    }));
    state.byId = new Map(state.dishes.map((d) => [d.id, d]));

    // Bestell-IDs auflösen: Varianten bekommen je eine eigene.
    state.byOrderId = new Map();
    state.picks = new Map();
    for (const dish of state.dishes) {
      if (isConfigurable(dish)) {
        state.picks.set(String(dish.choices[0].id), { dish, choice: dish.choices[0] });
      } else if (dish.choices?.length) {
        dish.choices.forEach((choice) => state.byOrderId.set(String(choice.id), { dish, choice }));
      } else if (dish.orderable !== false) {
        state.byOrderId.set(String(dish.id), { dish, choice: null });
      }
    }

    // Warenkorb aus einer früheren Sitzung bereinigen: Gerichte, die es
    // nicht mehr gibt, würden sonst als Geisterposten mitgezählt.
    let pruned = false;
    for (const orderId of [...state.cart.keys()]) {
      if (!entryFor(orderId)) {
        state.cart.delete(orderId);
        pruned = true;
      }
    }
    if (pruned) saveCart();

    const intro = $('[data-order-intro-text]');
    const setIntro = () => {
      if (intro) intro.textContent = t('order.text', { n: menu.count });
    };

    setIntro();
    renderMenu();
    mountCarts();
    renderAllergenKey();
    wireEvents();
    apply();

    onLangChange(() => {
      setIntro();
      renderMenu();
      mountCarts();
      renderAllergenKey();
    });

    jumpToHash();
    reconcileAfterCheckout().finally(warmUpCheckout);

    // Zurück-Taste aus der Kasse: Der Browser zeigt die Seite aus seinem
    // Speicher, mit „Wird übertragen …“ auf dem Knopf. Zurücksetzen und den
    // Warenkorb mit WooCommerce abgleichen.
    window.addEventListener('pageshow', (event) => {
      if (!event.persisted) return;
      $$('[data-checkout]').forEach((btn) => {
        btn.dataset.busy = 'false';
      });
      wooCart = null;
      mountCarts();
      reconcileAfterCheckout();
    });
  })
  .catch((err) => {
    console.error('Speisekarte konnte nicht geladen werden:', err);
    $('[data-menu-root]').innerHTML = `
      <div class="empty">
        <span class="empty__mark" aria-hidden="true">福</span>
        <h3>${esc(t('order.noResults'))}</h3>
        <p>${esc(t('cart.errorOffline'))}</p>
      </div>`;
  });
