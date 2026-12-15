// @ts-check
const path = require("path");
const { defineConfig } = require("@playwright/test");
const { loadConfig } = require("./config");

/**
 * Builds the Playwright configuration from a vrt.config.json file.
 *
 * @param {string} configFile Path to vrt.config.json.
 * @param {import("@playwright/test").PlaywrightTestConfig} [overrides]
 *   Optional Playwright options merged on top (escape hatch, shallow).
 */
function defineVrtConfig(configFile, overrides = {}) {
  const config = loadConfig(configFile);
  const useSession = config.hooks.global.pre.length > 0;

  return defineConfig({
    testDir: config.root,
    testMatch: /\.spec\.js$/,
    outputDir: config.outputDir,
    // One folder per viewport, one file per scenario: <id>.png. No platform
    // suffix: references are always generated and compared in the same container.
    snapshotPathTemplate: `${config.screenshotDir}/{projectName}/{arg}{ext}`,
    globalSetup: path.join(__dirname, "globalSetup.js"),
    globalTeardown: path.join(__dirname, "globalTeardown.js"),
    metadata: { vrtConfigFile: config.configFile },
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    reporter: [["list"], ["html", { outputFolder: config.reportDir, open: "never" }]],
    use: {
      baseURL: config.baseUrl,
      trace: "retain-on-failure",
      ...(useSession ? { storageState: config.storageStatePath } : {}),
    },
    expect: {
      toHaveScreenshot: {
        animations: "disabled",
        caret: "hide",
        maxDiffPixelRatio: config.maxDiffPixelRatio,
        ...(config.stylePath ? { stylePath: config.stylePath } : {}),
      },
    },
    projects: Object.entries(config.viewports).map(([name, viewport]) => ({
      name,
      use: { viewport },
    })),
    ...overrides,
  });
}

module.exports = { defineVrtConfig };
