#!/usr/bin/env bash
set -euo pipefail

: "${LOLIPOP_SSH_KEY:?Missing deploy key}"
: "${LOLIPOP_KNOWN_HOSTS:?Missing verified SSH host key}"
[[ $LOLIPOP_USER =~ ^[a-zA-Z0-9_.@-]+$ ]]
[[ $LOLIPOP_URL =~ ^https://[A-Za-z0-9.-]+$ ]]
operation="${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}"
[[ $operation =~ ^[0-9]+-[0-9]+$ ]]

known_hosts="$RUNNER_TEMP/lolipop-known-hosts"
key="$RUNNER_TEMP/lolipop-key"
trap 'rm -f -- "$key"' EXIT
(umask 077; printf '%s\n' "$LOLIPOP_KNOWN_HOSTS" > "$known_hosts"; printf '%s\n' "$LOLIPOP_SSH_KEY" > "$key")
unset LOLIPOP_SSH_KEY
options=(-i "$key" -o IdentitiesOnly=yes -o BatchMode=yes -o "UserKnownHostsFile=$known_hosts" -o StrictHostKeyChecking=yes -o ConnectTimeout=15)
target="$LOLIPOP_USER@ssh.lolipop.jp"
remote() {
  ssh -p 2222 "${options[@]}" "$target" /bin/bash -s -- "$1" "$release" "$operation" < deploy/lolipop/activate.sh
}
smoke() {
  local origin=$1 headers page asset private_path status
  shift
  headers="$RUNNER_TEMP/lolipop-response-headers"
  page="$RUNNER_TEMP/lolipop-index"
  curl -fsS --max-time 20 --retry 2 "$@" "$origin/health" |
    jq -e --arg release "$release" '.release == $release' >/dev/null || return 1
  curl -fsS --max-time 20 --retry 2 "$@" "$origin/api/" |
    jq -e '.server_name | type == "string"' >/dev/null || return 1
  curl -fsS --max-time 20 --retry 2 "$@" -D "$headers" "$origin/" -o "$page" || return 1
  tr -d '\r' < "$headers" | grep -Fxi "X-Bids-Release: $release" >/dev/null || return 1
  asset=$(grep -oE "/static/$release/assets/[A-Za-z0-9_.-]+\.js" "$page" | head -1) || return 1
  curl -fsS --max-time 20 --retry 2 "$@" "$origin$asset" -o /dev/null || return 1
  for private_path in '/shared/config.php' '/backend/config/prod/default.php' '/.env' '/.git/config'; do
    status=$(curl -sS --max-time 20 "$@" -o /dev/null -w '%{http_code}' "$origin$private_path") || return 1
    if [[ $status != 403 && $status != 404 ]]; then
      printf 'Expected access to be denied for %s (HTTP %s)\n' "$private_path" "$status" >&2
      return 1
    fi
  done
}

case "$ACTION" in
  stage)
    release=$operation
    [[ $LOLIPOP_STG_URL =~ ^https://[A-Za-z0-9.-]+$ && $LOLIPOP_STG_URL != "$LOLIPOP_URL" ]]
    [[ $LOLIPOP_STG_KEY =~ ^[A-Za-z0-9_-]{32,}$ ]]
    remote prepare
    ssh -p 2222 "${options[@]}" "$target" "cat > bids-rtc/incoming-$release/release.tar.gz" < "$RUNNER_TEMP/release.tar.gz"
    remote stage
    smoke "$LOLIPOP_STG_URL" -H "X-Bids-Staging-Key: $LOLIPOP_STG_KEY"
    remote verify
    printf 'Verified staging release: `%s`\n' "$release" >> "$GITHUB_STEP_SUMMARY"
    ;;
  promote|rollback)
    release=$RELEASE_ID
    [[ $release =~ ^[0-9]+-[0-9]+$ ]]
    remote "$ACTION"
    if ! smoke "$LOLIPOP_URL"; then
      remote undo
      exit 1
    fi
    previous=$(remote previous)
    printf 'Production release: `%s`\n' "$release" >> "$GITHUB_STEP_SUMMARY"
    if [[ $previous != - ]]; then
      printf 'Rollback release: `%s`\n' "$previous" >> "$GITHUB_STEP_SUMMARY"
    fi
    ;;
  *) exit 2 ;;
esac
