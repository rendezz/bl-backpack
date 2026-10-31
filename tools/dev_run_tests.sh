#!/bin/bash
# Runs the PHPUnit suite in a Docker container (PHP 8.4 with the required extensions).
# Usage: tools/dev_run_tests.sh [--rebuild] [phpunit arguments]
# e.g  : tools/dev_run_tests.sh --filter JsonApiRequestHelperTest

set -e

IMAGE=bl-backpack-tests
ROOT="$(cd "$(dirname "$0")/.." && pwd)"

if [ "$1" == "--rebuild" ]; then
  shift
  docker rmi "$IMAGE" 2>/dev/null || true
fi

if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  docker build -t "$IMAGE" -f "$ROOT/tools/Dockerfile.tests" "$ROOT/tools"
fi

CACHE="${COMPOSER_HOME:-$HOME/.composer}"
mkdir -p "$CACHE"

TTY=""
[ -t 1 ] && TTY="--tty"

docker run --rm --interactive $TTY \
  --volume "$CACHE":/tmp/composer \
  --volume "$ROOT":/app \
  --env COMPOSER_HOME=/tmp/composer \
  -u "$(id -u):$(id -g)" \
  "$IMAGE" \
  bash -c 'if [ ! -x vendor/bin/phpunit ]; then composer install --no-interaction; fi && vendor/bin/phpunit "$@"' -- "$@"
