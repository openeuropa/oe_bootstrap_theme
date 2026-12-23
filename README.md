# OpenEuropa Bootstrap base theme

Drupal 8/9 theme based on [Bootstrap 5](https://v5.getbootstrap.com/), [UI Patterns](https://github.com/nuvoleweb/ui_patterns/) and the [OpenEuropa Bootstrap Component Library](https://github.com/openeuropa/bootstrap-component-library).

## Usage as a dependency

### Requirements

The package is meant for Drupal projects that [manage their Drupal dependencies via Composer](https://www.drupal.org/docs/develop/using-composer/using-composer-to-manage-drupal-site-dependencies#managing-contributed).

The usage of [Docker](https://www.docker.com/get-docker) in the dependent project is suggested, but not required.

Check the [composer.json](composer.json) for required PHP version and other dependencies.

### Add the composer package

Add this manually in composer.json, or combine with existing entries:

```
    "extra": {
        "artifacts": {
            "openeuropa/oe_bootstrap_theme": {
                "dist": {
                    "url": "https://github.com/{name}/releases/download/{pretty-version}/{project-name}-{pretty-version}.zip",
                    "type": "zip"
                }
            }
        }
    }
```

Require with composer:

```bash
composer require openeuropa/oe_bootstrap_theme:^1.0@alpha
```

### Review the installation

Review the installed version with `composer info | grep oe_`.

Review the installation directory with `composer info openeuropa/oe_bootstrap_theme | grep path`. Depending on your setup, this could be `build/themes/contrib/oe_bootstrap_theme`.

If installation was successful, the instance of `oe_bootstrap_theme` should contain a number of subdirectories within `/assets/`, including `/assets/bcl/`.

### Enable and configure

Enable the required helper module:

```bash
./vendor/bin/drush en oe_bootstrap_theme_helper
```

Enable the theme itself and set it as default:

```bash
./vendor/bin/drush config-set system.theme default oe_bootstrap_theme
```

### Generate a sub-theme

The package provides a [task-runner](https://github.com/openeuropa/task-runner) command to generate a sub-theme.

```bash
# Install the task runner:
composer require openeuropa/task-runner
# Learn more about the create-subtheme command:
./vendor/bin/run help oe_bootstrap_theme:create-subtheme
# Generate a sub-theme
./vendor/bin/run oe_bootstrap_theme:create-subtheme [...]
```

After using the command, first commit the generated sub-theme in git, then review _all of it_, and determine which parts you can remove or you have to alter.

An older, manual way to create a sub-theme is described in [kits/README.md](kits/README.md).

### Backward compatibility layer

This component [follows semantic versioning](https://github.com/openeuropa/documentation/blob/master/docs/initiative/release-cycle.md) as per OpenEuropa initiative.\
The theme provides an API to its sub-themes, which consists of PHP classes and methods, Twig templates, JavaScript, and CSS/SASS, which can all be altered or overridden by the sub-theme.

Bug fixes and improvements that break backward compatibility on the theme layer (Twig, JS, CSS) are shipped in minor versions.\
Backward compatibility is assured by dedicated "Backward compatibility settings", configurable in the theme settings page.
These settings allow to restore the previous backward compatible behaviour.\
When upgrading the theme in an existing installation, new backward compatibility settings will be automatically enabled. They can be disabled when a developer updates the sub-theme code.\
For new installations, all the backward compatibility settings are disabled.

This approach eases the adoption of changes or improvements that would be otherwise tied to a new major. It allows developers to contribute changes to the current major and selectively enable them
without having to update the theme completely to a new major release.

### "Version 2.x" patterns

For version 2.x of this theme, we want to reduce the number of preprocess needed to use the patterns, and instead be able to use formatters and view modes
directly as much as possible.\
We started to ship in version 1.x patterns that already embrace this new approach. They have been tagged with category "Version 2.x".\
We will do the best to avoid any breaking changes to these patterns during the 1.x lifecycle. But it might be that some changes will be still
needed. We will communicate such changes together with the release.

### Strict component validation

The optional `oe_bootstrap_theme_strict_sdc_validation` module validates
component props against their schema exactly as declared in
`*.component.yml`. Core is more lenient: it accepts an object or a render
array in any top-level prop.

This applies to components of extensions that opt in with this key in their
`*.info.yml`. The theme itself opts in:

```yaml
oe_bootstrap_theme_strict_sdc_validation: true
```

Like core component validation, it only runs with PHP assertions enabled.
Enable it in development and CI, not in production.

### Media copyright text

Patterns that render media accept a `copyright` parameter to display copyright
text under the media. See the pattern documentation for usage details. The
field and recipe setup for media entities is documented in `oe_whitelabel`.

## Development setup

### Using LAMP stack or similar

This is not officially supported. You are on your own.

### Using Docker Compose

Alternatively, you can build a development site using [Docker](https://www.docker.com/get-docker) and
[Docker Compose](https://docs.docker.com/compose/) with the provided configuration.

Docker provides the necessary services and tools such as a web server and a database server to get the site running,
regardless of your local host configuration.

#### Requirements

- [Docker](https://www.docker.com/get-docker)
- [Docker Compose](https://docs.docker.com/compose/)
- Node.js 22 or newer and [pnpm 10.34.9](https://pnpm.io/10.x/installation) available
  inside the `web` container. With Corepack installed, run `corepack enable` to use
  the pnpm version pinned in `package.json`. If Corepack is unavailable, install
  pnpm directly using the linked instructions. The release workflow uses the tools
  already included in its CI image.
- [Git LFS](https://docs.github.com/en/repositories/working-with-files/managing-large-files/installing-git-large-file-storage)


> __Important__: Git LFS is required for development. Builds may fail or assets may be missing if Git LFS is not installed and initialized before cloning the repository.

#### Override docker settings

The package provides default settings for Docker Compose in `docker-compose.yml`. Most of the time these are sufficient.

An optional `docker-compose.override.yml` file can be created to selectively override specific values, or to define entirely new services.

For services that are defined in both files, Docker Compose applies merge rules that are documented in [the official Docker Compose documentation](https://docs.docker.com/compose/extends/).

#### Start the container

If you have other (daemonized) containers running, you might want to stop them first:

```bash
docker stop $(docker ps -q)
```

To start, run:

```bash
docker-compose up
```

It's advised to not daemonize `docker-compose` so you can turn it off (`CTRL+C`) quickly when you're done working.
However, if you'd like to daemonize it, you have to add the flag `-d`:

```bash
docker-compose up -d
```

#### Optionally purge existing installation

If you already had the package installed, and want a clean start:

```bash
docker-compose exec web rm composer.lock
docker-compose exec web rm -rf vendor/
docker-compose exec web rm -rf build/
```

#### Install and build

Install dependencies, build artifacts, and install Drupal.

```bash
# This will trigger pnpm commands to build assets.
docker-compose exec web composer install
docker-compose exec web ./vendor/bin/run drupal:site-install
```

#### Visit the development site

Using default configuration, the development site files should be available in the `build` directory and the development site should be available at: [http://127.0.0.1:8080/build](http://127.0.0.1:8080/build) or [http://web:8080/build](http://web:8080/build).

#### Run code review

Run the grumphp checks:

```bash
docker-compose exec web ./vendor/bin/grumphp run
```
or
```bash
docker-compose exec web ./vendor/bin/run toolkit:code-review
```

#### Run phpunit tests

Run the phpunit tests:

```bash
docker-compose exec web ./vendor/bin/phpunit
```
or, using the toolkit command as in the pipeline:
```bash
docker-compose exec web ./vendor/bin/run toolkit:test-phpunit --junit
```

## Rebuild assets during development

To rebuild assets with pnpm during development, without having to run `composer install` or `composer update`:

```bash
docker-compose exec web pnpm install --frozen-lockfile --ignore-scripts
docker-compose exec web pnpm run build
# or, for continuous updates:
docker-compose exec web pnpm run watch
```

`blockExoticSubdeps` in `pnpm-workspace.yaml` blocks transitive Git and URL
dependencies. Direct Git or URL dependencies remain allowed and must be explicitly
reviewed when changing `package.json`.

## Visual regression testing (Playwright)

The tests live under `tests/vrt/`. Each scenario in `tests/vrt/vrt.scenarios.json` takes one screenshot
at four viewports and compares it with the reference in `tests/vrt/screenshots/<viewport>/<id>.png`
(stored with Git LFS). A new pattern needs a new entry in `vrt.scenarios.json`.

The code is split in two so the engine can be extracted into its own component:

- `tests/vrt/engine/`: project agnostic code, single entry point `engine/index.js`
  (`defineVrtConfig()` and `registerScenarios()`).
- Everything else is project data: `vrt.config.json` (base URL, viewports, tolerance, paths, global
  hooks), `vrt.scenarios.json` (scenario list), `support/` (CSS and hook scripts), and the two shims
  `playwright.config.js` and `vrt.spec.js`.

Hooks are arrays run in order. An entry is a script reference, or `{ "script": "...", "options": { ... } }`.
A reference is one of:

- `builtin:<name>`: a hook shipped with the engine (`engine/hooks/<name>.js`). Available: `builtin:placeholder-images` (options: `hosts`, `background`, `foreground`, `fallbackSize`).
- a path relative to `tests/vrt/`, e.g. `support/scripts/login.js`.
- a module specifier resolved from `tests/vrt/`, e.g. `@scope/preset/login`.

A script is a CommonJS module exporting an async function that receives `{ page, config, baseUrl, options, ... }`.

- `hooks.global.pre` / `hooks.global.post` (config): once per run. The session created by `pre`
  (e.g. login) is shared by all scenarios.
- `hooks.page.pre` (config): before navigating, on every scenario page (e.g. image interception).
- `hooks.pre` / `hooks.post` (scenario): after navigation, only for that scenario.

A scenario's `selector` is a single CSS selector string. If it matches several elements, the screenshot is the area covering all of them.

### Components that need interaction

Some components only show their real state after a click, for example an open modal. Add a second
scenario for that state, next to the plain one, with a `support/scripts/interact.js` entry in
`hooks.pre`:

```json
{
  "id": "modal_open",
  "url": "admin/appearance/ui/patterns/modal",
  "selector": ".modal.show .modal-content",
  "hooks": {
    "pre": [
      {
        "script": "support/scripts/interact.js",
        "options": { "click": ["[data-bs-toggle=\"modal\"]"], "waitFor": ".modal.show" }
      }
    ]
  }
}
```

| Option | Description |
| --- | --- |
| `click` | Selectors to click, in order. Only the first match of each is clicked. |
| `waitFor` | Selector that must be visible before the screenshot. |
| `minViewportWidth` | Skips the scenario at viewports narrower than this width, in pixels. |
| `maxViewportWidth` | Skips the scenario at viewports wider than this width, in pixels. |

After the clicks, the hook waits until the Bootstrap transitions end. Use the viewport options
for states that exist only at some breakpoints, for example a navbar toggler below `lg`
(`"maxViewportWidth": 991`). The report shows the skipped viewports as skipped.

`support/scripts/activate-inpage-navigation.js` marks the first inpage navigation link as active.
The component is hidden below `md` until a link is active, and the preview page has no scroll spy.

Run the commands inside the `web` container: the references are generated there, and the CI uses the
same container.

### Prerequisites

- An installed site (see above), reachable at `http://localhost:8080/build`. Override the target with the `VRT_BASE_URL` environment variable if needed.
- Valid credentials. The default `admin` / `admin` values can be overridden with `DRUPAL_USER` and `DRUPAL_PASS`.
- Reference screenshots pulled with Git LFS: `git lfs pull`.
- The Playwright browser: `docker compose exec web pnpm run vrt:install`

### Available commands

- `docker compose exec web pnpm run vrt:test` – compares the current UI against the references. Open `tests/vrt/html_report/index.html` to see the differences.
- `docker compose exec web pnpm run vrt:update` – updates the references that changed. Review the report first, then commit the updated screenshots with your change.
- To run only some scenarios, add a filter, for example: `docker compose exec web pnpm run vrt:test -g button`.

## Patch BCL components

BCL components use [pnpm's native patches](https://pnpm.io/cli/patch), which are
applied during installation even when lifecycle scripts are disabled.

Extract the installed package for editing:

```bash
docker-compose exec web pnpm patch @openeuropa/bcl-theme-default@1.17.1
```

Edit the files in the directory printed by pnpm, then save the patch using that
directory's path:

```bash
docker-compose exec web pnpm patch-commit <edit-directory>
docker-compose exec web pnpm run build
```

Commit the patch in `patches/`, its `patchedDependencies` entry in
`pnpm-workspace.yaml`, and the updated `pnpm-lock.yaml`. To patch a different BCL
version after upgrading, replace the old patch entry with one for the installed
version.

## Contribute

Please read [the full documentation](https://github.com/openeuropa/openeuropa) for details on our code of conduct, and the process for submitting pull requests to us.

## Versioning

We use [SemVer](http://semver.org/) for versioning. For the available versions, see the [tags on this repository](https://github.com/openeuropa/oe_bootstrap_theme/tags).

## Upgrade from older versions

### Upgrade to 1.0.0-beta2

Dependencies to the following packages have been removed in composer.json:

* drupal/description_list_field
* openeuropa/oe_content
* openeuropa/oe_media
* openeuropa/oe_paragraphs

Be sure to require the component if you need any of them.

### Upgrade to 1.0.0-alpha8

#### Paragraphs migration

Paragraphs-related theming and functionality has been moved from the [OpenEuropa Bootstrap base theme](https://github.com/openeuropa/oe_bootstrap_theme) to [OpenEuropa Whitelabel](https://github.com/openeuropa/oe_whitelabel).

If you are using `openeuropa/oe_whitelabel`, and you want paragraphs functionality, you should upgrade it to `1.0.0-alpha6` or higher, and refer to the upgrade instructions found there.
