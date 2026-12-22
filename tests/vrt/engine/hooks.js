// @ts-check
const path = require("path");
const { test } = require("@playwright/test");

/** Tells whether the running test was skipped. False outside a test (global hooks). */
function isSkipped() {
  try {
    return test.info().expectedStatus === "skipped";
  } catch {
    return false;
  }
}

/**
 * Runs hook entries in array order. A hook script is a CommonJS module
 * exporting an (async) function that receives the hook context plus the
 * entry's `options`.
 *
 * @param {import("./config").HookEntry[]} entries
 * @param {Record<string, any>} context
 * @param {string} label Used in error messages, e.g. "global pre".
 */
async function runHooks(entries, context, label) {
  for (const { ref, script, options } of entries) {
    let run;
    try {
      run = require(script);
    } catch (error) {
      throw new Error(`VRT: cannot load ${label} hook "${ref}": ${error.message}`, { cause: error });
    }
    if (typeof run !== "function") {
      throw new Error(`VRT: ${label} hook "${ref}" (${path.basename(script)}) must export a function.`);
    }
    try {
      await run({ ...context, options });
    } catch (error) {
      // A hook can call test.skip(). Keep that as a skip, not as a hook failure.
      if (isSkipped()) throw error;
      throw new Error(`VRT: ${label} hook "${ref}" failed: ${error.message}`, { cause: error });
    }
  }
}

module.exports = { runHooks };
