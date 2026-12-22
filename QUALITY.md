# PHP quality acceptance

This repository retains WordPress 6.8+ / PHP 8.0+ and its existing installed
Jetpack/WordPress, generated POT, immutable Admin Shell, archive/install and
Plugin Check evidence. Issue #36 owns residual quality after completed release
migration; new quality work does not reopen that migration.

## Blocking analysis

`composer analyze` runs PHPStan at blocking level 5, with a PHP 8.0 target and a
1 GB ceiling. A measured 512 MB run exhausted memory. It covers every maintained
PHP file: the plugin entrypoint, `uninstall.php`, `includes/` with the generated
Admin Shell copy, `scripts/`, and `tests/` with the test configuration template.
Locked WordPress 6.8-generation and WP-CLI stubs and the WordPress test library
provide symbols. Analysis-only bootstrap constants model runtime-derived paths
and the WordPress duration constant without executing hooks.

`treatPhpDocTypesAsCertain` is off because PHPDoc doesn't enforce types at
runtime, so guards on data from outside the plugin stay in place. There is no
baseline. Two inline ignores of `function.alreadyNarrowedType`, in
`IntegrationResolver::supports_portable_forms()` and
`JetpackForms::get_feedback_form_id()`, keep the `method_exists` checks for older
Jetpack versions: analysis sees the test double, which always has the methods.

## Scope and retained tests

PHPCS/PHPCBF select every PHP file outside `vendor/` and `node_modules/` with the
shared RANWordPressPlugin rules, local text domain, global prefixes and
compatibility range. `phpcs.xml.dist` and inline annotations give the reason for
each `PrefixAllGlobals` exception. There is no
PHP-CS-Fixer to retire. The generated Admin Shell also retains its immutable
package/provenance check; its locked source reference does not move here.

PHPUnit and `scripts/smoke-saved-form.php` require installed WordPress/Jetpack;
static analysis covers them, but doesn't replace running them there. PHPUnit runs on a single site and,
with `WP_MULTISITE=1`, on a network. Runtime analysis covers all shipped
PHP. Syntax failure controls, formatter repeatability and final native/review/
merge evidence are separately recorded in #36; UI work remains deferred.

The native Quality job now compares PHP files in the finished release ZIP with
direct PHPStan paths. A disposable ZIP containing an uncovered root PHP file
proves packaging changes fail until the analysis scope is updated. Imported
or excluded PHPStan paths require review. The check does not alter the archive,
the blocking level-5 floor or installed behavior tests.

## Plugin Check

CI runs Plugin Check on the release ZIP through the shared
[Plugin Check workflow](https://github.com/RocketsAreNostalgic/.github/blob/main/docs/quality/QUALITY_WORKFLOWS.md#plugin-check),
and fails on errors and warnings. `.github/plugin-check-exceptions.json` lists
the accepted findings and why each one is needed.

## Syntax and formatter acceptance

The syntax runner now rejects an empty selection and remains NUL-delimited.
`composer test` uses the real runner/parser in disposable fixtures to prove malformed
PHP, shell-sensitive filenames, dependency/Git pruning, partial-discovery failure
and PHP-process failure behavior. Config-driven PHPCS/PHPCBF tests cover the
entrypoint, runtime, tests and installed-host smoke script, prove formatting
failures and repairs, and verify byte-stable repeated fixes. Python 3 is required
for these ordinary controls; the native runners already provide it.

The smoke script now joins the shared standards scope without exceptions. Its
execution remains in installed WordPress/Jetpack, separate from the ordinary
quality regressions. The existing installed behavior suites, generated POT,
immutable Admin Shell and release/archive gates remain required. Final native
CI/review and main evidence are recorded in #36.

Maintained `tests/wp-tests-config.php.template` is explicitly included in syntax
and PHP-tokenized PHPCS/PHPCBF selection. Actual-command regressions introduce
malformed PHP and formatting defects in this template, and snapshot repeatability
includes its bytes. Its `$table_prefix` assignment has one narrow exception because
WordPress requires that configuration global; other template checks remain active.
