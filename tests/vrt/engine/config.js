// @ts-check
// Loads and validates the project's VRT config and scenarios files.
//
// The shape of both files (types, required and unknown keys, id format, ...) is
// described by the JSON Schemas in ./schemas and checked with Ajv.
const fs = require("fs");
const path = require("path");
const Ajv = require("ajv").default;

/** @typedef {{ ref: string, script: string, options: Record<string, any> }} HookEntry */

const schemaFile = (/** @type {string} */ name) => path.join(__dirname, "schemas", `${name}.schema.json`);

// allErrors reports every problem at once; allowUnionTypes lets the schemas
// accept e.g. a string or an object for a hook entry.
const ajv = new Ajv({ allErrors: true, allowUnionTypes: true });
ajv.addSchema(require(schemaFile("hooks")), "hooks.schema.json");
const validateConfigShape = ajv.compile(require(schemaFile("vrt.config")));
const validateScenariosShape = ajv.compile(require(schemaFile("vrt.scenarios")));

/**
 * Throws one error listing every schema violation.
 *
 * @param {import("ajv").ValidateFunction} validator
 * @param {unknown} data
 * @param {string} file Used in the error message.
 */
function assertValid(validator, data, file) {
  if (validator(data)) return;
  const lines = (validator.errors ?? []).map((error) => {
    const extra = error.keyword === "additionalProperties" ? ` "${error.params.additionalProperty}"` : "";
    return `  - ${error.instancePath || "(root)"} ${error.message}${extra}`;
  });
  throw new Error(`VRT: invalid data in "${file}":\n${lines.join("\n")}`);
}

/** @param {string} file */
function readJson(file) {
  let raw;
  try {
    raw = fs.readFileSync(file, "utf8");
  } catch (error) {
    throw new Error(`VRT: cannot read "${file}": ${error.message}`);
  }
  try {
    return JSON.parse(raw);
  } catch (error) {
    throw new Error(`VRT: invalid JSON in "${file}": ${error.message}`);
  }
}

/**
 * Resolves a hook reference to an absolute script path. Accepted forms:
 *  - "builtin:<name>": a hook shipped with the engine (engine/hooks/<name>.js)
 *  - a path relative to the project root (the config file's folder)
 *  - a module specifier, e.g. "@scope/preset/login", resolved from the project root
 *
 * @param {string} ref @param {string} root @param {string} where
 */
function resolveHookScript(ref, root, where) {
  if (ref.startsWith("builtin:")) {
    const name = ref.slice("builtin:".length);
    const file = path.join(__dirname, "hooks", `${name}.js`);
    if (!fs.existsSync(file)) {
      throw new Error(`VRT: ${where}: unknown built-in hook "${ref}".`);
    }
    return file;
  }

  const local = path.resolve(root, ref);
  for (const candidate of [local, `${local}.js`]) {
    if (fs.existsSync(candidate) && fs.statSync(candidate).isFile()) return candidate;
  }
  try {
    return require.resolve(ref, { paths: [root] });
  } catch {
    throw new Error(`VRT: ${where}: hook "${ref}" not found (looked for a file in ${root} and a module).`);
  }
}

/**
 * Resolves the script references of a (schema-validated) hook list pair.
 * Each entry is either a reference string or { "script": "<reference>", "options": { ... } }.
 *
 * @param {any} raw @param {string} root @param {string} where
 * @returns {{ pre: HookEntry[], post: HookEntry[] }}
 */
function normalizeHooks(raw, root, where) {
  const hooks = raw ?? {};
  const resolve = (/** @type {any[] | undefined} */ list, /** @type {string} */ key) =>
    (list ?? []).map((entry, i) => {
      const ref = typeof entry === "string" ? entry : entry.script;
      const options = typeof entry === "string" ? {} : (entry.options ?? {});
      return { ref, script: resolveHookScript(ref, root, `${where}.${key}[${i}]`), options };
    });
  return { pre: resolve(hooks.pre, "pre"), post: resolve(hooks.post, "post") };
}

/**
 * @param {string} configFile Absolute or relative path to vrt.config.json.
 */
function loadConfig(configFile) {
  const file = path.resolve(configFile);
  const raw = readJson(file);
  const root = path.dirname(file);
  const abs = (/** @type {string} */ p) => path.resolve(root, p);

  // VRT_BASE_URL wins over the file, so it must be validated like the file value.
  const data = process.env.VRT_BASE_URL ? { ...raw, baseUrl: process.env.VRT_BASE_URL } : raw;
  assertValid(validateConfigShape, data, file);

  const globalHooks = normalizeHooks(data.hooks?.global, root, "hooks.global");
  const pageHooks = normalizeHooks(data.hooks?.page, root, "hooks.page");

  return {
    configFile: file,
    root,
    // Trailing slash so scenario URLs can be resolved relative to it.
    baseUrl: `${data.baseUrl.replace(/\/+$/, "")}/`,
    viewports: data.viewports,
    scenariosFile: abs(data.scenarios ?? "vrt.scenarios.json"),
    screenshotDir: abs(data.screenshotDir ?? "screenshots"),
    stylePath: data.stylePath ? abs(data.stylePath) : undefined,
    maxDiffPixelRatio: data.maxDiffPixelRatio ?? 0.001,
    outputDir: abs(data.outputDir ?? "test-results"),
    reportDir: abs(data.reportDir ?? "html_report"),
    storageStatePath: abs(data.storageStatePath ?? ".auth/storage-state.json"),
    hooks: { global: globalHooks, page: pageHooks },
  };
}

/**
 * @param {ReturnType<typeof loadConfig>} config
 */
function loadScenarios(config) {
  const file = config.scenariosFile;
  const raw = readJson(file);
  assertValid(validateScenariosShape, raw, file);
  const defaults = raw.defaults ?? {};

  const seen = new Set();
  return raw.scenarios.map((/** @type {any} */ entry, /** @type {number} */ index) => {
    const label = `scenarios[${index}] ("${entry.id}")`;
    const merged = { ...defaults, ...entry };

    if (seen.has(merged.id)) throw new Error(`VRT: duplicate scenario id "${merged.id}" in ${file}.`);
    seen.add(merged.id);

    if (!merged.selector) {
      throw new Error(`VRT: ${label}: no "selector" and no "defaults.selector" defined.`);
    }

    return {
      id: merged.id,
      // Relative to baseUrl.
      url: merged.url.replace(/^\/+/, ""),
      selector: merged.selector,
      hooks: normalizeHooks(merged.hooks, config.root, `${label}.hooks`),
    };
  });
}

module.exports = { loadConfig, loadScenarios };
