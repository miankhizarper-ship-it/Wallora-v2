# WallScape

A dark, gallery-first wallpaper site built with **PHP 8.1+ (no framework)**, hand-written
CSS and **vanilla ES modules**. No build step, no Composer, no npm, no jQuery, no CDN.

All wallpaper data comes from one external JSON API (a Cloudflare Worker scraper) and is
fetched **server-side**, cached on disk, and rendered as HTML. The browser never talks to
the wallpaper sites directly and never hotlinks their images.

---

## Requirements

| Requirement | Notes |
|---|---|
| PHP **8.1+** (8.2/8.3 recommended) | `curl` extension required, `gd` optional (enables resizing) |
| Web server | Apache with `mod_rewrite` (bundled `.htaccess`), or the PHP built-in server |
| Writable `cache/` | The app degrades gracefully (no caching) if it is not writable |
| No database | Nothing to import |

Check your PHP version and extensions:

```bash
php -v
php -m | grep -Ei 'curl|gd|mbstring|json'
```

---

## Run locally

### Built-in server (fastest)

```bash
php -S localhost:8000 router.php
# open http://localhost:8000
```

`router.php` handles the pretty URLs (`/explore`, `/search`, `/wallpaper/...`), refuses to
serve `cache/`, and falls back to `404.php`.

### XAMPP / Laragon

1. Copy the project into `htdocs/wallscape` (or your Laragon `www` folder).
2. Visit `http://localhost/wallscape/`.
3. If you use a sub-folder, leave `BASE_PATH` empty (auto-detected) or set it explicitly
   in `config.php`, e.g. `const BASE_PATH = '/wallscape';`.
4. Ensure `cache/` is writable by the web server user.

### Shared hosting (cPanel)

1. Upload everything (including hidden `.htaccess` files) to `public_html` or a subfolder.
2. Set permissions: `cache/` → `755` (or `775` if your host runs PHP as a group).
3. If your host uses PHP 8.0 or older as the default, select PHP 8.1+ in *MultiPHP Manager*.
4. Set `SITE_URL` in `config.php` to your production URL so canonicals and Open Graph
   images are absolute and stable.

---

## Configuration (`config.php`)

| Constant | Purpose |
|---|---|
| `API_BASE` | **The only place** the wallpaper API URL appears. Change it here to move the site to another API deployment. |
| `SITE_NAME`, `SITE_TAGLINE` | Branding used in titles, header, footer, JSON-LD. |
| `SITE_URL` | Absolute origin, no trailing slash. Empty = auto-detect. **Set in production.** |
| `BASE_PATH` | Sub-directory install. Empty = auto-detect. |
| `PRETTY_URLS` | Emit `/explore` instead of `/explore.php`. Needs `.htaccess` or `router.php`. |
| `ENABLE_PROVIDER_SWITCH` | Shows the header provider switch. Set `false` to present WallScape as a single-source gallery (WallpaperAccess stays reachable from Explore). |
| `DEFAULT_PROVIDER` | `4kwallpapers` by default. |
| `CACHE_TTL` | Listing/category/search cache lifetime (300s). |
| `ERROR_CACHE_TTL` | How long upstream failures are remembered (30s). |
| `IMAGE_CACHE_TTL` | Image binary cache (30 days). |
| `CARD_IMAGE_WIDTH`, `HERO_IMAGE_WIDTH` | Proxy resize widths (480 / 1000). |
| `ALLOWED_IMAGE_HOSTS` | Exact hostnames the image/download proxies may talk to. |
| `WA_COLLECTIONS` | Curated WallpaperAccess collection slugs (that provider has no category list). |
| `TRENDING_QUERIES` | Chips shown on Home and Search. |
| `DOWNLOAD_RATE_LIMIT`, `DOWNLOAD_RATE_WINDOW` | Per-session download throttle (30 per 5 minutes). |

---

## How the data flows

```
Browser ──► index.php / explore.php / search.php / details.php
                │
                ├─ inc/api-client.php  ──► inc/cache.php (disk) ──► inc/http.php (cURL) ──► API_BASE
                │
                └─ HTML with cards whose <img src> is endpoints/image.php?src=…&w=480
                        │
                        └─ allowlist check ─► disk cache ─► GD downscale ─► streamed bytes
```

* API responses (lists, categories, search, details) are cached for `CACHE_TTL`.
* Image bytes are cached for 30 days, resized copies stored separately.
* Failures are cached for 30 seconds only, so a transient upstream hiccup is not sticky.
* Paging stops on an empty array **or** `page >= X-Total-Pages`. WallpaperAccess listings
  are single-page: `page > 1` is never sent for that provider.

### Provider contracts implemented

| Provider | List | Search | Details |
|---|---|---|---|
| `4kwallpapers` | `/api/wallpapers`, `/api/category/{slug}` | `/api/search/{query}` | `link` → `category` + `slug` (`.html` stripped) → `/api/wallpaper/{category}/{slug}` |
| `wallpaperaccess` | `/api/wallpapers?slug={collection}` (single page) | not supported (disabled in the UI) | collection listing + `/api/wallpaper/x/{collection}` for title/description, plus the original download page |

---

## Security model

* Every output goes through `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`).
* `endpoints/image.php` and `endpoints/download.php` accept **only** https URLs whose exact
  hostname is in `ALLOWED_IMAGE_HOSTS`; credentials, custom ports, IP literals, `..` and
  non-image content types are rejected. There is no open proxy.
* `download.php` sanitises the filename to `[A-Za-z0-9._ -]`, strips any caller-supplied
  extension and appends the extension derived from the URL, then streams via `fpassthru`
  with `Content-Disposition: attachment`. Throttled per session (429 + `Retry-After`).
* `cache/` is denied over HTTP by its own `.htaccess` and a guard `index.php`.
* Content-Security-Policy has no `unsafe-inline`: the two inline blocks we ship (the
  pre-paint theme script and JSON-LD) carry a per-request **nonce** (`csp_nonce()` in
  `inc/helpers.php`, injected in `inc/bootstrap.php`). If you add an inline script, add
  `nonce="<?= e(csp_nonce()) ?>"` to it — otherwise the browser blocks it.
* All GET input is trimmed, control characters stripped, length-capped and validated;
  page numbers are clamped to 1..1000; slugs must match `[A-Za-z0-9._~%-]`.

---

## Pages and how to test them

| Page | URL | Test |
|---|---|---|
| Home | `/` | Hero renders, trending grid shows 12 cards, 18 category tiles, 3 WallpaperAccess collections, Load more appears. |
| Explore | `/explore` | Filter by provider, pick a category from the dropdown, paginate, toggle Comfort/Compact, press Shuffle. |
| Explore (WA) | `/explore?provider=wallpaperaccess&category=anime` | Pagination is hidden, one page of results, badge says WallpaperAccess. |
| Search | `/search?q=naruto` | Grid + pagination; type in the box to see the preview dropdown; `↑ ↓ Enter Esc` navigate it; `/` focuses search. |
| Search (empty) | `/search` | Landing state: recent searches (localStorage), trending chips, "4KWallpapers only" note. |
| Search (no results) | `/search?q=zzzz` | Empty state with suggestions, never a dead end. |
| Details (4K) | `/details?provider=4kwallpapers&category=anime&slug={slug}` | Title, all resolution chips, primary download, copy link, lightbox (`←/→`, `Esc`, `d`). |
| Details (WA) | `/details?provider=wallpaperaccess&collection=anime&id={id}` | Collection badge, single file, "Open original" links out. |
| End of listing | `/explore?category=anime&page=999` | "No more wallpapers in this listing" — a 200 with an empty page, not an error. |
| Bad provider | `/explore?provider=nope` | Falls back to 4KWallpapers with a visible notice, no fatal. |
| 404 | `/nope` | Real 404 status, helpful suggestions. |
| Sitemap | `/sitemap.xml` | Valid XML with home, explore, category pages and sample details. |
| Pretty URLs | `/wallpaper/4kwallpapers/anime/dandadan-season-3-27978` | Requires `.htaccess` (Apache) or `router.php`. |

Downloads, images and JSON endpoints:

```bash
curl -I "http://localhost:8000/endpoints/image.php?src=https://4kwallpapers.com/images/walls/thumbs/27978.jpg&w=480"
curl -I "http://localhost:8000/endpoints/list.php?page=2"
```

---

## Troubleshooting

| Symptom | Fix |
|---|---|
| **Blank page / 500** | PHP < 8.1. Run `php -v`. Any fatal is logged, never printed. |
| **Empty grids, "service could not be reached"** | `API_BASE` is wrong or the API is down. Check it with `curl "https://wallpapers-api.mkode.workers.dev/api/providers"`. |
| **Images do not load** | Your host blocked outbound HTTPS, or the host is missing from `ALLOWED_IMAGE_HOSTS`. The proxy returns 403 with a short reason. |
| **Images are huge / slow** | GD is missing, so the proxy streams originals. Install `php-gd`; sizes drop to ~30–80 KB per card. |
| **Cache not working** | `cache/` is not writable. `chmod 775 cache` and make sure the web user owns it. The site still works without cache (just slower). |
| **404 on `/explore`** | `mod_rewrite` is off (Apache) or you are not using `router.php`. Use `/explore.php` instead, or enable rewriting. |
| **Theme flashes on load** | A proxy stripped the CSP nonce; check that `Content-Security-Policy` includes `nonce-…` and that the inline script kept its `nonce` attribute. |
| **429 on download** | The per-session limit (30 / 5 min) was hit. Wait for the `Retry-After` window. |

---

## Project layout

```
index.php  explore.php  details.php  search.php  404.php  sitemap.php
config.php router.php robots.txt .htaccess manifest.webmanifest
inc/       bootstrap, helpers, cache, http, api-client, providers, proxy, images, partials/
endpoints/ list.php  image.php  download.php
assets/    css/style.css  js/{main,grid,search,details,filters}.js  img/
cache/     runtime cache (git-ignored, HTTP-denied)
```

Fonts are intentionally system-only (`--font-display` falls back to `ui-sans-serif`), so
there is no blocking web-font request. Drop a self-hosted `Sora` file in `assets/img/` and
add an `@font-face` rule if you want the branded display face.
