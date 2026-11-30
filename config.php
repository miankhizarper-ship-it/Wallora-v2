<?php
declare(strict_types=1);
// Central configuration: every tunable value for WallScape lives here.

/* -------------------------------------------------------------------------
 * Identity
 * ---------------------------------------------------------------------- */

/** Public site name, used in titles, header/footer and structured data. */
const SITE_NAME = 'WallScape';

/** One-line site description used as the default meta description. */
const SITE_TAGLINE = '4K, 5K and 8K wallpapers for desktop and mobile — free, no sign-up.';

/**
 * Absolute site URL (no trailing slash), e.g. 'https://wallscape.example'.
 * Leave empty to auto-detect from the incoming request. Set it explicitly in
 * production so canonical URLs and Open Graph images never drift.
 */
const SITE_URL = '';

/**
 * Sub-directory the app is served from, e.g. '/wallpapers-site'.
 * Leave empty for auto-detection (works for doc-root and sub-folder installs).
 */
const BASE_PATH = '';

/**
 * Emit extensionless URLs (/explore, /search, /wallpaper/...) instead of
 * /explore.php. Requires the bundled .htaccess (Apache) or router.php to be
 * active. Keep false for maximum portability.
 */
const PRETTY_URLS = false;

/* -------------------------------------------------------------------------
 * API
 * ---------------------------------------------------------------------- */

/** Single source of truth for the wallpaper API. Never duplicate this URL. */
const API_BASE = 'https://wallpapers-api.mkode.workers.dev';

/**
 * Show the provider switch in the header. WallScape is a single-source gallery
 * by default: WallpaperAccess collections stay reachable from Explore, where
 * their single-page behaviour is explained next to the filters.
 */
const ENABLE_PROVIDER_SWITCH = true;

/** Default provider id. */
const DEFAULT_PROVIDER = '4kwallpapers';

/** Listing cache lifetime in seconds (successful responses). */
const CACHE_TTL = 300;

/** Errors are cached for a much shorter time so failures are not sticky. */
const ERROR_CACHE_TTL = 30;

/** Image proxy cache lifetime: 30 days. */
const IMAGE_CACHE_TTL = 2592000;

/** Maximum page index accepted by the API. */
const MAX_PAGE = 1000;

/** Card thumbnail width requested from the image proxy. */
const CARD_IMAGE_WIDTH = 480;

/** Detail / hero preview width requested from the image proxy. */
const HERO_IMAGE_WIDTH = 1000;

/* -------------------------------------------------------------------------
 * Providers
 * ---------------------------------------------------------------------- */

/** Hosts the image/download proxies may talk to (exact hostnames). */
const ALLOWED_IMAGE_HOSTS = [
    '4kwallpapers.com',
    'www.4kwallpapers.com',
    'wallpaperaccess.com',
    'www.wallpaperaccess.com',
];

/**
 * Curated WallpaperAccess collections. The API exposes no category list for
 * that provider, and its listings are single-page, so browse links are built
 * from this fixed set.
 */
const WA_COLLECTIONS = [
    'anime', 'nature', 'cars', 'games', 'movies', 'space', 'minimal', 'sports',
];

/** Trending search terms shown as chips on Home and Search. */
const TRENDING_QUERIES = ['anime', 'nature', 'cars', 'minimal', 'space'];

/* -------------------------------------------------------------------------
 * Download proxy
 * ---------------------------------------------------------------------- */

/** Maximum downloads per session inside the rolling window. */
const DOWNLOAD_RATE_LIMIT = 30;

/** Download rate-limit window, in seconds. */
const DOWNLOAD_RATE_WINDOW = 300;

/* -------------------------------------------------------------------------
 * Runtime paths
 * ---------------------------------------------------------------------- */

/** Runtime cache directory (must be writable; denied over HTTP). */
const CACHE_DIR = __DIR__ . '/cache';

/** Image binary cache directory. */
const IMAGE_CACHE_DIR = __DIR__ . '/cache/img';
