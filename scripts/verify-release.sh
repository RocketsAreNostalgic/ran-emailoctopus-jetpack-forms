#!/usr/bin/env sh
# Build the distributable twice and require byte-for-byte deterministic output.
set -eu

root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
workspace=$(mktemp -d)
first_output="$workspace/first"
second_output="$workspace/second"

cleanup() {
	rm -rf "$workspace"
}

trap cleanup EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

sh "$root/scripts/build-release.sh" "$first_output"
sh "$root/scripts/build-release.sh" "$second_output"

first_archive=$(sh "$root/scripts/release-archive-path.sh" "$first_output")
second_archive=$(sh "$root/scripts/release-archive-path.sh" "$second_output")

if ! cmp -s "$first_archive" "$second_archive"; then
	echo 'Release archives are not byte-for-byte deterministic.' >&2
	exit 1
fi

if unzip -Z1 "$first_archive" | grep -E '\.md$' | grep -Evq '^[^/]+/(CHANGELOG|README)\.md$'; then
	echo 'Repository-only documentation leaked into the release archive.' >&2
	exit 1
fi

if unzip -Z1 "$first_archive" | grep -Eq '(ran_octopus_forms|ran_forms_settings|ran-octopus-forms)'; then
	echo 'A removed legacy identifier leaked into a release archive path.' >&2
	exit 1
fi

if unzip -p "$first_archive" | LC_ALL=C grep -aEq '(ran_octopus_forms|ran_forms_settings|ran-octopus-forms)'; then
	echo 'A removed legacy identifier leaked into release archive contents.' >&2
	exit 1
fi

echo 'Verified deterministic release archive, repository-only exclusions, and clean public identifiers.'
