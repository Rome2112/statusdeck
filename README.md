# StatusDeck

StatusDeck has two ways to run:

- **GitHub Pages:** a static, publicly hosted dashboard at [rome2112.github.io/statusdeck](https://rome2112.github.io/statusdeck/). GitHub Actions checks endpoints every five minutes and publishes the latest status, recent history, incidents, JSON report, and SVG badges.
- **Self-hosted Laravel:** a full dashboard with monitor create/edit/delete controls, manual checks, JSON API, and SQLite persistence.

## Enable GitHub Pages

The `Publish StatusDeck Pages` workflow publishes on pushes to `main`, manual dispatch, and a five-minute schedule. It tries to enable Pages automatically; if GitHub requires owner approval, open **Settings → Pages → Build and deployment → Source: GitHub Actions**.

GitHub Pages only serves static files; it cannot run PHP or Laravel. The Pages version therefore has no live CRUD or manual check endpoint. To change its monitors, edit [`monitors.json`](monitors.json) and push to `main`. The static status JSON is at `/statusdeck/status.json`, with badges under `/statusdeck/badge/`.

## Run the full Laravel app

With Docker:

```sh
docker compose up --build
```

Open [http://localhost:8080](http://localhost:8080). The container creates its key, migrates and seeds SQLite, starts the web server, and checks due monitors in the background. Set `STATUSDECK_PORT` to use another host port.

With PHP 8.3+:

```sh
composer install
cp .env.example .env
mkdir -p database
touch database/database.sqlite
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

In another terminal, run `php artisan schedule:work` for recurring checks, or `php artisan statusdeck:check --all` to check every monitor immediately.

## License

Released under [CC0 1.0 Universal](LICENSE).
