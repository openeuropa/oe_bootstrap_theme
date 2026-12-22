// Scenario pre hook: click elements to bring a component into the state to capture.
//
// Options:
//   click             Selectors to click, in order. Only the first match of each is clicked.
//   waitFor           Selector that must be visible before the screenshot.
//   minViewportWidth  Skip the scenario at viewports narrower than this width (px).
//   maxViewportWidth  Skip the scenario at viewports wider than this width (px).
const { test } = require("@playwright/test");

module.exports = async ({ page, options = {} }) => {
  const { click = [], waitFor, minViewportWidth, maxViewportWidth } = options;
  const { width } = page.viewportSize();

  test.skip(minViewportWidth !== undefined && width < minViewportWidth, `Needs a viewport of at least ${minViewportWidth}px.`);
  test.skip(maxViewportWidth !== undefined && width > maxViewportWidth, `Needs a viewport of at most ${maxViewportWidth}px.`);

  for (const selector of click) {
    await page.locator(selector).first().click();
  }
  if (waitFor) {
    await page.locator(waitFor).first().waitFor({ state: "visible", timeout: 10000 });
  }

  // Bootstrap animates collapse, modal and offcanvas. Wait until no transition is left.
  await page.waitForFunction(() => !document.querySelector(".collapsing, .offcanvas.showing, .offcanvas.hiding"));
  await page.evaluate(() => Promise.all(document.getAnimations().map((animation) => animation.finished)));
};
