#!/bin/bash

if [ -z "$1" ]; then
  echo "Usage: $0 <composer-command>"
  echo "e.g  : $0 install"
  exit 1
fi

docker run --rm --interactive --tty \
  --volume ${COMPOSER_HOME:-$HOME/.composer}:/tmp \
  --volume $PWD:/app \
  -u $(id -u):$(id -g) \
  composer "$@"