# StatusDeck

StatusDeck is a self-hostable public status dashboard for HTTP/HTTPS endpoints. It is built with Laravel 12, PHP 8.3+, SQLite, Blade, and vanilla JavaScript/CSS; there is no frontend build step or external CDN.

## Quick start with Docker

```sh
docker compose up --build
```

Open [http://localhost:8080](http://localhost:8080). The container creates its application key, migrates and seeds SQLite, starts the web server, and checks due monitors every five seconds. Set `STATUSDECK_PORT` to choose another host port.

## Run with PHP

```sh
composer install
cp .env.example .env
mkdir -p database
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

In another terminal, run `php artisan schedule:work` for recurring checks, or run `php artisan statusdeck:check` to check monitors that are due. Use `php artisan statusdeck:check --all` to check every monitor immediately.

## Features

- Responsive dark status dashboard with overall health, monitor cards, 30-check sparklines, 24-hour uptime, incident history, and recent check logs.
- Inline create, edit, and delete controls; public monitor writes are rate-limited.
- JSON summary at `/api/status` and SVG badges at `/badge/{id}.svg`.
- Checks use verified TLS, bounded timeouts, redirect validation, and public-address-only targets to prevent requests to private/local networks.
- Example monitors are seeded automatically. Adjust or remove them from the dashboard.

## License

This project is released under [CC0 1.0 Universal](LICENSE).

## Hosting note

GitHub Pages only serves static files and cannot run PHP or Laravel. Host StatusDeck on a container/PHP service such as Railway, Render, Fly.io, or a VPS.
