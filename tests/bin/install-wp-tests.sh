#!/usr/bin/env bash

set -euo pipefail

: "${WP_VERSION:=7.0.4}"
: "${WP_CORE_DIR:=/tmp/wp-tests/wordpress}"
: "${WP_TESTS_DIR:=/tmp/wp-tests/wordpress-tests-lib}"

cache_root="$(dirname "${WP_CORE_DIR}")"
version_file="${cache_root}/.wordpress-test-version"

if [[ ! -f "${version_file}" ]] || [[ "$(<"${version_file}")" != "${WP_VERSION}" ]]; then
	rm -rf "${WP_CORE_DIR}" "${WP_TESTS_DIR}"
	mkdir -p "${cache_root}"

	archive="${cache_root}/wordpress-${WP_VERSION}.tar.gz"
	curl --fail --location --retry 3 --silent --show-error \
		"https://wordpress.org/wordpress-${WP_VERSION}.tar.gz" \
		--output "${archive}"
	tar -xzf "${archive}" -C "${cache_root}"
	rm -f "${archive}"

	svn export --quiet \
		"https://develop.svn.wordpress.org/tags/${WP_VERSION}/tests/phpunit/" \
		"${WP_TESTS_DIR}"

	printf '%s\n' "${WP_VERSION}" > "${version_file}"
fi

cp /app/tests/wp-tests-config.php.dist "${WP_TESTS_DIR}/wp-tests-config.php"
