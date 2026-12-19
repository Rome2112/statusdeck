#!/bin/sh
set -eu

php artisan migrate --seed --force

(
    while :; do
        if ! php artisan statusdeck:check; then
            echo "[StatusDeck] Scheduled check run failed; it will retry." >&2
        fi
        sleep "${CHECK_LOOP_SECONDS:-5}"
    done
) &

exec php artisan serve --host=0.0.0.0 --port=8000
