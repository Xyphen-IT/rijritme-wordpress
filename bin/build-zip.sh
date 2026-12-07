#!/usr/bin/env bash
# Builds dist/rijritme-<version>.zip with only the files WordPress needs.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n 's/^ \* Version: *//p' rijritme.php | tr -d '[:space:]')
build=$(mktemp -d)
trap 'rm -rf "$build"' EXIT

mkdir -p "$build/rijritme" dist
cp -R rijritme.php uninstall.php readme.txt LICENSE includes assets "$build/rijritme/"
rm -f "dist/rijritme-$version.zip"
(cd "$build" && zip -qr - rijritme) > "dist/rijritme-$version.zip"
echo "dist/rijritme-$version.zip"
