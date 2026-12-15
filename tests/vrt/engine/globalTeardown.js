// @ts-check
// Runs once per run, after all scenarios: executes hooks.global.post with the
// session saved by globalSetup (if any).
const fs = require("fs");
const { chromium } = require("@playwright/test");
const { loadConfig } = require("./config");
const { runHooks } = require("./hooks");

module.exports = async (/** @type {import("@playwright/test").FullConfig} */ fullConfig) => {
  const config = loadConfig(fullConfig.metadata.vrtConfigFile);
  if (!config.hooks.global.post.length) return;

  const browser = await chromium.launch();
  try {
    const context = await browser.newContext({
      baseURL: config.baseUrl,
      storageState: fs.existsSync(config.storageStatePath) ? config.storageStatePath : undefined,
    });
    const page = await context.newPage();
    await runHooks(config.hooks.global.post, { browser, context, page, config, baseUrl: config.baseUrl }, "global post");
  } finally {
    await browser.close();
  }
};
