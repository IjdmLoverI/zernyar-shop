# Hosting the demo

The `Dockerfile` builds one image with WordPress 7.2, WooCommerce, TranslatePress, the theme and both plugins. `docker-compose.yml` adds MariaDB 10.4 and starts it.

```bash
docker compose up
```

The first start downloads language packs, installs WordPress and imports the 19 demo products. That takes two to four minutes. The `wordpress` container reports `healthy` when the store is ready. `docker compose up --wait` blocks until then.

## What you need

| Item | Value |
| --- | --- |
| Memory | Measured in CI (`docker stats`) after the import: WordPress 136 MB at rest and 232 MB after a few page loads, MariaDB 114 to 118 MB. Allow 512 MB for the pair, more under real traffic. The compose file caps WordPress at 1 GB. |
| Disk | The image is 1.3 GB (CI measure; 1.43 GB on a local build). The volumes add a few hundred MB. |
| Port | `WP_PORT` (default 8090), bound to 127.0.0.1. Put a TLS proxy in front for a public address. |
| Network | The first start needs wordpress.org for language packs. After that it runs offline. |

## Settings

Set them in the shell or in a `.env` file next to `docker-compose.yml`.

| Variable | Default | Meaning |
| --- | --- | --- |
| `WP_PORT` | `8090` | Port on the host |
| `WP_SITE_URL` | `http://localhost:8090` | The public address. Set it on the first start; it is stored in the database. |
| `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD` | `admin`, `zernyar-demo` | The admin login. Change the password on a public host. |
| `ZERNYAR_DEMO_KEEP_HOURS` | `24` | Orders and customer accounts older than this are deleted every hour. `0` keeps them. |

## What is safe for strangers

- No API keys. Nova Poshta answers from sample data (Kyiv and Bila Tserkva). WayForPay runs on its public test merchant. Telegram is off.
- No email leaves the container.
- A cart line takes at most 10 items.
- Orders hold names and phone numbers that visitors type, so they are deleted after `ZERNYAR_DEMO_KEEP_HOURS`. The job runs on WordPress's cron, which runs when the site gets visits.
- `DISALLOW_FILE_MODS` is on: no plugin or theme upload from the admin.
- `/healthz` answers `ok` when the database responds.

## Limits

- The container starts Apache as root, as the official WordPress image does. The workers run as `www-data`.
- The admin password is a published default until you change it.
- Reset everything with `docker compose down -v`.
