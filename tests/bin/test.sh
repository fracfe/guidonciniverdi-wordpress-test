#!/usr/bin/env bash

set -euo pipefail

repository_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
compose=(docker compose --project-directory "${repository_root}" --file "${repository_root}/compose.test.yml")

cleanup() {
	"${compose[@]}" down --remove-orphans
}
trap cleanup EXIT INT TERM

"${compose[@]}" up --detach --wait wp-tests-db
"${compose[@]}" run --rm wp-tests "$@"
