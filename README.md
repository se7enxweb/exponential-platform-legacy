# Exponential Platform Legacy 6

[![PHP](https://img.shields.io/badge/PHP-8.4%20to%208.7-8892BF?logo=php&logoColor=white)](https://php.net)
[![Symfony](https://img.shields.io/badge/Symfony-8%20(7x%20Synergy%208)-000000?logo=symfony&logoColor=white)](https://github.com/se7enxweb/synergy)
[![Platform](https://img.shields.io/badge/Platform-DXP%20v3.0%20(Ibexa%206)-orange)](https://github.com/se7enxweb/exponential-platform-dxp)
[![License: GPL v2 (or any later version)](https://img.shields.io/badge/License-GPL%20v2%20(or%20any%20later%20version)-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)

**Exponential Platform Legacy 6** is the project skeleton for a website that runs two content kernels in one
Symfony application, on one database:

- **Exponential Platform DXP v3.0**, the Ibexa 6 based platform: content repository, Admin UI, REST API v2,
  GraphQL and the Twig front end.
- **The Exponential 6 kernel** (the legacy kernel) with its admin interface, siteaccesses, templates and
  extensions, booted inside Symfony by **Legacy Bridge 6.x**.

Content written by either kernel is read by the other. **Exponential Platform Layouts** is installed by default, and
**7x Synergy 8** provides Symfony 8. Supported PHP versions are **8.4 to 8.7**.

The 6.x branch is the 6.0 line. Its releases are tagged `v6.0.0.x`; `~6.0.0.0` installs the newest one.

---

## Contents

1. [Release lines](#release-lines)
2. [What is in the box](#what-is-in-the-box)
3. [Requirements](#requirements)
4. [Installing](#installing)
5. [Siteaccesses and access points](#siteaccesses-and-access-points)
6. [One database for both kernels: the language bitmask](#one-database-for-both-kernels-the-language-bitmask)
7. [Packages of the 6.x line](#packages-of-the-6x-line)
8. [Documentation and help](#documentation-and-help)
9. [Contributing](#contributing)
10. [Credits, copyright and license](#credits-copyright-and-license)

---

## Release lines

This repository holds every line of Exponential Platform Legacy. Each line is a branch; give the version when you
create a project, so Composer takes the line you mean.

| Line | Branch | Platform | Symfony | PHP | Current version |
|---|---|---|---|---|---|
| 6.0 | `6.x` | DXP v3.0 (Ibexa 6) | 8 (7x Synergy 8) | 8.4 to 8.7 | `~6.0.0.0` |
| 5.0 | `5.x` | Platform v5 (Ibexa 5) | 7.4 | 8.3 to 8.6 | [v5.0.3.9](https://github.com/se7enxweb/exponential-platform-legacy/releases/tag/v5.0.3.9) |
| 4.6 | `4.6.x` | Ibexa OSS 4.6 | 5.4 | 8.0 to 8.5 | [v4.6.23.11](https://github.com/se7enxweb/exponential-platform-legacy/releases/tag/v4.6.23.11) |
| 3.3 | `3.x` | Platform 3.3 | 5.4 | 8.0 to 8.5 | [v3.3.44.16](https://github.com/se7enxweb/exponential-platform-legacy/releases/tag/v3.3.44.16) |
| 2.5 | `master` | Platform 2.5 | 3.4 | 8.1 to 8.6 | [v2.5.0.11](https://github.com/se7enxweb/exponential-platform-legacy/releases/tag/v2.5.0.11) |

The PHP ranges are the versions each line is tested on in CI. Upgrading from one line to the next is described in
[chapter 10 of the book](doc/book/10-upgrading-between-lines.md).

---

## What is in the box

| Component | 6.x line |
|---|---|
| Platform | Exponential Platform DXP v3.0 (`se7enxweb/exponential-platform-dxp`, Legacy Bridge line), Ibexa 6 based |
| Platform kernel | `se7enxweb/exponential-platform-dxp-core` 6.x (replaces `ibexa/core`) |
| Symfony | 8, provided by [7x Synergy 8](https://github.com/se7enxweb/synergy) (`se7enxweb/synergy`) |
| Legacy kernel | Exponential 6 (`se7enxweb/exponential`) in `ezpublish_legacy/` |
| Bridge | Legacy Bridge 6.x (`se7enxweb/legacy-bridge`), site legacy bundle 6.x, RichText datatype bundle 6.x |
| Page builder | Exponential Platform Layouts 2.0 with its Ibexa 6 integration (`se7enxweb/layouts-ibexa`) |
| Site tools | Site bundle 6.x, Site API, Tags, enhanced selection, information collection, forms, Open Graph and more (see [the package list](#packages-of-the-6x-line)) |
| Databases | MariaDB / MySQL, PostgreSQL, SQLite |
| Front end build | Webpack Encore, Yarn 1.x, Node.js 24 |
| PHP | 8.4 to 8.7 |

---

## Requirements

- **PHP 8.4 to 8.7** with `ctype`, `curl`, `dom`, `fileinfo`, `gd` (or `imagick`), `iconv`, `intl`, `json`,
  `mbstring`, `opcache`, `sockets`, `pdo` with the driver of your database (`pdo_mysql`, `pdo_pgsql`, or `pdo_sqlite` and
  `sqlite3`), `xml`, `xsl` and `zip`; `date.timezone` set; `memory_limit = 2G` for the command line
  ([why and where](INSTALL.md#memory-for-composer-and-the-console)).
- **Composer 2**.
- **Node.js 24** and **Yarn 1.22** (through corepack) for the front end and Admin UI assets.
- A database: **MariaDB 10.6+ / MySQL 8.0+**, **PostgreSQL 14+**, or **SQLite 3.35+**.
- A web server: Apache 2.4 or nginx with PHP-FPM, Exponential Velocity, or the Symfony CLI for development.

The full list, with the reason for each extension, is in [INSTALL.md](INSTALL.md#1-requirements) and
[chapter 2 of the book](doc/book/02-requirements.md).

---

## Installing

```bash
# 1. Create the project
composer create-project se7enxweb/exponential-platform-legacy:~6.0.0.0 exponential_website
cd exponential_website

# 2. Configure the environment
cp .env .env.local
# MariaDB / MySQL:
#   DATABASE_URL="mysql://user:password@127.0.0.1:3306/exponential?serverVersion=mariadb-11.4.0&charset=utf8mb4"
# PostgreSQL:
#   DATABASE_URL="postgresql://user:password@127.0.0.1:5432/exponential?serverVersion=16&charset=utf8"
# SQLite (no database server needed):
#   DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"
# Set APP_SECRET, and for a first install MESSENGER_TRANSPORT_DSN=sync:// and SEARCH_ENGINE=legacy.

# 3. Install the database (both kernels' tables, Exponential Platform Layouts included, and the demo content)
php bin/console exponential:install --no-interaction exponential-oss
# Version 6.0.0.3 or earlier: then create the tables of three bundles, see INSTALL.md, "Add the tables of three bundles"

# 4. Legacy extensions, autoloads and bundle assets
php bin/console assets:install --symlink --relative public
php bin/console ezpublish:legacy:assets_install --symlink --relative --force public
php bin/console ezpublish:legacybundles:install_extensions --relative
php bin/console ezpublish:legacy:script bin/php/ezpgenerateautoloads.php
php bin/console lexik:jwt:generate-keypair --skip-if-exists

# 5. Front end and Admin UI assets (Node.js 24)
corepack enable
yarn install
composer run-script ibexa-assets   # var/encore and tsconfig.ibexa.json for the Ibexa 6 webpack configs
yarn build
yarn ibexa:build

# 6. Clear the cache and start
php bin/console cache:clear
symfony server:start
```

The project ships its `composer.lock`, so `create-project` installs exactly the tested versions. `6.x-dev` in place of
`~6.0.0.0` installs the head of the branch.

The CI of this branch runs exactly these steps on every push, on PHP 8.4, 8.5 and 8.6 with SQLite, MariaDB and
PostgreSQL and on PHP 8.4 with MySQL 8.4, and checks the Platform front end and admin sign-in, the legacy front end and
admin sign-in, and content written by one kernel and read by the other
([install-tests.yaml](.github/workflows/install-tests.yaml)).

The step-by-step guide, with web server setup, permissions, cron, Solr, Varnish and going live, is
[INSTALL.md](INSTALL.md).

---

## Siteaccesses and access points

```
public/index.php ── Symfony kernel (DXP v3.0, Symfony 8 through 7x Synergy 8)
  ├── /admin/**          Platform Admin UI                       siteaccess: admin
  ├── /api/ibexa/v2/**   REST API v2                             siteaccess: admin
  ├── /graphql           GraphQL                                 siteaccess: admin
  ├── /legacy_admin/**   Legacy Bridge → Exponential 6 kernel    siteaccess: legacy_admin (legacy admin interface)
  ├── /legacy_site/**    Legacy Bridge → Exponential 6 kernel    siteaccess: legacy_site (legacy front end)
  └── /**                Platform Twig front end                 siteaccess: site
```

| URL | What it is |
|---|---|
| `/` | Platform front end (`site`) |
| `/admin/login` | Platform Admin UI sign-in |
| `/legacy_site/` | Exponential 6 front end (`legacy_site`) |
| `/legacy_admin/user/login` | Exponential 6 admin interface sign-in (`legacy_admin`) |
| `/nglayouts/admin` | Exponential Platform Layouts admin |
| `/api/ibexa/v2/` | REST API v2 |
| `/graphql` | GraphQL |

The demo installation signs in with `admin` / `publish` on both admin interfaces. Change the password right after
the first sign-in. The full list of legacy URLs, the siteaccess configuration on both sides and the legacy INI
override layout are in [INSTALL.md](INSTALL.md).

---

## One database for both kernels: the language bitmask

**How many content languages?** Core 6.0.0.9 and later have no fixed maximum number of content languages. 62 of them can
be the main language of content, because each of these is one bit of the mask; further ones are for translations. Core
4.6.33.10 and later, and core 5.1.7 and later in Exponential Platform Legacy 5, can do this too. Older versions and all
other lines have at most 62 content languages. The further ones are switched on in the development version of
Exponential (main branch), and only when every platform on this database has one of the versions named here. Do not
switch them on yet for a public site on Oracle, SQL Server or MongoDB. The guide of the core: [More than 62 content
languages](https://github.com/se7enxweb/core/blob/6.x/doc/content-languages.md).

Upstream Ibexa 6.0 removed the language bitmask from the content tables (`language_mask` and the
always-available bit in `language_id`). The Exponential 6 kernel reads and writes content through that bitmask.
The se7enxweb 6.x platform kernel keeps it, so both kernels go on sharing one database without a conversion, and
Tags keeps storing its translations the same way. A database installed or upgraded with this line stays readable by
both kernels.

---

## Packages of the 6.x line

The 6.x line is built from se7enxweb packages, all on Packagist:

| Area | Packages (branch) |
|---|---|
| Platform | `se7enxweb/exponential-platform-dxp` (Legacy Bridge line), `se7enxweb/exponential-platform-dxp-core`, `se7enxweb/rest`, `se7enxweb/admin-ui` and the other `se7enxweb` 6.x platform packages (`6.x`) |
| Symfony | `se7enxweb/synergy` 8 |
| Legacy | `se7enxweb/exponential`, `se7enxweb/legacy-bridge`, `se7enxweb/site-legacy-bundle`, `se7enxweb/richtext-datatype-bundle`, `se7enxweb/ezplatform-xmltext-fieldtype` (`6.x`) |
| Exponential Platform Layouts | `se7enxweb/layouts-core`, `se7enxweb/layouts-ibexa`, `se7enxweb/content-browser-ibexa` (`ibexa6`), `netgen/layouts-standard`, `netgen/layouts-ui`, `netgen/content-browser` 2.0 |
| Site tools | `se7enxweb/site-bundle` (`6.x`); `se7enxweb/ibexa-site-api`, `se7enxweb/tagsbundle`, `se7enxweb/ibexa-search-extra`, `se7enxweb/ibexa-fieldtype-enhanced-link`, `se7enxweb/enhanced-selection-bundle`, `se7enxweb/information-collection-bundle`, `se7enxweb/ibexa-forms-bundle`, `se7enxweb/content-type-list-bundle`, `se7enxweb/birthday-bundle`, `se7enxweb/open-graph-bundle`, `se7enxweb/siteaccess-routes-bundle`, `se7enxweb/ez-core-extra-bundle` (`ibexa6`) |
| Legacy extensions | `se7enxweb/eztags`, `se7enxweb/enhancedselection2`, `se7enxweb/ngclasslist`, `se7enxweb/birthday`, `se7enxweb/hideuntildate`, `se7enxweb/expchangeclass`, `se7enxweb/xrowmetadata` and the extensions the Exponential 6 kernel brings |

Packages that keep their own version numbers carry their Ibexa 6 work on an `ibexa6` branch; the others use `6.x`.

---

## Documentation and help

| Resource | Where |
|---|---|
| Installation guide of this line | [INSTALL.md](INSTALL.md) |
| The book (all release lines) | [doc/book/README.md](doc/book/README.md) |
| Documentation hub | [doc.exponential.earth](https://doc.exponential.earth) |
| The Exponential 6 kernel | [github.com/se7enxweb/exponential](https://github.com/se7enxweb/exponential) |
| Legacy Bridge | [github.com/se7enxweb/LegacyBridge](https://github.com/se7enxweb/LegacyBridge) |
| Exponential Platform Nexus 6 (the Exponential Platform Layouts media site on the same 6.x stack) | [exponential-platform-nexus, branch 6.x](https://github.com/se7enxweb/exponential-platform-nexus/tree/6.x) |
| Platform website | [platform.exponential.earth](https://platform.exponential.earth) |
| 7x | [se7enx.com](https://se7enx.com) |
| Issues | [github.com/se7enxweb/exponential-platform-legacy/issues](https://github.com/se7enxweb/exponential-platform-legacy/issues) |
| Security reports | [SECURITY.md](SECURITY.md), privately to [security@se7enx.com](mailto:security@se7enx.com) |
| Support subscriptions and sponsoring | [support.exponential.earth](https://support.exponential.earth), [sponsor.se7enx.com](https://sponsor.se7enx.com) |

---

## Contributing

1. Fork [the repository](https://github.com/se7enxweb/exponential-platform-legacy) and branch from `6.x`.
2. Install the project as above (`APP_ENV=dev`) and make your change.
3. Check the front ends and both admin sign-ins, then open a pull request against `6.x`. The install CI runs on it.

Bug reports and feature requests are welcome in the
[issue tracker](https://github.com/se7enxweb/exponential-platform-legacy/issues).

---

## Credits, copyright and license

Exponential Platform Legacy is maintained by [7x](https://se7enx.com) and the Exponential community. It builds on:

- the open source edition of the Ibexa DXP by Ibexa AS (formerly eZ Systems AS), the base of the Exponential
  Platform kernel;
- the site, Layouts, Content Browser, Site API and Tags packages by [Netgen](https://netgen.io), maintained for the
  6.x line in their se7enxweb ports;
- Symfony by Symfony SAS and its contributors, provided here through 7x Synergy.

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

Copyright (C) 1999-2025 Ibexa AS (formerly eZ Systems AS). All rights reserved.

Exponential Platform Legacy is open source software released under the
[GNU General Public License, version 2](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html), or any later
version, with ABSOLUTELY NO WARRANTY. Parts that come from Ibexa are also available under the Ibexa Business Use
License Agreement to holders of an Ibexa DXP subscription
([license terms](https://www.ibexa.co/software-information/licenses-and-agreements)). See [LICENSE](LICENSE) and
[COPYRIGHT](COPYRIGHT).

## Custom tags

Rich text custom tags come from the Exponential Platform custom tag library
([`se7enxweb/exponential-platform-custom-tags-bundle`](https://github.com/se7enxweb/exponential-platform-custom-tags-bundle), branch 6.x): ready-made tags with typed
attributes, nesting rules, English and German labels and accessible templates. See
[doc/custom-tags.md](doc/custom-tags.md) (Deutsch: [doc/ger-de/custom-tags.md](doc/ger-de/custom-tags.md)).
