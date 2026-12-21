// @ts-check
// Runs once per run, before all scenarios: executes hooks.global.pre in a
// browser session and saves that session for the scenarios to reuse.
const fs = require("fs");
const path = require("path");
const { chromium } = require("@playwright/test");
const { loadConfig } = require("./config");
const { runHooks } = require("./hooks");

module.exports = async (/** @type {import("@playwright/test").FullConfig} */ fullConfig) => {
  const config = loadConfig(fullConfig.metadata.vrtConfigFile);
  if (!config.hooks.global.pre.length) return;

  const browser = await chromium.launch();
  try {
    const context = await browser.newContext({ baseURL: config.baseUrl });
    const page = await context.newPage();
    await runHooks(config.hooks.global.pre, { browser, context, page, config, baseUrl: config.baseUrl }, "global pre");
    fs.mkdirSync(path.dirname(config.storageStatePath), { recursive: true });
    await context.storageState({ path: config.storageStatePath });
  } finally {
    await browser.close();
  }
};
