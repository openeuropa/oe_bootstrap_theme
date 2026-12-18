# VRT engine

A small visual regression testing engine built on [Playwright](https://playwright.dev/).
Describe pages in JSON, and the engine opens each one at every viewport, takes a
screenshot of one area and compares it with a stored reference image.

- Configuration and scenarios are plain JSON, validated against JSON Schemas.
- One Playwright project per viewport, one test per scenario.
- Hooks for login, request interception, opening a modal and similar setup.

## Requirements

- `@playwright/test` and a Playwright browser (Chromium). The engine was written against Playwright 1.65.
- A site reachable at the configured `baseUrl`.

## Setup

The engine folder is `engine/`. Next to it, a project needs two small shims, the
two JSON files and, optionally, the support files:

```
vrt/
├── engine/               The engine (this package)
├── playwright.config.js  Shim
├── vrt.spec.js           Shim
├── vrt.config.json       Configuration
├── vrt.scenarios.json    Scenarios
├── support/              Optional: screenshot CSS and hook scripts
└── screenshots/          Reference images, created by the first update run
```

`playwright.config.js`:

```js
const { defineVrtConfig } = require("./engine");

module.exports = defineVrtConfig(`${__dirname}/vrt.config.json`);
```

`vrt.spec.js` (it must live inside the folder of the config file, and its name
must end in `.spec.js`):

```js
const { registerScenarios } = require("./engine");

registerScenarios(`${__dirname}/vrt.config.json`);
```

Both functions come from `engine/index.js`, the only public entry point.
`defineVrtConfig(configFile, overrides)` accepts Playwright options as a second
argument, merged on top of the generated config.

## Running

Use the Playwright CLI with the generated config:

```bash
npx playwright test --config=vrt/playwright.config.js                      # compare
npx playwright test --config=vrt/playwright.config.js --update-snapshots   # create or update references
npx playwright test --config=vrt/playwright.config.js -g checkout          # only some scenarios
```

- The HTML report (expected, actual and diff images) is written to `reportDir`.
- Traces of failed tests are kept in `outputDir`.
- Review the report before updating references, then commit the changed images.

### Environment variables

| Variable | Purpose |
| --- | --- |
| `VRT_BASE_URL` | Overrides `baseUrl` from the config. It is validated like the file value. |
| `CI` | When set, a stray `test.only` fails the run. |

## Configuration

Both JSON files have a JSON Schema in `engine/schemas/`. Reference it with
`$schema` to get validation and autocompletion in your editor:

```json
{ "$schema": "./engine/schemas/vrt.config.schema.json" }
```

### `vrt.config.json`

Relative paths resolve against the folder that contains the file.

| Key | Required | Default | Description |
| --- | --- | --- | --- |
| `baseUrl` | yes | | Site root, `http(s)://...`. |
| `viewports` | yes | | Map of name to `{ width, height }`. One Playwright project per viewport. |
| `scenarios` | no | `vrt.scenarios.json` | Scenarios file. |
| `screenshotDir` | no | `screenshots` | Reference images, stored as `<viewport>/<id>.png`. |
| `stylePath` | no | none | CSS applied while taking screenshots. |
| `maxDiffPixelRatio` | no | `0.001` | Accepted share of differing pixels, from 0 to 1. |
| `outputDir` | no | `test-results` | Failure artifacts (traces, diffs). |
| `reportDir` | no | `html_report` | HTML report. |
| `storageStatePath` | no | `.auth/storage-state.json` | Where the logged-in session is saved. |
| `hooks` | no | none | See [Hooks](#hooks). |

Example:

```json
{
  "baseUrl": "http://localhost:3000",
  "viewports": {
    "mobile": { "width": 375, "height": 667 },
    "desktop": { "width": 1280, "height": 800 }
  },
  "stylePath": "support/screenshot.css",
  "hooks": {
    "global": { "pre": ["support/login.js"] }
  }
}
```

### `vrt.scenarios.json`

```json
{
  "defaults": { "selector": "main" },
  "scenarios": [
    { "id": "home", "url": "/" },
    { "id": "checkout", "url": "shop/checkout", "selector": "#checkout-form" }
  ]
}
```

| Key | Required | Description |
| --- | --- | --- |
| `defaults` | no | Values merged into every scenario (`selector`, `hooks`). The merge is shallow: a scenario's own value replaces the default. |
| `scenarios[].id` | yes | Unique. Letters, digits, `_`, `-` and `.`. Becomes the screenshot file name. |
| `scenarios[].url` | yes | Path relative to `baseUrl`. Absolute URLs are rejected. |
| `scenarios[].selector` | yes, unless set in `defaults` | One CSS selector. If it matches several elements, the screenshot covers the area around all of them. |
| `scenarios[].hooks` | no | `{ pre, post }`, see [Hooks](#hooks). |

### Screenshot CSS

`stylePath` points to a CSS file applied only while taking screenshots. Use it to
hide what is not part of the test (toolbars, banners, cookie notices) or to
remove sources of noise. The engine applies it before measuring the area to
capture, because the CSS can change the layout.

## Hooks

Hooks are scripts that run at set points. Each level takes an array, run in
order. An entry is a reference string or `{ "script": "<reference>", "options": { ... } }`.

| Level | Defined in | Runs |
| --- | --- | --- |
| `hooks.global.pre` / `post` | config | Once per run, around all scenarios. The browser session created by `pre` (for example a login) is saved and shared by every scenario. |
| `hooks.page.pre` | config | Before navigation, on every scenario page. |
| `hooks.pre` / `post` | scenario or `defaults` | After navigation, for that scenario only. `post` always runs, even if the test failed. |

A reference is one of:

- `builtin:<name>`: a hook shipped with the engine (`engine/hooks/<name>.js`).
- A path relative to the folder of `vrt.config.json`, e.g. `support/login.js`.
- A module name resolved from that folder, e.g. `@scope/preset/login`.

A hook is a CommonJS module that exports an async function. It receives
`{ page, config, baseUrl, options }`. Page and scenario hooks also receive
`scenario`, and global hooks also receive `browser` and `context`. A failing
hook stops the run with an error that names the stage and the hook.

```js
// support/login.js: a global pre hook
module.exports = async ({ page, baseUrl, options }) => {
  await page.goto(`${baseUrl}login`);
  await page.fill('input[name="user"]', process.env.APP_USER);
  await page.fill('input[name="password"]', process.env.APP_PASSWORD);
  await page.click('button[type="submit"]');
  await page.waitForSelector(".user-menu");
};
```

### Built-in hook: `builtin:placeholder-images`

Replaces remote images that change on every load (random photo services, for
example) with fixed SVG placeholders, so they do not cause false differences.
Requests are answered at network level, so it covers `<img>` tags and CSS
backgrounds. Use it in `hooks.page.pre`, because it must run before navigation.

```json
{
  "script": "builtin:placeholder-images",
  "options": { "hosts": ["picsum.photos", ".example-images.com"] }
}
```

| Option | Required | Default | Description |
| --- | --- | --- | --- |
| `hosts` | yes | | Host names to intercept. A leading dot matches the host and its subdomains. |
| `background` | no | `#6b3fa0` | Placeholder fill colour. |
| `foreground` | no | `#2ecc71` | Placeholder lines colour. |
| `fallbackSize` | no | `[300, 200]` | `[width, height]` used when the URL does not end with a size (`/1000/500` or `/300`). |


## Limitations

- Screenshots are taken in Chromium only. References are not valid for other browsers.
- One image per scenario: a selector that matches several elements produces one image covering all of them, including anything between them.
- The login session is saved as a file (`storageStatePath`). Do not commit it.
