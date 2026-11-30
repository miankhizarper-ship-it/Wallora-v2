/**
 * Explore filter bar: URL-synced filtering, density toggle, shuffle and
 * accessible popup menu behaviour for the category dropdown.
 */

import { readStore, writeStore, toast } from './main.js';

const form = document.querySelector('[data-filters]');
const grid = document.querySelector('[data-grid]');

/* Density toggle ------------------------------------------------------- */

function applyDensity(value) {
  const next = value === 'compact' ? 'compact' : 'comfort';
  document.documentElement.dataset.density = next;
  const target = document.querySelector('[data-grid]');
  if (target) {
    target.classList.toggle('grid--compact', next === 'compact');
  }
  document.querySelectorAll('[data-density-option]').forEach((button) => {
    button.setAttribute('aria-pressed', button.dataset.densityOption === next ? 'true' : 'false');
  });
  writeStore('wallscape:density', next);
}

document.querySelectorAll('[data-density-option]').forEach((button) => {
  button.addEventListener('click', () => applyDensity(button.dataset.densityOption));
});
applyDensity(readStore('wallscape:density', 'comfort'));

/* Category menu -------------------------------------------------------- */

const menu = document.querySelector('[data-category-menu]');

if (menu) {
  const trigger = menu.querySelector('[data-menu-trigger]');
  const filterInput = menu.querySelector('[data-menu-search]');

  const closeMenu = () => {
    menu.removeAttribute('open');
    trigger?.setAttribute('aria-expanded', 'false');
  };

  // <details>/<summary> already toggles on click and on Enter/Space, so the
  // handler only mirrors the state for assistive tech instead of re-toggling.
  menu.addEventListener('toggle', () => {
    const open = menu.hasAttribute('open');
    trigger?.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open && filterInput) {
      filterInput.focus();
    }
  });

  menu.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      closeMenu();
      trigger?.focus();
    }
  });

  document.addEventListener('click', (event) => {
    if (menu.hasAttribute('open') && !menu.contains(event.target)) {
      closeMenu();
    }
  });

  if (filterInput) {
    filterInput.addEventListener('input', () => {
      const term = filterInput.value.trim().toLowerCase();
      menu.querySelectorAll('[data-menu-item]').forEach((item) => {
        const label = (item.textContent || '').toLowerCase();
        item.hidden = term !== '' && !label.includes(term);
      });
    });
  }
}

/* Shuffle -------------------------------------------------------------- */

const shuffle = document.querySelector('[data-shuffle]');
if (shuffle) {
  shuffle.addEventListener('click', () => {
    const totalPages = Number(grid?.dataset.totalPages || '0');
    if (!Number.isFinite(totalPages) || totalPages < 2) {
      toast('There is only one page of results to shuffle through.', 'info', 'Single page');
      return;
    }
    const random = Math.floor(Math.random() * totalPages) + 1;
    const target = new URL(window.location.href);
    target.searchParams.set('page', String(random));
    window.location.assign(target.toString());
  });
}

/* Refresh (bypasses the API edge cache) -------------------------------- */

const refresh = document.querySelector('[data-refresh]');
if (refresh) {
  refresh.addEventListener('click', () => {
    const target = new URL(window.location.href);
    target.searchParams.set('refresh', '1');
    window.location.assign(target.toString());
  });
}

/* Filter form is a no-JS fallback: every control is already a real link or a
 * native submit, so nothing else has to be intercepted here. */
if (form) {
  form.addEventListener('submit', (event) => {
    // There is no free-text field in this bar; submitting would only reload
    // the current page, so keep the visitor where they are.
    event.preventDefault();
  });
}
