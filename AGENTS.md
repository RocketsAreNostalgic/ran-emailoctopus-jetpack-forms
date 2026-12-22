# AGENTS.md

## Critical: nothing from a local machine goes public

Treat everything on GitHub as public: PR and issue titles and bodies, comments, reviews, commit
messages, branch names, release notes, source, and docs. Editing a post doesn't remove the old text.

- **Never include** a real path from your machine (`/Users/...`, `/home/<name>/...`, `C:\...`,
  `file://...`, a worktree, or a temporary folder), a computer or login name (GitHub usernames are
  fine), a local site's name or URL (plain `localhost` is fine), or a link that only opens on one
  machine (`t3-thread://...`). This includes pasted commands, test output, and screenshots.
- **Write instead** a path inside the repository, or `/path/to/ran-emailoctopus-jetpack-forms` if it has to be absolute.
  To link to a file, use its full `https://github.com/...` address at a commit.
- **Check before you commit or post.** Search the exact text for your home folder, login name, and
  local site names, then run this on it:

    ```sh
    grep -nE '/Users/|/home/|file://|t3-thread:|Local( |%20)Sites|/private/tmp|/var/folders|[A-Za-z]:\\|\.local([^[:alnum:]_-]|$)'
    ```

    Don't go ahead until every match is gone or is a made-up example. Reviewers check the PR's title,
    body, comments, and commit messages as well as the diff.

- **If something is already public,** edit the post, or fix the file in a new commit. Never rewrite
  pushed history. Then tell the owner. Pass this rule on to every agent you brief.

## Project contract

This is the standalone RAN EmailOctopus for Jetpack Forms WordPress plugin
repository inside a larger local WordPress installation. Work in this
directory unless the task explicitly concerns the parent site.

The supported baseline is WordPress 6.8+ and PHP 8.0+. Keep the plugin header,
`composer.json`, PHPCS configuration, CI, and documentation aligned whenever
that compatibility contract changes. Do not raise that baseline as part of
tooling or workflow work.

## Dex: plans and execution record

Use Dex for non-trivial plans and implementation work. Its local state is
private and ignored by Git.

```sh
dex --storage-path .dex status
dex --storage-path .dex create "Short outcome" --description "Scope, acceptance criteria, and checks"
dex --storage-path .dex start <id>
dex --storage-path .dex complete <id> --result "What changed and how it was verified" --commit <sha>
```

- Use one parent task per meaningful outcome and child tasks for independently
  verifiable slices.
- Record decisions, validation, and follow-up work in the Dex task result.
- Do not commit, copy, delete, or externally sync `.dex` without explicit
  direction.
- Keep durable project decisions in tracked Markdown documentation; Dex is the
  working plan and execution ledger, not published project history.

## WordPress skills

The project-scoped WordPress skills live in `.codex/skills/`. Read the relevant
`SKILL.md` before working in its area:

- `wordpress-router` and `wp-project-triage` for initial orientation.
- `wp-plugin-development` for plugin structure, hooks, settings, security,
  and WordPress conventions.
- `wp-wpcli-and-ops` for WP-CLI or operational changes.
- `wp-phpstan` when adding or changing static analysis.

## Development workflow

Install from the tracked locks; never use a setup script that deletes them.

```sh
composer install --no-interaction
pnpm install --frozen-lockfile
pnpm check
pnpm check:generated
composer check
WP_TESTS_DIR=/path/to/wordpress-tests-lib composer test:integration
pnpm release:verify
```

The committed generated asset is
`languages/ran-emailoctopus-jetpack-forms.pot`. Rebuild it
with `pnpm make-pot` when relevant source changes require it, then review and
stage the result. The pre-commit hook checks POT freshness for its configured
source paths; tooling, documentation, and release-only changes must not cause
an unnecessary regeneration.

## Quality profile and ownership

This repository uses the RAN `wordpress-plugin` quality profile.

- `rocketsarenostalgic/coding-standards` owns the organisation-wide PHP, WordPress Coding
  Standards, and PHPCompatibility ancestry. This repository continues to own
  its PHP and WordPress support ranges, source paths, text domain, identity,
  fixtures, and justified PHPCS exceptions.
- `@rocketsarenostalgic/quality-config` owns the shared ESLint, Prettier, and
  Stylelint ancestry. This repository continues to own source selection,
  generated/vendor exclusions, globals, applicability, and product-specific
  exceptions.
- `composer check` is the deterministic PHP source-quality contract that can
  run without provisioning WordPress. WordPress integration PHPUnit remains
  owned by the compatibility matrix.
- `pnpm check` is the deterministic frontend quality contract.
- Release-artifact verification, WordPress/Jetpack compatibility, and the
  accepted findings in `.github/plugin-check-exceptions.json` remain
  repository-owned. Shared quality adoption must not remove or weaken them.
  Plugin Check runs through the shared `plugin-check.yml` at its `directory`
  level.

## Git and commits

Use Conventional Commits with one coherent change per commit. `feat:` and
`fix:` are releasable; use `chore:`, `docs:`, `test:`, `build:`, or `ci:` for
non-release work. Do not commit `vendor/`, `node_modules/`, `.dex`, test
caches, editor-local files, or generated artifacts outside the tracked POT.

## Release automation

Use the global `$release-please` skill before configuring, changing, or
operating this repository's release workflow.

This is a standalone GitHub repository. Release Please should run from `main`
with a manifest-driven PHP release configuration. The WordPress plugin header
and runtime constant in `ran-emailoctopus-jetpack-forms.php`, `readme.txt` stable tag,
`package.json`, tracked POT project version, and `CHANGELOG.md` must agree
with the release version. The normal PHP strategy does not update those
WordPress-specific sources automatically; configure and test explicit
extra-file updates.

`scripts/build-release.sh` and the quality workflow derive archive names from
the plugin metadata and validate them against the release version. Keep
packaging or WordPress.org deployment separate from Release Please.

Release Please owns the version, changelog, canonical PR, tag, and release
identity. Shared Profile B may promote only the exact ZIP and checksum from a
successful merged-main Quality run after the exact Release Please candidate
passes dispatched Quality. The repository manifest remains CI evidence. GitHub
publication is immutable; recovery uses a source/build fix, fresh qualification,
and a new version/tag. WordPress.org deployment is a separate optional observer
of the successful immutable release; its committed contract currently disables
deployment and listing-asset synchronization.

## External AI agent prohibition

Do not invoke, delegate work to, tag, enable, or otherwise use Blacksmith [code]smith,
`@codesmith-bot`, Blacksmith Autofix, Blacksmith CI Tuning, Blacksmith Testbox agents,
or any other Blacksmith AI/agent feature.

Blacksmith may be used only as infrastructure for ordinary GitHub Actions runners where
the repository workflow explicitly specifies a Blacksmith runner.

Do not click or trigger "Enable autofix", do not ask [code]smith to investigate or repair
CI, and do not call Blacksmith agent/MCP/CLI/API features that perform AI inference.

If CI fails, inspect GitHub Actions logs directly and diagnose/fix the failure yourself.

This prohibition is a cost-control requirement and must not be overridden by convenience,
CI failure, review comments, or suggestions from GitHub/Blacksmith UI.
