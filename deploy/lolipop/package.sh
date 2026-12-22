#!/usr/bin/env bash
set -euo pipefail

output=${1:?Supply the output archive path}
repo=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)
stage=$(mktemp -d)
trap 'rm -rf -- "$stage"' EXIT
cd "$repo"

dist=dev/frontend/project/dist
test -s "$dist/index.html"
test -s dev/backend/vendor/autoload.php
for path in "$dist" "$dist/index.html" "$dist/assets" "$dist/i18n"; do
  if [[ -L $path ]]; then
    printf '%s\n' 'Frontend package cannot contain symbolic links' >&2
    exit 1
  fi
done

mkdir -p "$stage/frontend" "$stage/backend/config/prod" "$stage/backend/public"
cp "$dist/index.html" "$stage/frontend/"
if [[ -d $dist/assets ]]; then
  if [[ -n $(find "$dist/assets" -type l -print -quit) ]]; then
    printf '%s\n' 'Frontend package cannot contain symbolic links' >&2
    exit 1
  fi
  while IFS= read -r -d '' file; do
    name=${file#"$dist/"}
    if [[ $name =~ ^assets/([A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(js|css|svg|png|ico|webp|woff2)$ ]]; then
      mkdir -p "$stage/frontend/${name%/*}"
      cp "$file" "$stage/frontend/$name"
    fi
  done < <(find "$dist/assets" -type f -print0)
fi
for locale in en ja; do
  if [[ -f $dist/i18n/$locale.json && ! -L $dist/i18n/$locale.json ]]; then
    mkdir -p "$stage/frontend/i18n"
    cp "$dist/i18n/$locale.json" "$stage/frontend/i18n/"
  fi
done
cp -a dev/backend/src dev/backend/vendor "$stage/backend/"
cp dev/backend/config/{dependencies,routes}.php "$stage/backend/config/"
cp dev/backend/config/prod/default.php "$stage/backend/config/prod/"
cp dev/backend/public/index.php "$stage/backend/public/"
find "$stage" -type d -exec chmod 755 {} +
tar -C "$stage" -czf "$output" .
