#!/usr/bin/env bash
set -euo pipefail
umask 077

# OpenSSH invokes this script through the dedicated key's forced command.
IFS=' ' read -r protocol action release operation extra <<< "${SSH_ORIGINAL_COMMAND:-}"
[[ $protocol == bids-deploy && -z $extra ]]
[[ $release =~ ^[0-9]+-[0-9]+$ && $operation =~ ^[0-9]+-[0-9]+$ ]]
cd "$HOME/bids-rtc"

case "$action" in
  receive)
    [[ $release == "$operation" ]]
    [[ -d incoming-$release && ! -L incoming-$release ]]
    set -o noclobber
    cat > "incoming-$release/release.tar.gz"
    ;;
  prepare|stage|verify)
    [[ $release == "$operation" ]]
    exec /bin/bash bin/activate.sh "$action" "$release" "$operation"
    ;;
  promote|rollback|undo|previous)
    exec /bin/bash bin/activate.sh "$action" "$release" "$operation"
    ;;
  *) exit 2 ;;
esac
