# Zernyar

A demo online store for a coffee roastery in Ukraine, built on WooCommerce. It shows Ukrainian delivery with Nova Poshta, card payments with WayForPay and order alerts in Telegram. It is my portfolio project, not client work. The store is fictional: nothing is shipped and no real money moves.

[![CI](https://github.com/IjdmLoverI/zernyar-shop/actions/workflows/ci.yml/badge.svg)](https://github.com/IjdmLoverI/zernyar-shop/actions/workflows/ci.yml)

![Home page of the Zernyar store](themes/zernyar/screenshot.jpg)

## Try it

You need Docker. No keys, no Node, no PHP.

```bash
docker compose up --wait
```

The first start builds the image, installs WordPress and imports 19 demo products. Allow 5 to 10 minutes. The command returns when the store is ready.

Open http://localhost:8090. Add a coffee to the cart and check out with cash on delivery: pick Kyiv or Bila Tserkva and a branch from the sample list. The admin is at http://localhost:8090/wp-admin, user `admin`, password `zernyar-demo`. The Ukrainian site has an English version under `/en/`.

Stop it with `docker compose down`. Add `-v` to delete the data. Port, admin password and other settings are in [docs/demo-hosting.md](docs/demo-hosting.md).

## What is in it

| Part | What it does |
| --- | --- |
| [`plugins/ua-commerce-kit`](plugins/ua-commerce-kit) | WooCommerce plugin: Nova Poshta city and branch picker with delivery cost, WayForPay payments with signed callbacks and refunds, Telegram order messages. It does not depend on this store. |
| [`themes/zernyar`](themes/zernyar) | Block theme: home, catalog with filters, product page, cart and checkout. Works from 320 px wide. |
| [`plugins/zernyar-demo`](plugins/zernyar-demo) | The demo catalog (12 coffees with weight and grind options, 7 other products), pages, menu and the English translation. |

In demo mode the three outside services are replaced: Nova Poshta answers from sample data, WayForPay uses its public test merchant, Telegram is off. Orders and visitor accounts are deleted after 24 hours.

## How it works

```
browser -> Apache + PHP (WordPress, WooCommerce, theme, plugins) -> MariaDB
                 |-> Nova Poshta, WayForPay, Telegram (sample data in the demo)
```

One image holds WordPress and everything the store needs. A second container runs the database.

## Tests

| Layer | Tool | Run by |
| --- | --- | --- |
| Unit, 59 tests | PHPUnit | `composer test` |
| Static | PHPCS (WordPress standards), PHPStan level 8, ESLint, Stylelint, Plugin Check | `composer lint`, `composer analyse`, `npm run lint:js`, `scripts/plugin-check.sh` |
| Browser | Playwright with axe: catalog, checkout, payments, English, accessibility, layout at ten window widths from 320 to 1920 px | `npm run test:e2e` |
| Start | `docker compose up --wait`, then HTTP checks | CI job `demo` |

All of it runs in GitHub Actions on every pull request. How to run it locally, with Docker only: [docs/testing.md](docs/testing.md).

## Limits

- Nova Poshta and WayForPay are tested against fixtures. The real services need your own keys and a manual check before use; see [docs/testing.md](docs/testing.md#what-stays-manual).
- The demo is one WordPress site on a free-hosting budget. Photos are generated and fonts and icons keep their own licenses.
- Not for production as it stands: the admin password is published and file edits are off.

## Documentation

[Demo hosting](docs/demo-hosting.md), [Development](docs/development.md), [Testing](docs/testing.md), [Theme](docs/theme.md), [Demo content](docs/demo-content.md), [Nova Poshta](docs/nova-poshta.md), [WayForPay](docs/wayforpay.md), [Telegram](docs/telegram.md), [Deployment on shared hosting](docs/deployment.md).

To install on your own WordPress, build the zips with `npm run zips` and follow [Deployment](docs/deployment.md).

## License

GPL-2.0-or-later, like WordPress and WooCommerce.
