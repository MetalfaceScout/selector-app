#!/usr/bin/env bash
#
# Copies the lfstats games downloaded on this machine to the server, so the server
# doesn't have to download thousands of them again.
#
# Run it on your own machine, not the server, after the first deploy:
#
#     ./push-games.sh you@your-server
#
# Log in as a user who can sudo; it may ask for the server password. Games the server
# already has are left alone, so it is safe to run again.

set -Eeuo pipefail

# Where the app lives on the server, and the user it runs as. See deploy.sh.
readonly APP_DIR=${APP_DIR:-/var/www/selector}
readonly APP_USER=${APP_USER:-selector}

if [[ $# -ne 1 ]]; then
    echo "Usage: ./push-games.sh you@your-server" >&2
    exit 1
fi

server=$1
cd "$(dirname "$(realpath "$0")")/storage/app/private"

if [[ ! -f lfstats/games.json || ! -d lfstats/games ]]; then
    echo "No games here yet. Run: php artisan app:lfstats-download-games" >&2
    exit 1
fi

archive=$(mktemp)
trap 'rm -f -- "${archive:?}"' EXIT

tar --exclude='*.tmp' -czf "$archive" lfstats
echo "Sending $(find lfstats/games -name '*.json' | wc -l) games ($(du -h "$archive" | cut -f1)) to $server"

remote=$(ssh "$server" mktemp)
[[ $remote == /tmp/* ]] || { echo "The server gave an unexpected temporary path: $remote" >&2; exit 1; }
scp -q "$archive" "$server:$remote"

# The app's user unpacks it, so the app owns the files.
ssh -t "$server" "chmod 644 '$remote' && sudo -u '$APP_USER' tar -xzf '$remote' --skip-old-files -C '$APP_DIR/storage/app/private'; status=\$?; rm -f '$remote'; exit \$status"

echo "Done. To train on them now, run this on the server:"
echo "    cd $APP_DIR && sudo -u $APP_USER php artisan app:predictor-update"
