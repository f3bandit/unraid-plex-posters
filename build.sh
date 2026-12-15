#!/bin/bash
# Build the Plex Poster Fixer plugin package (plex.posters-<version>.txz) from src/plex.posters.
# Usage: build.sh [output-dir]      (version is read from plex.posters.plg)
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd)
out=${1:-"$here/dist"}
ver=$(sed -n 's/^<!ENTITY version *"\([^"]*\)">/\1/p' "$here/plex.posters.plg")
[ -n "$ver" ] || { echo "no version in plex.posters.plg" >&2; exit 1; }
tmp=$(mktemp -d); trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/usr/local/emhttp/plugins" "$out"
cp -r "$here/src/plex.posters" "$tmp/usr/local/emhttp/plugins/"
find "$tmp" -type d -exec chmod 755 {} +
find "$tmp" -type f -exec chmod 644 {} +
chmod 755 "$tmp/usr/local/emhttp/plugins/plex.posters/scripts/"*.sh
tar --owner=0 --group=0 --numeric-owner --sort=name --mtime="@0" -C "$tmp" -cJf "$out/plex.posters-$ver.txz" usr
( cd "$out" && sha256sum "plex.posters-$ver.txz" | tee "plex.posters-$ver.txz.sha256" )