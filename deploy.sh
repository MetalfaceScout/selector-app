#!/usr/bin/env bash
#
# Deploys the latest pushed commit of the checked-out branch on this server.
#
# Run it on the server as the user the app runs as, from any folder:
#
#     sudo -u selector /var/www/selector/deploy.sh
#
# The first run also installs the app: it generates APP_KEY, creates the SQLite
# database and seeds the centers. It needs a filled-in .env next to this script.
#
# The site is in maintenance mode from the moment the new code arrives until it
# is built and migrated. If a step fails, the site stays in maintenance mode, so
# nobody sees a half-updated app: fix the problem and run this script again.

set -Eeuo pipefail

# Keep this many database backups in database/backups.
readonly BACKUPS_TO_KEEP=10

step() {
    printf '\n\033[1m==> %s\033[0m\n' "$1"
}

fail() {
    printf '\n\033[31mDeploy failed: %s\033[0m\n' "$1" >&2
    exit 1
}

# Pulling the new code can rewrite this file while bash is still reading it.
# Everything runs inside main(), which bash reads whole before the first step.
main() {
    cd "$(dirname "$(realpath "$0")")"

    [[ -f .env ]] || fail "there is no .env in $PWD. Copy .env.example to .env and fill it in first."
    check_tools

    step "Fetching $(git rev-parse --abbrev-ref HEAD) from GitHub"
    git fetch --quiet origin
    # The server mirrors GitHub, so a file edited here would be overwritten.
    if ! git diff --quiet HEAD; then
        git status --short --untracked-files=no
        fail "these files were changed on the server and would be overwritten. Undo the changes (git checkout -- <file>) or commit them on your machine and push, then run this again."
    fi
    echo "Deploying $(git log -1 --format='%h %s' '@{upstream}')"

    local first_deploy=false
    [[ -f vendor/autoload.php ]] || first_deploy=true

    if [[ $first_deploy == false ]]; then
        step "Entering maintenance mode"
        # A failed earlier deploy can leave the app unable to boot, and then it can't
        # switch itself off either. Carry on: this deploy is what fixes it.
        php artisan down --render="errors::503" --refresh=15 --retry=60 ||
            echo "Could not enter maintenance mode. Carrying on with the deploy."
        trap 'printf "\nThe site is still in maintenance mode. Run this script again once the problem is fixed,\nor run \"php artisan up\" to reopen it as it is.\n" >&2' ERR
    fi

    step "Updating the code"
    # A reset rather than a pull, so a rebased or force-pushed branch deploys too.
    git reset --hard --quiet '@{upstream}'
    # The previous release's cached config and routes would hide the new ones
    # from Composer and from Wayfinder, which reads the routes during the build.
    rm -f bootstrap/cache/*.php

    step "Installing PHP packages"
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress

    if ! grep -q '^APP_KEY=.' .env; then
        step "Generating APP_KEY"
        php artisan key:generate --force
    fi

    step "Building the frontend"
    npm ci --no-audit --no-fund
    npm run build

    local new_database=false
    if [[ -f database/database.sqlite ]]; then
        step "Backing up the database"
        mkdir -p database/backups
        cp database/database.sqlite "database/backups/database-$(date +%Y-%m-%d-%H%M%S).sqlite"
        ls -1t database/backups/*.sqlite | tail -n +$((BACKUPS_TO_KEEP + 1)) | xargs -r rm --
    else
        new_database=true
    fi

    step "Migrating the database"
    php artisan migrate --force

    if [[ $new_database == true ]]; then
        step "Seeding the centers"
        php artisan db:seed --class=CenterSeeder --force
    fi

    step "Caching config, routes, events and views"
    php artisan optimize

    if [[ $first_deploy == false ]]; then
        step "Leaving maintenance mode"
        trap - ERR
        php artisan up
    fi

    step "Checking the site answers"
    check_site

    if [[ ! -d storage/app/private/lfstats/games ]]; then
        printf '\nThe win predictor has no games to learn from yet. To copy yours here, run this on\nyour own machine: ./push-games.sh you@this-server\n'
    fi

    printf '\n\033[32mDeployed %s.\033[0m\n' "$(git log -1 --format='%h %s')"
}

# Fails before the site goes down if a tool the deploy needs is missing or too old.
check_tools() {
    local tool
    for tool in git php composer npm curl; do
        command -v "$tool" >/dev/null || fail "$tool is not installed, or not on $(id -un)'s PATH."
    done

    # Ubuntu's apt npm (9.2) can't read the lockfile's override that swaps Vite for Vite+.
    local npm_version
    npm_version=$(npm --version)
    if ((${npm_version%%.*} < 10)); then
        fail "npm $npm_version is too old to read package-lock.json. Install a newer one with: sudo npm install -g npm@11"
    fi
}

# Asks nginx on this machine for the home page at APP_URL. Laravel's /up health route
# would answer even in maintenance mode, while the home page goes through the whole
# app and saves a session, so it also fails when PHP can't write to the database.
# --resolve skips DNS, so this works even where the server can't reach its own public IP.
check_site() {
    local url host_port host port
    url=$(grep -m1 '^APP_URL=' .env | cut -d= -f2- | tr -d "\"'")
    host_port=${url#*://}
    host_port=${host_port%%/*}
    host=${host_port%%:*}
    if [[ $host_port == *:* ]]; then
        port=${host_port##*:}
    elif [[ $url == https://* ]]; then
        port=443
    else
        port=80
    fi

    if curl --fail --silent --show-error --output /dev/null --max-time 15 \
        --resolve "$host:$port:127.0.0.1" "$url/"; then
        echo "$url answered OK"
    else
        fail "$url did not answer. Check nginx, PHP-FPM and storage/logs/laravel.log."
    fi
}

main "$@"
exit
