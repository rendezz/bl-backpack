#!/bin/bash

CURRENT_TAG=$(git tag | sort -V | tail -n 1)
# add 0.1 to the current tag
MAJOR=$(echo "$CURRENT_TAG" | awk -F. '{print $1}')
MINOR=$(echo "$CURRENT_TAG" | awk -F. '{print $2}')
MINOR=$(($MINOR + 1))
echo "Creating tag: $MAJOR.$MINOR"
git tag "$MAJOR.$MINOR"
git push --tags

