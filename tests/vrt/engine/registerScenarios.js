// @ts-check
const { test, expect } = require("@playwright/test");
const { loadConfig, loadScenarios } = require("./config");
const { runHooks } = require("./hooks");

/**
 * Finds the bounding box (in full-page coordinates) that contains every
 * element matched by the given selector. This gives one screenshot per
 * scenario even when the selector matches several elements.
 *
 * @param {import("@playwright/test").Page} page
 * @param {string} selector
 */
async function resolveClip(page, selector) {
  const locator = page.locator(selector);
  try {
    await locator.first().waitFor({ state: "attached", timeout: 10000 });
  } catch {
    throw new Error(`VRT: selector "${selector}" matched no element on ${page.url()}.`);
  }
  /** @type {{x: number, y: number, width: number, height: number}[]} */
  const rects = await locator.evaluateAll((elements) =>
    elements.map((element) => {
      const r = element.getBoundingClientRect();
      return { x: r.left + window.scrollX, y: r.top + window.scrollY, width: r.width, height: r.height };
    }),
  );

  const visible = rects.filter((r) => r.width > 0 && r.height > 0);
  if (!visible.length) {
    throw new Error(`VRT: selector "${selector}" matched only empty elements on ${page.url()}.`);
  }

  const x = Math.floor(Math.min(...visible.map((r) => r.x)));
  const y = Math.floor(Math.min(...visible.map((r) => r.y)));
  const right = Math.ceil(Math.max(...visible.map((r) => r.x + r.width)));
  const bottom = Math.ceil(Math.max(...visible.map((r) => r.y + r.height)));
  return { x, y, width: right - x, height: bottom - y };
}

/**
 * Registers one Playwright test per scenario. Called from the project's spec
 * file, the only part of the setup that must live inside Playwright's testDir.
 *
 * @param {string} configFile Path to vrt.config.json.
 */
function registerScenarios(configFile) {
  const config = loadConfig(configFile);
  const scenarios = loadScenarios(config);

  for (const scenario of scenarios) {
    test(scenario.id, async ({ page }) => {
      const context = { page, config, scenario, baseUrl: config.baseUrl };

      await runHooks(config.hooks.page.pre, context, "page pre");

      const response = await page.goto(scenario.url, { waitUntil: "networkidle" });
      if (response && !response.ok()) {
        throw new Error(`VRT: ${scenario.url} responded with HTTP ${response.status()}.`);
      }

      let failed = false;
      try {
        await runHooks(scenario.hooks.pre, context, `scenario "${scenario.id}" pre`);
        // The screenshot CSS changes the layout (e.g. hides the admin toolbar), so
        // it must be applied before the clip is measured, not only while screenshotting.
        if (config.stylePath) await page.addStyleTag({ path: config.stylePath });
        const clip = await resolveClip(page, scenario.selector);
        await expect(page).toHaveScreenshot(`${scenario.id}.png`, { fullPage: true, clip });
      } catch (error) {
        failed = true;
        throw error;
      } finally {
        // Always clean up, but never hide the original failure.
        try {
          await runHooks(scenario.hooks.post, context, `scenario "${scenario.id}" post`);
        } catch (error) {
          if (!failed) throw error;
          console.error(error.message);
        }
      }
    });
  }
}

module.exports = { registerScenarios };
