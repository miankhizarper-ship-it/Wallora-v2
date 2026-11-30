/**
 * Site shell: theme toggle, drawer, provider switch, toasts, scroll reveal,
 * keyboard shortcut, back-to-top and shared fetch helpers.
 */

const STORAGE = {
  theme: 'wallscape:theme',
  provider: 'wallscape:provider',
  density: 'wallscape:density',
  scroll: 'wallscape:scroll:',
};

const root = document.documentElement;
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

// Signals that the shell is interactive, so CSS can reveal JS-only affordances.
root.dataset.js = 'ready';

/* -------------------------------------------------------------------------
 * Small utilities
 * ---------------------------------------------------------------------- */

/** Read a value from localStorage without throwing (private mode). */
export function readStore(key, fallback = null) {
  try {
    const value = window.localStorage.getItem(key);
    return value === null ? fallback : value;
  } catch (error) {
    return fallback;
  }
}

/** Write a value to localStorage without throwing. */
export function writeStore(key, value) {
  try {
    window.localStorage.setItem(key, value);
  } catch (error) {
    /* storage can be unavailable; the UI keeps working without it */
  }
}

/** Base path of the app, e.g. "" or "/subfolder". */
export function basePath() {
  const base = document.body.dataset.base || '';
  return base === '/' ? '' : base.replace(/\/$/, '');
}

/** Build an absolute-ish app URL from a script-relative path. */
export function appUrl(path, params = {}) {
  const search = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') {
      search.set(key, String(value));
    }
  });
  const query = search.toString();
  return `${basePath()}/${String(path).replace(/^\//, '')}${query ? `?${query}` : ''}`;
}

/** Escape a string for safe interpolation into HTML. */
export function escapeHtml(value) {
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/** Fetch JSON with a timeout and a structured error. */
export async function fetchJson(url, options = {}) {
  const controller = new AbortController();
  const timer = window.setTimeout(() => controller.abort(), options.timeout || 12000);
  try {
    const response = await fetch(url, {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
      signal: controller.signal,
    });
    const payload = await response.json().catch(() => null);
    if (!response.ok) {
      const message = payload && payload.error ? payload.error : `Request failed (${response.status})`;
      return { ok: false, status: response.status, data: null, error: message };
    }
    return { ok: true, status: response.status, data: payload, error: null };
  } catch (error) {
    const aborted = error && error.name === 'AbortError';
    return {
      ok: false,
      status: 0,
      data: null,
      error: aborted ? 'The request took too long.' : 'The request could not be completed.',
    };
  } finally {
    window.clearTimeout(timer);
  }
}

/* -------------------------------------------------------------------------
 * Toasts
 * ---------------------------------------------------------------------- */

const toastHost = document.getElementById('toasts');

/** Show a toast. Variants: success, danger, info, warning. */
export function toast(message, variant = 'info', title = '') {
  if (!toastHost) {
    return;
  }
  const node = document.createElement('div');
  node.className = `toast toast--${variant}`;
  node.setAttribute('role', variant === 'danger' ? 'alert' : 'status');

  const body = document.createElement('span');
  body.className = 'toast__body';
  if (title) {
    const heading = document.createElement('strong');
    heading.className = 'toast__title';
    heading.textContent = title;
    body.append(heading);
  }
  const copy = document.createElement('span');
  copy.className = 'toast__copy';
  copy.textContent = message;
  body.append(copy);

  const close = document.createElement('button');
  close.type = 'button';
  close.className = 'toast__close';
  close.setAttribute('aria-label', 'Dismiss notification');
  close.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>';

  const remove = () => {
    node.remove();
  };
  close.addEventListener('click', remove);

  node.append(body, close);
  toastHost.append(node);
  const timer = window.setTimeout(remove, 5000);
  node.addEventListener('mouseenter', () => window.clearTimeout(timer));
  node.addEventListener('focusin', () => window.clearTimeout(timer));
}

window.wallscape = Object.assign(window.wallscape || {}, {
  toast,
  appUrl,
  fetchJson,
  basePath,
  readStore,
  writeStore,
});

/* -------------------------------------------------------------------------
 * Theme
 * ---------------------------------------------------------------------- */

function currentTheme() {
  return root.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
}

function syncThemeToggle() {
  const theme = currentTheme();
  document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.setAttribute('aria-pressed', theme === 'light' ? 'true' : 'false');
    button.setAttribute('aria-label', theme === 'light' ? 'Switch to dark theme' : 'Switch to light theme');
    button.querySelectorAll('[data-theme-icon]').forEach((icon) => {
      icon.hidden = icon.getAttribute('data-theme-icon') !== theme;
    });
  });
}

function applyTheme(theme) {
  root.setAttribute('data-theme', theme);
  writeStore(STORAGE.theme, theme);
  syncThemeToggle();
}

document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
  button.addEventListener('click', () => {
    applyTheme(currentTheme() === 'light' ? 'dark' : 'light');
  });
});

const schemeQuery = window.matchMedia('(prefers-color-scheme: light)');
schemeQuery.addEventListener('change', (event) => {
  if (readStore(STORAGE.theme) === null) {
    applyTheme(event.matches ? 'light' : 'dark');
  }
});

syncThemeToggle();

/* -------------------------------------------------------------------------
 * Drawer (focus trap, Esc, backdrop)
 * ---------------------------------------------------------------------- */

const drawer = document.querySelector('[data-drawer]');
const drawerOpenButton = document.querySelector('[data-drawer-open]');
let drawerReturnFocus = null;

const focusableSelector = 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])';

/** Elements inside the drawer that can currently receive focus. */
function drawerFocusable() {
  if (!drawer) {
    return [];
  }
  return Array.from(drawer.querySelectorAll(focusableSelector)).filter((node) => {
    if (node.hasAttribute('hidden') || node.getAttribute('aria-hidden') === 'true') {
      return false;
    }
    // offsetParent is unreliable for fixed-position subtrees, so prefer the
    // computed style and fall back to "assume visible" when unavailable.
    if (typeof window.getComputedStyle === 'function') {
      const style = window.getComputedStyle(node);
      if (style.display === 'none' || style.visibility === 'hidden') {
        return false;
      }
    }
    return true;
  });
}

function openDrawer() {
  if (!drawer) {
    return;
  }
  drawerReturnFocus = document.activeElement;
  drawer.dataset.open = 'true';
  document.body.style.overflow = 'hidden';
  if (drawerOpenButton) {
    drawerOpenButton.setAttribute('aria-expanded', 'true');
  }
  const focusable = drawerFocusable();
  if (focusable.length > 0) {
    focusable[0].focus();
  }
}

function closeDrawer() {
  if (!drawer || drawer.dataset.open !== 'true') {
    return;
  }
  drawer.dataset.open = 'false';
  document.body.style.overflow = '';
  if (drawerOpenButton) {
    drawerOpenButton.setAttribute('aria-expanded', 'false');
  }
  if (drawerReturnFocus instanceof HTMLElement) {
    drawerReturnFocus.focus();
  }
}

if (drawerOpenButton) {
  drawerOpenButton.addEventListener('click', openDrawer);
}

if (drawer) {
  drawer.querySelectorAll('[data-drawer-close]').forEach((button) => {
    button.addEventListener('click', closeDrawer);
  });
  drawer.addEventListener('click', (event) => {
    if (event.target === drawer) {
      closeDrawer();
    }
  });
  drawer.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      closeDrawer();
      return;
    }
    if (event.key !== 'Tab') {
      return;
    }
    const focusable = drawerFocusable();
    if (focusable.length === 0) {
      return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
      event.preventDefault();
      last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault();
      first.focus();
    }
  });
}

/* -------------------------------------------------------------------------
 * Provider switch (segmented control)
 * ---------------------------------------------------------------------- */

function paintSegmented(container) {
  const indicator = container.querySelector('[data-segmented-indicator]');
  const active = container.querySelector('[aria-pressed="true"], [aria-current="page"]');
  if (!indicator || !active) {
    return;
  }
  indicator.style.width = `${active.offsetWidth}px`;
  indicator.style.transform = `translateX(${active.offsetLeft - 4}px)`;
}

function syncSegmented() {
  document.querySelectorAll('[data-segmented]').forEach(paintSegmented);
}

document.querySelectorAll('[data-segmented]').forEach((container) => {
  const options = Array.from(container.querySelectorAll('.segmented__option'));
  const select = (option) => {
    if (!option || option.getAttribute('aria-disabled') === 'true') {
      toast('Search works with 4KWallpapers only.', 'info', 'Source locked');
      return;
    }
    const provider = option.dataset.provider;
    writeStore(STORAGE.provider, provider);
    document.cookie = `wallscape_provider=${provider}; path=/; max-age=31536000; samesite=lax`;

    const href = option.getAttribute('href');
    if (href) {
      window.location.assign(href);
    }
  };

  options.forEach((option) => {
    option.addEventListener('click', (event) => {
      event.preventDefault();
      select(option);
    });
    option.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        select(option);
      }
    });
  });
});

window.addEventListener('resize', syncSegmented);
syncSegmented();
document.fonts?.ready.then(syncSegmented).catch(() => {});

/* Links that point at the page already being viewed get aria-current. */
const herePath = window.location.pathname.replace(/\/index\.php$/, '/');
document.querySelectorAll('.site-nav a, .drawer__link').forEach((link) => {
  try {
    const target = new URL(link.getAttribute('href'), window.location.origin);
    const targetPath = target.pathname.replace(/\/index\.php$/, '/');
    if (targetPath === herePath && !link.hasAttribute('aria-current')) {
      const isHome = targetPath === '/' || /\/$/.test(targetPath);
      const currentNav = document.querySelector('.site-nav [aria-current="page"]');
      if (!isHome || !currentNav) {
        link.setAttribute('aria-current', 'page');
      }
    }
  } catch (error) {
    /* ignore malformed hrefs */
  }
});

/* -------------------------------------------------------------------------
 * Search form basics (clear button, empty submit validation, "/" shortcut)
 * ---------------------------------------------------------------------- */

document.querySelectorAll('[data-search-form]').forEach((form) => {
  const input = form.querySelector('[data-search-input]');
  const clear = form.querySelector('[data-search-clear]');
  if (!input) {
    return;
  }

  const syncClear = () => {
    if (clear) {
      clear.dataset.visible = input.value.length > 0 ? 'true' : 'false';
    }
  };
  syncClear();
  input.addEventListener('input', () => {
    syncClear();
    input.removeAttribute('aria-invalid');
    form.querySelector('.search__error')?.remove();
  });

  if (clear) {
    clear.addEventListener('click', () => {
      input.value = '';
      syncClear();
      input.focus();
      input.dispatchEvent(new Event('input', { bubbles: true }));
    });
  }

  form.addEventListener('submit', (event) => {
    const value = input.value.trim();
    if (value === '') {
      event.preventDefault();
      input.setAttribute('aria-invalid', 'true');
      input.focus();
      let message = form.querySelector('.search__error');
      if (!message) {
        message = document.createElement('p');
        message.className = 'search__error';
        message.setAttribute('role', 'alert');
        form.append(message);
      }
      message.textContent = 'Type a word to search for, for example "naruto".';
      return;
    }
    // Keep queries URL-safe and short; the server clamps to 80 chars too.
    input.value = value.slice(0, 80);
  });
});

const searchShortcutTarget = () => {
  const candidates = Array.from(document.querySelectorAll('[data-search-input]'));
  return candidates.find((input) => input.offsetParent !== null) || candidates[0] || null;
};

document.addEventListener('keydown', (event) => {
  const target = event.target;
  const typing = target instanceof HTMLElement
    && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable);
  if (event.key === '/' && !typing && !event.metaKey && !event.ctrlKey && !event.altKey) {
    const input = searchShortcutTarget();
    if (input) {
      event.preventDefault();
      input.focus();
      input.select();
    }
  }
});

/* -------------------------------------------------------------------------
 * Scroll reveal, back-to-top, page fade-in
 * ---------------------------------------------------------------------- */

const revealTargets = document.querySelectorAll('[data-reveal]');
if (revealTargets.length > 0) {
  if (reduceMotion.matches || !('IntersectionObserver' in window)) {
    revealTargets.forEach((node) => node.classList.add('is-visible'));
  } else {
    const revealObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          revealObserver.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -40px 0px', threshold: 0.05 });
    revealTargets.forEach((node) => revealObserver.observe(node));
  }
}

const toTop = document.querySelector('[data-to-top]');
if (toTop) {
  const syncToTop = () => {
    toTop.dataset.visible = window.scrollY > 600 ? 'true' : 'false';
  };
  syncToTop();
  window.addEventListener('scroll', syncToTop, { passive: true });
  toTop.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: reduceMotion.matches ? 'auto' : 'smooth' });
  });
}

/* Broken images fall back to the local placeholder instead of an empty box. */
document.addEventListener('error', (event) => {
  const image = event.target;
  if (!(image instanceof HTMLImageElement) || !image.dataset.fallback || image.dataset.failed === 'true') {
    return;
  }
  image.dataset.failed = 'true';
  image.src = image.dataset.fallback;
}, true);

/* Remember the scroll position of listing pages for back navigation. */
const scrollKey = `${STORAGE.scroll}${window.location.pathname}${window.location.search}`;
if ('scrollRestoration' in window.history) {
  window.history.scrollRestoration = 'manual';
}

window.addEventListener('pagehide', () => {
  writeStore(scrollKey, String(window.scrollY));
});

const savedScroll = readStore(scrollKey);
if (savedScroll !== null && document.querySelector('[data-grid]')) {
  const target = Number(savedScroll);
  if (Number.isFinite(target) && target > 0) {
    window.requestAnimationFrame(() => {
      window.scrollTo({ top: target, behavior: 'auto' });
    });
  }
}
