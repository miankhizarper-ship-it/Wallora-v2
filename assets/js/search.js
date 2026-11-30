/**
 * Search UX: debounced preview dropdown (ARIA listbox), recent searches and
 * keyboard navigation. The form still works without JS.
 */

import { appUrl, fetchJson, readStore, writeStore } from './main.js';

const RECENT_KEY = 'wallscape:recent';
const MAX_RECENT = 8;

/** Read recent searches, newest first. */
function readRecent() {
  try {
    const parsed = JSON.parse(readStore(RECENT_KEY, '[]'));
    return Array.isArray(parsed) ? parsed.filter((item) => typeof item === 'string').slice(0, MAX_RECENT) : [];
  } catch (error) {
    return [];
  }
}

/** Persist a search term (deduplicated, capped). */
function pushRecent(term) {
  const clean = term.trim();
  if (clean === '') {
    return;
  }
  const next = [clean, ...readRecent().filter((item) => item.toLowerCase() !== clean.toLowerCase())].slice(0, MAX_RECENT);
  writeStore(RECENT_KEY, JSON.stringify(next));
}

/** Render the recent-search chips on the search landing page. */
function renderRecent() {
  const host = document.querySelector('[data-recent-searches]');
  if (!host) {
    return;
  }
  const terms = readRecent();
  const list = host.querySelector('[data-recent-list]');
  const empty = host.querySelector('[data-recent-empty]');
  const clearAll = host.querySelector('[data-recent-clear]');

  if (!list) {
    return;
  }
  list.replaceChildren();
  if (terms.length === 0) {
    if (empty) {
      empty.hidden = false;
    }
    if (clearAll) {
      clearAll.hidden = true;
    }
    return;
  }
  if (empty) {
    empty.hidden = true;
  }
  if (clearAll) {
    clearAll.hidden = false;
  }

  terms.forEach((term) => {
    const item = document.createElement('li');
    item.className = 'recent-list__item';

    const link = document.createElement('a');
    link.className = 'chip';
    link.href = appUrl('search.php', { q: term });
    link.textContent = term;

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'recent-list__remove';
    remove.setAttribute('aria-label', `Remove ${term} from recent searches`);
    remove.innerHTML = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"></path></svg>';
    remove.addEventListener('click', () => {
      const next = readRecent().filter((entry) => entry !== term);
      writeStore(RECENT_KEY, JSON.stringify(next));
      renderRecent();
    });

    item.append(link, remove);
    list.append(item);
  });

  clearAll?.addEventListener('click', () => {
    writeStore(RECENT_KEY, '[]');
    renderRecent();
  }, { once: true });
}

/**
 * Attach a preview dropdown to a search form.
 * @param {HTMLFormElement} form
 */
function attachSuggestions(form) {
  const input = form.querySelector('[data-search-input]');
  if (!input) {
    return;
  }

  const panel = document.createElement('div');
  panel.className = 'suggest';
  panel.id = `${form.dataset.searchVariant || 'main'}-suggestions`;
  panel.hidden = true;
  panel.setAttribute('role', 'listbox');
  panel.setAttribute('aria-label', 'Search suggestions');
  form.append(panel);
  input.setAttribute('role', 'combobox');
  input.setAttribute('aria-autocomplete', 'list');
  input.setAttribute('aria-expanded', 'false');
  input.setAttribute('aria-controls', panel.id);

  let items = [];
  let activeIndex = -1;
  let timer = null;
  let sequence = 0;
  let lastQuery = '';

  const close = () => {
    panel.hidden = true;
    panel.replaceChildren();
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    items = [];
    activeIndex = -1;
  };

  const highlight = (index) => {
    const options = Array.from(panel.querySelectorAll('[role="option"]'));
    options.forEach((option, optionIndex) => {
      option.setAttribute('aria-selected', optionIndex === index ? 'true' : 'false');
    });
    activeIndex = index;
    const active = options[index];
    if (active) {
      input.setAttribute('aria-activedescendant', active.id);
      active.scrollIntoView({ block: 'nearest' });
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  };

  const render = (results, query) => {
    panel.replaceChildren();
    if (!Array.isArray(results) || results.length === 0) {
      close();
      return;
    }
    items = results.slice(0, 5);
    items.forEach((item, index) => {
      const option = document.createElement('a');
      option.className = 'suggest__option';
      option.id = `${panel.id}-option-${index}`;
      option.href = item.href;
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', 'false');
      option.dataset.index = String(index);

      const thumb = document.createElement('img');
      thumb.className = 'suggest__thumb';
      thumb.src = item.thumb;
      thumb.alt = '';
      thumb.width = 56;
      thumb.height = 36;
      thumb.loading = 'lazy';
      thumb.decoding = 'async';

      const text = document.createElement('span');
      text.className = 'suggest__text';
      const title = document.createElement('span');
      title.className = 'suggest__title';
      title.textContent = item.title;
      const meta = document.createElement('span');
      meta.className = 'suggest__meta';
      meta.textContent = item.meta || '4KWallpapers';
      text.append(title, meta);

      option.append(thumb, text);
      option.addEventListener('mousedown', (event) => {
        // mousedown fires before blur, so the click is not swallowed
        event.preventDefault();
        pushRecent(query);
        window.location.assign(item.href);
      });
      panel.append(option);
    });

    const foot = document.createElement('div');
    foot.className = 'suggest__foot';
    foot.textContent = `Press Enter to see all results for "${query}"`;
    panel.append(foot);

    panel.hidden = false;
    input.setAttribute('aria-expanded', 'true');
  };

  const query = async (term) => {
    const current = ++sequence;
    const result = await fetchJson(appUrl('endpoints/list.php', { q: term, page: 1, provider: '4kwallpapers' }), { timeout: 8000 });
    if (current !== sequence) {
      return;
    }
    if (!result.ok || !result.data) {
      close();
      return;
    }
    render(result.data.suggestions || [], term);
  };

  input.addEventListener('input', () => {
    window.clearTimeout(timer);
    const term = input.value.trim();
    if (term.length < 2 || term === lastQuery) {
      if (term.length < 2) {
        close();
      }
      return;
    }
    lastQuery = term;
    timer = window.setTimeout(() => {
      query(term);
    }, 350);
  });

  input.addEventListener('focus', () => {
    const term = input.value.trim();
    if (term.length >= 2 && panel.hidden && items.length === 0) {
      query(term);
    }
  });

  input.addEventListener('keydown', (event) => {
    if (panel.hidden) {
      if (event.key === 'ArrowDown' && input.value.trim().length >= 2) {
        event.preventDefault();
        query(input.value.trim());
      }
      return;
    }
    if (event.key === 'ArrowDown') {
      event.preventDefault();
      highlight(Math.min(activeIndex + 1, items.length - 1));
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      highlight(Math.max(activeIndex - 1, -1));
    } else if (event.key === 'Escape') {
      event.preventDefault();
      close();
      input.blur();
    } else if (event.key === 'Enter' && activeIndex >= 0) {
      const option = panel.querySelectorAll('[role="option"]')[activeIndex];
      if (option) {
        event.preventDefault();
        pushRecent(input.value.trim());
        window.location.assign(option.getAttribute('href'));
      }
    }
  });

  document.addEventListener('click', (event) => {
    if (!form.contains(event.target)) {
      close();
    }
  });

  form.addEventListener('submit', () => {
    pushRecent(input.value.trim());
    close();
  });
}

/** Track searches that landed on a real results page. */
const pageQuery = new URLSearchParams(window.location.search).get('q');
if (pageQuery && document.querySelector('[data-search-results]')) {
  pushRecent(pageQuery);
}

renderRecent();
document.querySelectorAll('[data-search-form]').forEach(attachSuggestions);
