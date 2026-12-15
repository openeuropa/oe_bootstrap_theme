// @ts-check
// Built-in hook "builtin:placeholder-images".
//
// Replaces remote (random) images with deterministic SVG placeholders so
// screenshots are stable. Requests are answered at network level, so it
// covers <img> tags and CSS background images, and must run before navigation
// (use it in hooks.page.pre).
//
// Options:
//   hosts       (required) Host names to intercept. A leading "." matches the
//               host and all its subdomains, e.g. ".picsum.photos".
//   background  Placeholder fill colour.   Default "#6b3fa0".
//   foreground  Placeholder lines colour.  Default "#2ecc71".
//   fallbackSize [width, height] used when the URL does not end with a size
//               (e.g. /1000/500 or /300). Default [300, 200].

/** @param {number} w @param {number} h @param {string} bg @param {string} fg */
const svg = (w, h, bg, fg) =>
  // Crisp edges helps reduce antialiasing diffs.
  `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}" viewBox="0 0 ${w} ${h}" shape-rendering="crispEdges">
    <rect width="${w}" height="${h}" fill="${bg}"/>
    <rect x="1" y="1" width="${Math.max(0, w - 2)}" height="${Math.max(0, h - 2)}" fill="none" stroke="${fg}" stroke-width="2"/>
    <line x1="0" y1="0" x2="${w}" y2="${h}" stroke="${fg}" stroke-width="2"/>
    <line x1="${w}" y1="0" x2="0" y2="${h}" stroke="${fg}" stroke-width="2"/>
  </svg>`;

/** Trailing numeric path segments give the size: /w/h, or /size (square). */
const sizeFromUrl = (/** @type {string} */ url, /** @type {number[]} */ fallback) => {
  const numbers = new URL(url).pathname.split("/").filter((part) => /^\d+$/.test(part)).map(Number);
  if (numbers.length >= 2) return numbers.slice(-2);
  if (numbers.length === 1) return [numbers[0], numbers[0]];
  return fallback;
};

const matchesHost = (/** @type {string} */ hostname, /** @type {string} */ rule) =>
  rule.startsWith(".") ? hostname === rule.slice(1) || hostname.endsWith(rule) : hostname === rule;

module.exports = async (/** @type {{ page: import("@playwright/test").Page, options: any }} */ { page, options }) => {
  const hosts = options.hosts;
  if (!Array.isArray(hosts) || !hosts.length || hosts.some((h) => typeof h !== "string" || !h)) {
    throw new Error('option "hosts" is required: a non-empty array of host names.');
  }
  const bg = options.background ?? "#6b3fa0";
  const fg = options.foreground ?? "#2ecc71";
  const fallback = options.fallbackSize ?? [300, 200];

  await page.route(
    (url) => hosts.some((rule) => matchesHost(url.hostname, rule)),
    (route) => {
      const [w, h] = sizeFromUrl(route.request().url(), fallback);
      return route.fulfill({ contentType: "image/svg+xml", body: svg(w, h, bg, fg) });
    },
  );
};
