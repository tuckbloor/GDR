# GDR Server (Laravel)

GDR = Global Data Repository.

This is the Laravel web/API server for the custom GDR version-control system. It does not invoke Git and does not store repository source/history in Laravel's database.

Repository data is stored in the directory configured by:

```env
GDR_REPOSITORY_ROOT=/srv/gdr/repositories
```

## Install

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
sudo mkdir -p /srv/gdr/repositories
sudo chown -R $USER:www-data /srv/gdr/repositories
sudo chmod -R 775 /srv/gdr/repositories
php artisan serve
```

For Windows development, set `GDR_REPOSITORY_ROOT` to a writable absolute path, for example:

```env
GDR_REPOSITORY_ROOT=C:/gdr/repositories
```

## Use

1. Register on the website.
2. Create an API token under **API Tokens**.
3. In the GDR CLI:

```bash
gdr login http://127.0.0.1:8000 gdr_YOUR_TOKEN
gdr repo create example --private
gdr push
```

## Repository format

Each remote GDR repository contains:

```text
HEAD
config.json
objects/
refs/heads/
refs/tags/
```

Objects are SHA-256 content-addressed GDR objects created by the Go CLI.

## Docker

GDR can run as a single Docker container. SQLite/application state and GDR repository objects are bind-mounted to the host so rebuilding the container does not delete them.

```bash
docker compose up -d --build
```

Open `http://localhost:8000`.

Persistent data is stored on the host at:

```text
docker-data/app-storage/          Laravel runtime data + SQLite database
docker-data/repositories/         GDR repository objects, refs and history
```

Useful commands:

```bash
docker compose ps
docker compose logs -f gdr-server
docker compose down
docker compose up -d --build
```

To reset only the disposable container while keeping all GDR data:

```bash
docker compose down
docker compose up -d
```

Do not delete `docker-data/` unless you intentionally want to remove the persisted GDR server data.
