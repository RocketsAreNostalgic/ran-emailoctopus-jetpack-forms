#!/usr/bin/env bash
#
# Turn a disposable WordPress install into a three-site network, then check that
# each site uses its own profiles and EmailOctopus key, and that deleting the
# plugin removes its data from every site.
#
# Usage: bash scripts/check-multisite-install.sh <wordpress-path>
# The install must already contain Jetpack and this plugin from a release ZIP.
# This changes the install permanently, so never point it at a site you want
# to keep.

set -euo pipefail

wp_path="${1:?Usage: check-multisite-install.sh <disposable-wordpress-path>}"
plugin='ran-emailoctopus-jetpack-forms'
option='ran_emailoctopus_jetpack_forms_settings'
# The smoke script creates a profile with this ID.
profile_id='11111111-1111-4111-8111-111111111111'
smoke_script="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/smoke-saved-form.php"

site() {
	local url="$1"
	shift
	wp "$@" --path="$wp_path" --url="$url"
}

fail() {
	echo "$1" >&2
	exit 1
}

# Create profiles and check their routing, then name one after this site. Leave
# a write lock and a submission result behind too, as an interrupted save and a
# failed subscription would.
save_site_data() {
	site "$1" eval-file "$smoke_script"
	site "$1" option patch update "$option" profiles "$profile_id" label "$2"
	site "$1" option update emailoctopus_api_key "$2-key"
	site "$1" option update "${option}_lock" '{"token":"example","expires_at":1}'
	site "$1" post create --post_title='Example submission' --meta_input='{"_ran_emailoctopus_subscription_status":"failed","_ran_emailoctopus_subscription_error":{"code":"example"}}'
}

# Check that the plugin reads this site's own profile and API key.
assert_site_data() {
	# These are PHP variables, not shell variables.
	# shellcheck disable=SC2016
	EXPECTED="$2" PROFILE_ID="$profile_id" site "$1" eval '
		$store = RAN\EmailOctopusJetpackForms\Settings::get_store();
		$label = is_wp_error( $store ) ? "" : $store["profiles"][ getenv( "PROFILE_ID" ) ]["label"];
		$key   = RAN\EmailOctopusJetpackForms\EmailOctopusApi::get_api_key();
		exit( getenv( "EXPECTED" ) === $label && getenv( "EXPECTED" ) . "-key" === $key ? 0 : 1 );
	' || fail "The plugin did not use the profile and key saved for $1."
}

# Count this plugin's options and submission results straight from the database.
count_saved_data() {
	# shellcheck disable=SC2016
	site "$1" eval '
		global $wpdb;
		echo $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE \"ran\_emailoctopus\_%\" ) + ( SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE \"\_ran\_emailoctopus\_%\" )" );
	'
}

main_url="$(wp option get siteurl --path="$wp_path")"
second_url="${main_url%/}/second"
third_url="${main_url%/}/third"

wp plugin deactivate "$plugin" jetpack --path="$wp_path"
wp core multisite-convert --path="$wp_path"
wp core is-installed --network --path="$wp_path" || fail 'WordPress is not running as a network.'
site "$main_url" site create --slug=second
site "$main_url" site create --slug=third

# Active on one site only.
site "$second_url" plugin activate jetpack
site "$second_url" plugin activate "$plugin"
save_site_data "$second_url" second
assert_site_data "$second_url" second
main_status="$(site "$main_url" plugin get "$plugin" --field=status)"
[ "$main_status" = 'inactive' ] || fail "Expected the plugin to be inactive on the main site, but it is ${main_status}."

# Active on every site.
site "$second_url" plugin deactivate "$plugin" jetpack
site "$main_url" plugin activate jetpack --network
site "$main_url" plugin activate "$plugin" --network
save_site_data "$main_url" main
save_site_data "$third_url" third
assert_site_data "$main_url" main
assert_site_data "$second_url" second
assert_site_data "$third_url" third

for name in main second third; do
	url_name="${name}_url"
	saved="$(count_saved_data "${!url_name}")"
	[ "$saved" = '4' ] || fail "Expected 4 saved items on ${!url_name} before deleting the plugin, but found ${saved}."
done

site "$main_url" plugin deactivate "$plugin" --network
site "$main_url" plugin uninstall "$plugin"
for name in main second third; do
	url_name="${name}_url"
	saved="$(count_saved_data "${!url_name}")"
	[ "$saved" = '0' ] || fail "Deleting the plugin left ${saved} saved items on ${!url_name}."
	key="$(site "${!url_name}" option get emailoctopus_api_key)"
	[ "$key" = "${name}-key" ] || fail "Deleting the plugin changed the EmailOctopus key on ${!url_name}."
done

echo 'Multisite install check passed.'
