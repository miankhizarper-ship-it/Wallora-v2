/**
 * Details page: lightbox with arrow navigation, copy link, download states,
 * tag/description toggles and the reading-progress bar.
 */

import { toast } from './main.js';

const root = document.querySelector('[data-detail]');

/** Lightbox dataset comes from a JSON script block rendered by details.php. */
function readLightboxItems() {
  const holder = document.getElementById('lightbox-data');
  if (!holder) {
    return [];
  }
  try {
    const parsed = JSON.parse(holder.textContent || '[]');
    return Array.isArray(parsed)
      ? parsed.filter((item) => item && typeof item.src === 'string').map((item) => ({
        src: item.src,
        title: item.title || 'Wallpaper',
        resolution: item.resolution || '',
        download: item.download || '',
        origin: item.origin || '',
      }))
      : [];
  } catch (error) {
    return [];
  }
}

const items = readLightboxItems();

/* -------------------------------------------------------------------------
 * Lightbox
 * ---------------------------------------------------------------------- */

const lightbox = document.querySelector('[data-lightbox]');

function createLightbox() {
  if (!lightbox) {
    return null;
  }
  const image = lightbox.querySelector('[data-lightbox-image]');
  const spinner = lightbox.querySelector('[data-lightbox-spinner]');
  const title = document.getElementById('lightbox-title');
  const sub = lightbox.querySelector('[data-lightbox-sub]');
  const download = lightbox.querySelector('[data-lightbox-download]');
  const origin = lightbox.querySelector('[data-lightbox-origin]');
  const prev = lightbox.querySelector('[data-lightbox-prev]');
  const next = lightbox.querySelector('[data-lightbox-next]');
  const closeButton = lightbox.querySelector('[data-lightbox-close]');
  const stage = lightbox.querySelector('[data-lightbox-stage]');

  let index = 0;
  let returnFocus = null;

  const focusables = () => Array.from(lightbox.querySelectorAll('a[href], button:not([disabled])'))
    .filter((node) => node.offsetParent !== null);

  const show = (nextIndex) => {
    if (items.length === 0) {
      return;
    }
    index = (nextIndex + items.length) % items.length;
    const item = items[index];
    spinner.hidden = false;
    image.dataset.zoom = 'false';
    image.removeAttribute('src');
    image.alt = item.title;
    image.onload = () => {
      spinner.hidden = true;
    };
    image.onerror = () => {
      spinner.hidden = true;
    };
    image.src = item.src;
    if (title) {
      title.textContent = item.title;
    }
    sub.textContent = [item.resolution, `${index + 1} of ${items.length}`].filter(Boolean).join(' · ');
    download.href = item.download || '#';
    origin.href = item.origin || '#';
    prev.disabled = items.length < 2;
    next.disabled = items.length < 2;
  };

  const open = (startIndex) => {
    returnFocus = document.activeElement;
    lightbox.dataset.open = 'true';
    lightbox.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    show(startIndex);
    closeButton.focus();
  };

  const close = () => {
    lightbox.dataset.open = 'false';
    lightbox.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    image.removeAttribute('src');
    if (returnFocus instanceof HTMLElement) {
      returnFocus.focus();
    }
  };

  closeButton.addEventListener('click', close);
  lightbox.addEventListener('click', (event) => {
    if (event.target === lightbox || event.target === stage) {
      close();
    }
  });
  prev.addEventListener('click', () => show(index - 1));
  next.addEventListener('click', () => show(index + 1));
  image.addEventListener('click', () => {
    image.dataset.zoom = image.dataset.zoom === 'true' ? 'false' : 'true';
  });

  lightbox.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      event.preventDefault();
      close();
      return;
    }
    if (event.key === 'ArrowRight') {
      event.preventDefault();
      show(index + 1);
    }
    if (event.key === 'ArrowLeft') {
      event.preventDefault();
      show(index - 1);
    }
    if (event.key === 'Tab') {
      const list = focusables();
      if (list.length === 0) {
        return;
      }
      const first = list[0];
      const last = list[list.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });

  document.querySelectorAll('[data-open-lightbox]').forEach((trigger) => {
    trigger.addEventListener('click', (event) => {
      event.preventDefault();
      open(Number(trigger.dataset.openLightbox || '0'));
    });
  });

  const zoomTrigger = document.querySelector('[data-preview-trigger]');
  if (zoomTrigger) {
    zoomTrigger.addEventListener('click', (event) => {
      event.preventDefault();
      open(0);
    });
    zoomTrigger.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        open(0);
      }
    });
  }

  return { open, close };
}

const controller = createLightbox();

/* Global shortcuts: "d" downloads, Escape closes. */
document.addEventListener('keydown', (event) => {
  const typing = event.target instanceof HTMLElement
    && (event.target.tagName === 'INPUT' || event.target.tagName === 'TEXTAREA' || event.target.isContentEditable);
  if (typing || event.metaKey || event.ctrlKey || event.altKey) {
    return;
  }
  if (event.key === 'd' && root) {
    const primary = root.querySelector('[data-download-primary]');
    if (primary) {
      event.preventDefault();
      primary.click();
    }
  }
});

/* -------------------------------------------------------------------------
 * Download buttons: spinner state plus success toast
 * ---------------------------------------------------------------------- */

document.querySelectorAll('[data-download]').forEach((link) => {
  link.addEventListener('click', () => {
    if (link.getAttribute('aria-busy') === 'true') {
      return;
    }
    link.setAttribute('aria-busy', 'true');
    const label = link.dataset.downloadLabel || link.textContent.trim();
    toast('Your download is starting. Check your downloads folder.', 'success', label);
    window.setTimeout(() => {
      link.removeAttribute('aria-busy');
    }, 4000);
  });
});

/* -------------------------------------------------------------------------
 * Copy link
 * ---------------------------------------------------------------------- */

document.querySelectorAll('[data-copy-link]').forEach((button) => {
  button.addEventListener('click', async () => {
    const value = button.dataset.copyValue || window.location.href;
    try {
      await navigator.clipboard.writeText(value);
      toast('Link copied to the clipboard.', 'success', 'Copied');
    } catch (error) {
      // Clipboard permissions can be denied; select the URL so it can be copied.
      const helper = document.createElement('input');
      helper.value = value;
      helper.setAttribute('readonly', 'true');
      helper.className = 'visually-hidden';
      document.body.append(helper);
      helper.select();
      try {
        document.execCommand('copy');
        toast('Link copied to the clipboard.', 'success', 'Copied');
      } catch (fallbackError) {
        toast('Copy failed. The link is in the address bar.', 'danger');
      }
      helper.remove();
    }
  });
});

/* -------------------------------------------------------------------------
 * Description expand/collapse and resolution panel toggle
 * ---------------------------------------------------------------------- */

const descToggle = document.querySelector('[data-desc-toggle]');
if (descToggle) {
  const desc = document.querySelector('[data-desc]');
  descToggle.addEventListener('click', () => {
    if (!desc) {
      return;
    }
    const collapsed = desc.dataset.collapsed === 'true';
    desc.dataset.collapsed = collapsed ? 'false' : 'true';
    descToggle.textContent = collapsed ? 'Show less' : 'Show more';
    descToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
  });
}

const resToggle = document.querySelector('[data-res-toggle]');
if (resToggle) {
  const panel = document.querySelector('[data-res-grid]');
  resToggle.addEventListener('click', () => {
    if (!panel) {
      return;
    }
    const expanded = panel.dataset.expanded === 'true';
    panel.dataset.expanded = expanded ? 'false' : 'true';
    resToggle.textContent = expanded ? resToggle.dataset.moreLabel || 'Show all' : 'Show fewer';
    resToggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
  });
}

/* -------------------------------------------------------------------------
 * Reading progress bar
 * ---------------------------------------------------------------------- */

const progressBar = document.querySelector('[data-progress-bar]');
if (progressBar) {
  const sync = () => {
    const doc = document.documentElement;
    const max = doc.scrollHeight - window.innerHeight;
    const ratio = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
    progressBar.style.width = `${(ratio * 100).toFixed(2)}%`;
  };
  sync();
  window.addEventListener('scroll', sync, { passive: true });
  window.addEventListener('resize', sync);
}

/* Expose for console debugging without polluting the global namespace further. */
window.wallscape = Object.assign(window.wallscape || {}, { lightbox: controller });
