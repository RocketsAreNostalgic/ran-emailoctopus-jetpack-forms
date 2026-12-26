# Quality checks

**RAN EmailOctopus for Jetpack Forms technical documentation** · Rockets Are Nostalgic

---

Run these checks before you open a pull request. CI runs the same ones.

## What you need

- Node.js 24.21.0 and pnpm 11.13.1.
- PHP 8.0 or newer, and Composer 2.
- WP-CLI 2.12.0, Python 3, and the `zip` and `unzip` commands.

```sh
composer install --no-interaction
pnpm install --frozen-lockfile
```

## Run the checks

```sh
composer check
pnpm check
pnpm check:generated
pnpm release:verify
```

- `composer check` covers the shared page header, coding standards, PHP syntax, and PHPStan at level 5. It also tests the checks themselves, such as that every PHP file is included.
- `pnpm check` covers `package.json`, JavaScript, styles, formatting and the release workflow.
- `pnpm check:generated` updates the translation template, and fails if that changes it. The template records line numbers, so run this after any PHP change and commit the result.
- `pnpm release:verify` builds the plugin ZIP twice in a temporary folder, and checks its contents and that both copies are identical.

`composer standards:fix` fixes most PHP formatting problems for you, and `pnpm format` does the same for everything else.

Every named function needs a docblock with types. The checks catch a missing one, but not a missing PHP `@return`, so look for that in review. Leave the parameters of hook callbacks without native types, and document them instead, because another plugin can pass something unexpected.

## WordPress tests

These need a MySQL server, and a database you can throw away:

```sh
bash scripts/install-wp-tests.sh wordpress_test root root 127.0.0.1 latest
WP_TESTS_DIR=/tmp/wordpress-tests-lib composer test:integration
```

To run them on a network, add `WP_MULTISITE=1`. They use a stand-in for Jetpack and don't contact EmailOctopus, so try form changes on a real page too.

## Checks that run only in CI

- CI installs the ZIP on the oldest and newest supported WordPress, PHP and Jetpack versions, on a single site and then on a network. To run the network check yourself, use `scripts/check-multisite-install.sh` with a WordPress install you can throw away, because the script turns it into a network.
- [Plugin Check](https://github.com/RocketsAreNostalgic/.github/blob/main/docs/quality/QUALITY_WORKFLOWS.md#plugin-check) runs on the ZIP, and fails on errors and warnings. `.github/plugin-check-exceptions.json` lists each accepted finding and why it's accepted.

## Where next

- [Overview](README.md): what the plugin does, and how to install and use it.
- [Releases](RELEASE.md): how a version is built and published, and what to try by hand first.
