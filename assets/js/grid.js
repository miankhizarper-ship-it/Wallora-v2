/**
 * Grid behaviour: infinite scroll with a Load more fallback, de-duplication,
 * end-of-listing handling and skeleton states.
 */

import { appUrl, escapeHtml, fetchJson, toast } from './main.js';

/** Key used to de-duplicate cards: the details URL is unique per wallpaper. */
function cardKey(element) {
  return element.querySelector('[data-card-link]')?.getAttribute('href') || '';
}

/**
 * Wire one server-rendered grid to endpoints/list.php.
 * @param {HTMLElement} grid
 */
function initGrid(grid) {
  const scope = grid.parentElement || document;
  const status = scope.querySelector('[data-grid-status]');
  const controls = scope.querySelector('[data-grid-controls]');
  const end = scope.querySelector('[data-grid-end]');
  const loadMoreButton = controls?.querySelector('[data-load-more]');
  const currentLabel = controls?.querySelector('[data-current-page]');
  const totalLabel = controls?.querySelector('[data-total-pages-label]');

  const seen = new Set();
  grid.querySelectorAll('.grid__item').forEach((item) => {
    const key = cardKey(item);
    if (key) {
      seen.add(key);
    }
  });

  let page = Number(grid.dataset.page || '1') || 1;
  let totalPages = Number(grid.dataset.totalPages || '0') || 0;
  let hasMore = grid.dataset.hasMore === 'true';
  let loading = false;
  let observer = null;

  const setStatus = (message) => {
    if (!status) {
      return;
    }
    status.hidden = message === '';
    status.replaceChildren();
    if (message === '') {
      return;
    }
    const spinner = document.createElement('span');
    spinner.className = 'btn__spinner';
    spinner.setAttribute('aria-hidden', 'true');
    const label = document.createElement('span');
    label.textContent = message;
    status.append(spinner, label);
  };

  const setBusy = (busy) => {
    loading = busy;
    grid.setAttribute('aria-busy', busy ? 'true' : 'false');
    if (loadMoreButton) {
      loadMoreButton.disabled = busy;
      loadMoreButton.textContent = busy ? 'Loading…' : 'Load more wallpapers';
    }
  };

  const markEnd = () => {
    hasMore = false;
    grid.dataset.hasMore = 'false';
    observer?.disconnect();
    observer = null;
    sentinel?.remove();
    if (controls) {
      controls.remove();
    }
    if (end) {
      end.hidden = false;
    }
  };

  const appendCards = (html) => {
    const holder = document.createElement('div');
    holder.innerHTML = html;
    let added = 0;
    holder.querySelectorAll('.grid__item').forEach((item) => {
      const key = cardKey(item);
      if (key !== '' && seen.has(key)) {
        return;
      }
      if (key !== '') {
        seen.add(key);
      }
      item.classList.add('is-new');
      grid.append(item);
      added += 1;
    });
    return added;
  };

  const loadNext = async () => {
    if (loading || !hasMore) {
      return;
    }
    setBusy(true);
    setStatus('Loading more wallpapers…');

    const targetPage = page + 1;
    const result = await fetchJson(appUrl('endpoints/list.php', {
      provider: grid.dataset.provider || '4kwallpapers',
      page: targetPage,
      collection: grid.dataset.collection || '',
      category: grid.dataset.category || '',
      q: grid.dataset.query || '',
    }));

    setBusy(false);
    setStatus('');

    if (!result.ok || !result.data) {
      const message = (result.data && result.data.error) || result.error || 'Loading failed.';
      toast(message, 'danger', 'Could not load more');
      return;
    }

    const payload = result.data;
    const added = appendCards(typeof payload.html === 'string' ? payload.html : '');
    page = Number(payload.page || targetPage);
    const incomingTotal = Number(payload.totalPages || 0);
    if (Number.isFinite(incomingTotal) && incomingTotal > 0) {
      totalPages = incomingTotal;
    }
    grid.dataset.page = String(page);
    grid.dataset.totalPages = String(totalPages);
    if (currentLabel) {
      currentLabel.textContent = String(page);
    }
    if (totalLabel && totalPages > 0) {
      totalLabel.textContent = String(totalPages);
    }

    const exhausted = payload.hasMore === false
      || Number(payload.count || 0) === 0
      || added === 0
      || (totalPages > 0 && page >= totalPages);

    if (exhausted) {
      markEnd();
    }
  };

  if (!hasMore) {
    if (controls) {
      controls.remove();
    }
    return;
  }

  if (loadMoreButton) {
    loadMoreButton.addEventListener('click', () => {
      loadNext();
    });
  }

  // Sentinel: the observer watches a marker element, not the grid itself, so
  // appended cards cannot re-trigger the fetch loop.
  const sentinel = document.createElement('div');
  sentinel.className = 'grid-status';
  sentinel.setAttribute('aria-hidden', 'true');
  sentinel.hidden = true;
  const spinner = document.createElement('span');
  spinner.className = 'btn__spinner';
  const spinnerLabel = document.createElement('span');
  spinnerLabel.textContent = 'Loading more wallpapers…';
  sentinel.append(spinner, spinnerLabel);
  grid.after(sentinel);

  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting || loading || !hasMore) {
          return;
        }
        sentinel.hidden = false;
        loadNext();
      });
    }, { rootMargin: '600px 0px' });
    const trigger = document.createElement('div');
    trigger.className = 'grid-sentinel';
    trigger.setAttribute('aria-hidden', 'true');
    grid.after(trigger);
    observer.observe(trigger);
  }

  window.addEventListener('pagehide', () => observer?.disconnect(), { once: true });
}

Array.from(document.querySelectorAll('[data-grid]')).forEach(initGrid);
