// Scenario pre hook: mark the first inpage navigation link as active.
// Below the md breakpoint the component is hidden until a link is active. On a
// real page the scroll spy does this. The pattern preview page has no scroll spy.
module.exports = async ({ page }) => {
  await page.locator(".bcl-inpage-navigation .nav-link").first().evaluate((link) => link.classList.add("active"));
};
