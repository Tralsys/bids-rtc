#!/usr/bin/env bash
set -euo pipefail
umask 077

action=${1:?Action required}
id=${2:?Release ID required}
[[ $id =~ ^[0-9]+-[0-9]+$ ]] || exit 2
cd "$HOME/bids-rtc"
mkdir .deploy-lock
cleanup() {
  local status=$?
  if [[ -f .deploy-lock/state ]]; then rm .deploy-lock/state; fi
  rmdir .deploy-lock
  exit "$status"
}
trap cleanup EXIT
test -s shared/config.php
test -s shared/gateway.php
test -s shared/staging.php
mkdir -p releases changes
operation=${3:-$id}
[[ $operation =~ ^[0-9]+-[0-9]+$ ]] || exit 2
production=- previous=- candidate=- verified=-
if [[ -f state ]]; then
  { read -r production; read -r previous; read -r candidate; read -r verified; } < state
  for value in "$production" "$previous" "$candidate" "$verified"; do
    [[ $value == - || $value =~ ^[0-9]+-[0-9]+$ ]] || exit 2
  done
fi

save() {
  printf '%s\n' "$production" "$previous" "$candidate" "$verified" > .deploy-lock/state
  mv -f .deploy-lock/state state
}
snapshot() {
  (set -o noclobber; printf '%s\n' "$production" "$previous" "$candidate" "$verified" > "changes/$operation")
}
check_release() {
  test -s "releases/$1/frontend/index.html"
  test -s "releases/$1/backend/vendor/autoload.php"
}

case "$action" in
  prepare)
    [[ ! -e releases/$id && ! -L releases/$id ]]
    mkdir "incoming-$id"
    ;;
  stage)
    [[ ! -e releases/$id && ! -L releases/$id ]]
    mkdir "incoming-$id/unpacked"
    tar -xzf "incoming-$id/release.tar.gz" -C "incoming-$id/unpacked"
    mv "incoming-$id/unpacked" "releases/$id"
    check_release "$id"
    candidate=$id verified=-
    save
    rm "incoming-$id/release.tar.gz"
    rmdir "incoming-$id"
    ;;
  verify)
    [[ $candidate == "$id" ]] || exit 3
    verified=$id
    save
    ;;
  promote)
    [[ $candidate == "$id" && $verified == "$id" ]] || exit 3
    check_release "$id"
    snapshot
    previous=$production production=$id candidate=- verified=-
    save
    ;;
  rollback)
    [[ $previous == "$id" ]] || exit 3
    check_release "$id"
    snapshot
    previous=$production production=$id
    save
    ;;
  undo)
    # Restore the exact preceding production state if the HTTPS check failed.
    [[ $production == "$id" ]] || exit 3
    { read -r production; read -r previous; read -r candidate; read -r verified; } < "changes/$operation"
    save
    ;;
  previous)
    printf '%s\n' "$previous"
    ;;
  *) exit 2 ;;
esac
