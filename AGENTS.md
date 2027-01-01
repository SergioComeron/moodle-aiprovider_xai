# Agent notes for aiprovider_xai

This repository is the Moodle AI provider plugin `aiprovider_xai`. It sends Moodle core text and image actions to the xAI API. Read `docs/PRODUCT.md`, `docs/DESIGN.md`, and `docs/SECURITY.md` before changing behaviour.

## Layout

| Path | Role |
| --- | --- |
| `classes/provider.php` | Provider class: supported actions, API key header, configured check. |
| `classes/abstract_processor.php` | Shared HTTP call, model settings, error handling. |
| `classes/process_*.php` | One processor per action. Summarise and explain reuse generate text. |
| `classes/aimodel/` | Preset Grok and Imagine model classes. |
| `classes/form/`, `classes/hook_listener.php`, `amd/` | Admin settings forms and the model chooser. |
| `classes/privacy/provider.php` | Privacy API metadata. No plugin tables. |
| `classes/model_migration.php`, `classes/system_instruction.php`, `db/upgrade.php` | Preset and instruction rewrites on upgrade. |
| `lang/en/aiprovider_xai.php` | Shipped English strings. |
| `docs/translations/es/` | Spanish reference draft for AMOS. Not a language pack. |
| `tests/` | PHPUnit tests and fixtures. |
| `.github/workflows/moodle-plugin-ci.yml` | CI on GitHub-hosted `ubuntu-24.04` runners. `CI passed` can be the single required check. |
| `.github/workflows/bump-version.yml` | On push to `main`, bumps version, changelog, and tag. |
| `.github/workflows/release.yml` | Tag-driven ZIP, GitHub Release, and Marketplace publish. |
| `.github/release/bump-version.sh` | Next semver, `YYYYMMDDNN` build, and `CHANGES.md` entry. |

Moodle installs the plugin into `ai/provider/xai`. The installable ZIP is built with `git archive --prefix=xai/`. `AGENTS.md` and `docs/` are `export-ignore`. Screenshots stay in `docs/screenshots/` for the README and the Marketplace listing.

## Commands

From a Moodle tree that contains this plugin:

```bash
phpcs --standard=moodle .
```

PHPUnit (Moodle must already be initialised for tests):

```bash
vendor/bin/phpunit --testsuite aiprovider_xai_testsuite
```

Or a single file:

```bash
vendor/bin/phpunit ai/provider/xai/tests/provider_test.php
```

`moodle-plugin-ci` (same jobs as GitHub Actions):

```bash
moodle-plugin-ci install --plugin ./plugin --db-host=127.0.0.1
moodle-plugin-ci phplint
moodle-plugin-ci phpcs --max-warnings 0
moodle-plugin-ci phpdoc --max-warnings 0
moodle-plugin-ci validate
moodle-plugin-ci savepoints
moodle-plugin-ci mustache
moodle-plugin-ci grunt --max-lint-warnings 0
moodle-plugin-ci phpunit --fail-on-warning
```

CI uses PHP 8.2/8.3, Moodle 5.1–5.3, and PostgreSQL or MariaDB. Keep runners GitHub-hosted.

## Branch policy

- Work and pull requests target `dev`.
- `main` is updated only by a release pull request from `dev` into `main`.
- Do not commit feature work directly to `main`.
- Do not bump `$plugin->version`, `$plugin->release`, or `CHANGES.md` by hand for a release. After the release pull request lands on `main`, `.github/workflows/bump-version.yml` does that, commits `chore: bump version …`, and pushes the `vX.Y.Z` tag.
- Marketplace publishing stays on version tags (`vX.Y.Z`) via `release.yml`. Do not add `dev` to that workflow.

## Commit titles

Use a conventional commit prefix on every commit that will land on `dev` or `main`. Squash-merge titles must use the same prefixes, because the version bump reads commit subjects since the latest `vX.Y.Z` tag:

- `feat!:` or `feat(scope)!:` — next major (`1.0.1` → `2.0.0`)
- `feat:` or `feat(scope):` — next minor (`1.0.1` → `1.1.0`)
- any other prefix, including `fix:`, `chore:`, `docs:`, `ci:` — next patch (`1.0.1` → `1.0.2`)

A title with no prefix is treated as a patch. Prefer `fix:` for bug fixes so `CHANGES.md` stays readable.

## Release

1. Land the work on `dev` with conventional squash titles.
2. Open a release pull request from `dev` into `main` and merge it. Do not tag by hand.
3. `bump-version.yml` runs on that push to `main`. It needs the repository secret `PAT_TOKEN`: a fine-grained personal access token limited to this repository, with Contents read and write (Metadata read is included by GitHub). The token owner must be allowed to bypass branch protection on `main`, because the bump commit and the tag are pushed to that protected branch, and a tag pushed with `GITHUB_TOKEN` would not start `release.yml`.
4. The workflow skips its own `chore: bump version` commit. The tag push starts `release.yml`, which builds the ZIP, publishes the GitHub Release, and submits the Marketplace version.

If `PAT_TOKEN` is missing, the bump workflow fails and no tag is created.

## Language strings

Ship English strings only, in `lang/en/aiprovider_xai.php`. Translations go through AMOS (`lang.moodle.org`). `docs/translations/es/aiprovider_xai.php` is reference material for that submission. It is not a shipped language pack. Do not add `lang/es/`.

## Commit identity

Author and committer must be `SergioComeron <sergiocomeron@icloud.com>`. Do not add `Co-authored-by` trailers. Do not mention agents, AI assistants, or Cursor in commit messages or in pull request titles and descriptions. Before every push, run `git log --format=full` and confirm the identity.

## Verify

Use this procedure after a change that can affect install, settings, generation, or tests. A live xAI key is required for steps 2–4. xAI bills that account.

1. **Install.** Copy or unzip the plugin so the folder is `ai/provider/xai`. Open Site administration → Notifications and finish the install. Confirm the plugin appears under AI providers.
2. **Configure the xAI API key.** Sign in at https://console.x.ai/, create a key, then Site administration → General → AI → AI providers. Create an xAI instance, paste the key, save, and enable the instance. Enable generate text, summarise text, explain text, and generate image on that instance. Enable the matching actions on the Text editor and Course assistance placements. Accept the site AI policy as the test user.
3. **Generate text in TinyMCE.** Open a course activity that uses the text editor. Use Generate AI content → AI generate text, send a short prompt, and confirm generated text is returned and can be inserted. Optionally run summarise or explain from a course page.
4. **Image generation, if supported.** In an editor that allows files, use AI generate image with a short prompt. Confirm one image is stored and can be inserted. Skip this step only when the editor or placement cannot generate images.
5. **Run tests.** Run `phpcs --standard=moodle` on the plugin, then PHPUnit for `aiprovider_xai`, or the full `moodle-plugin-ci` sequence above. GitHub Actions on the pull request must be green.
