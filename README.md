# Exponential Platform Joomla bridge

Joomla 6 next to Exponential Platform on every line from DXP 2.5 to 6.x, proxied with its own PHP-FPM pool: SHA-256 verified release install, signed administrator sign-in plugin, CSRF conformance checks, Joomla CLI and scheduler through exponential:kernel:run, backup-first removal.

<!-- mkb-paths:start -->
## Which path are you on?

| You have today | You want | Your path |
|---|---|---|
| A running site (WordPress, Drupal, Joomla, Laravel, CodeIgniter, a Symfony app, Plone, a Python or Ruby app, any HTTP app, or an older Exponential site) | Exponential Platform in front of it now, its content in Exponential step by step, and in the end (optionally) pure Exponential without the MKB | **[Path A: migrate an existing site](#path-a-migrate-an-existing-site)** |
| Nothing yet (a new project) | A new Exponential Platform site with the MKB and one or more foreign kernels from day one | **[Path B: new site installation](#path-b-new-site-installation-into-the-mkb)** |
| An existing Exponential Platform project | Add a foreign kernel to it | Path B, from step 2 |

Path A has three stages; you may stop at any of them and stay there as long as you like:

```
Stage A1  run the existing site unchanged behind Exponential Platform (MKB bridge + profile)
   |          rollback: exponential:kernel:remove <name> --yes  (keeps every file and table)
Stage A2  import its content into Exponential in repeatable stages (SQLi Import: dry run, run, report, retry, undo)
   |          rollback per stage: ext:sqliimport:undo <run> ; route back with exponential:kernel:route:add
Stage A3  pure Exponential: remove the instance, the bridge and (optionally) the bundle; MKB no longer required
```

Full guides: [migrating an existing site](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/migrating-an-existing-site.md) and [new site installation](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/new-site-installation.md) (all pages: [kernel guide folder](https://github.com/se7enxweb/exponential/tree/main/doc/eng-us/guides/platform-multi-kernel), [doc.exponential.earth](https://doc.exponential.earth/platform/multi-kernel-bridge)).

This branch is for **DXP 2.5**: require `~1.0.0.0`.

## Path A: migrate an existing site

Mode for Joomla: proxied on every line.

### Stage A1: run the existing Joomla site unchanged behind Exponential Platform

Before you start (manual): back up the site's files and database; note its address (PHP-FPM socket or HTTP address) and its document root.

```bash
composer require se7enxweb/exponential-platform-multi-kernel-bundle:~1.0.0.0
bin/mkb-install register --dry-run
bin/mkb-install register
bin/mkb-install config
composer require se7enxweb/exponential-platform-joomla-bridge:~1.0.0.0   # also pulls its profile
bin/mkb-install register 'Exponential\MultiKernel\Joomla\ExponentialJoomlaBridgeBundle'
bin/console exponential:kernel:doctor
bin/console exponential:kernel:add joomla --name=news --path=/news \
    --set joomla-release=<release> --set joomla-sha256=<hash> --dry-run
```

Point the proxy at the running site with `--upstream-url` and `--script-filename`. The plan lists packages, tables, routes, the pool and the environment variables to set; nothing changes. Then run the same command without `--dry-run`, with `--yes` (and `--apply-system` to install a generated PHP-FPM pool). Set the environment variables it prints, point the public host at the platform (manual), and check:

```bash
bin/console exponential:kernel:list
bin/console exponential:kernel:status
bin/console exponential:kernel:conformance news
bin/console exponential:kernel:doctor
```

Rollback: `bin/console exponential:kernel:remove news --yes` (registration only; files, tables and pool stay), then point DNS back (manual). Stage A1 is a supported end state.

### Stage A2: import the content into Exponential

**Precondition for Stage A2: an Exponential 6.0.15 installation with a siteaccess for the target site.** The MKB moves no content itself; content is imported by 7x SQLI Import (`se7enxweb/sqliimport` 2.0.8), whose commands run inside that installation's root against a siteaccess (`-s <siteaccess>`). In a platform project that is the bundled Exponential 6 kernel (`ezpublish_legacy/`, `se7enxweb/exponential:dev-main`, the 6.0.15 line) sharing the platform's database, with `expqueue` and `expui` active. Exponential Platform DXP ships no Exponential 6 kernel: use Exponential Platform Legacy (2.5, 3.3, 4.6, 5.0) or Nexus 1.2.0.x or earlier, or a plain Exponential 6.0.15 install on the same database. Expose the siteaccess first, then install the import tables (`./console ext:expqueue:install-schema`, `./console ext:sqliimport:install-schema`) and the `expqueue` cron line; the nine set-up steps are in the [migration guide](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/migrating-an-existing-site.md).

Per section (news, blog, products ...), from the Exponential 6 root:

1. Create the import in the administration (Imports, Catalogue, New import) with the source `joomla`: the CSV export of the articles table, or J2XML. Map it to a content class and parent node, with a key / remote ID pattern such as `joomla-{id}` so re-runs update instead of duplicating. *(Manual: imports are defined in the admin editor.)*
2. Dry run, then run, then check:
   ```bash
   ./console ext:sqliimport:run <import> --dry-run --wait -s admin
   ./console ext:sqliimport:run <import> --wait -s admin
   ./console ext:sqliimport:status <run> -s admin
   ./console ext:sqliimport:report <run> --outcome=failed --output=var/import/run-<run>-failed.csv -s admin
   ./console ext:sqliimport:retry <run> --wait -s admin
   ```
3. Re-run (or schedule) the import while the old site is still edited; records are matched by key.
4. Switch that section to Exponential: `bin/console exponential:kernel:route:list`, `bin/console exponential:kernel:route:remove <route>`, then `bin/console exponential:kernel:route:match <url>`; purge with `bin/console exponential:kernel:cache:purge news --tag=<tag>` and `php bin/php/ezcache.php --clear-id=content`. Changed URLs need redirects (manual).

Rollback of a stage: `./console ext:sqliimport:undo <run> --wait -s admin` (created objects go to the trash, updated ones get their previous version back) and `bin/console exponential:kernel:route:add <route> --upstream=news --path=/blog`.

### Stage A3: pure Exponential, MKB no longer required

1. Last sync and freeze (manual): stop editing in the old site, run every import once more, check the reports.
2. Nothing may still route there: `bin/console exponential:kernel:route:list`; `bin/console exponential:kernel:remove news --refuse-if-data` exits `2` while its directories or tables exist.
3. Remove the instance: `bin/console exponential:kernel:remove news --dry-run`, then `--yes` (registration only, keeps the data) or `--purge --yes --confirm-name=news --apply-system` (backed up first into `var/multi-kernel/backup/<time>-news/`).
4. Remove the packages: `composer remove se7enxweb/exponential-platform-joomla-bridge`, then `composer remove se7enxweb/exponential-platform-multi-kernel-bundle` when no instance is left (`bin/mkb-install unregister` first); move the MKB configuration file aside (manual).
5. Retire the old site's virtual host, pool and database server after your own backup (manual). The imported content stays: it is ordinary Exponential content.

## Path B: new site installation into the MKB

1. Create the project: Exponential Platform Legacy (`se7enxweb/exponential-platform-legacy`, with Exponential 6 and SQLi Import) or Exponential Platform DXP (`composer create-project se7enxweb/exponential-platform-dxp-skeleton exponential_website`, no Exponential 6 kernel); install it by its README.
2. Require the bundle and this bridge and check:
   ```bash
   composer require se7enxweb/exponential-platform-multi-kernel-bundle:~1.0.0.0
   bin/mkb-install register --dry-run
   bin/mkb-install register
   bin/mkb-install config
   composer require se7enxweb/exponential-platform-joomla-bridge:~1.0.0.0   # also pulls its profile
   bin/mkb-install register 'Exponential\MultiKernel\Joomla\ExponentialJoomlaBridgeBundle'
   bin/console exponential:kernel:doctor
   ```
3. Plan, then add the instance (the compatibility checker picks in-process or proxy; `--mode=proxy` forces proxy):
   ```bash
   bin/console exponential:kernel:add joomla --path=/news --set joomla-release=<release> --set joomla-sha256=<hash> --dry-run
   bin/console exponential:kernel:add joomla --path=/news --set joomla-release=<release> --set joomla-sha256=<hash> --apply-system --yes
   ```
   Set the environment variables it prints; secrets stay references in `app/config/exponential_multi_kernel.yml`.
4. Check: `exponential:kernel:list`, `exponential:kernel:status`, `exponential:kernel:route:match <url>`, `exponential:kernel:conformance news`, `exponential:kernel:doctor`.
5. Run the kernel's own tools and cron through the platform: `bin/console exponential:kernel:run news -- <args>`.

Rollback: `bin/console exponential:kernel:remove news --yes` (keeps data) or `--purge ...` (backed up first), then `composer remove se7enxweb/exponential-platform-joomla-bridge`.

Platform guide: [joomla.md](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/joomla.md).
<!-- mkb-paths:end -->

`se7enxweb/exponential-platform-joomla-bridge` adds Joomla 5 and 6 to the Exponential Platform
Multi-Kernel Bridge (MKB), **proxy only**.

> **Status:** released as `1.0.0.0` (2026-12-21; later fixes count the last position, `1.0.0.1`); the
> branch head is on Packagist as `2.x-dev`. Branch `2.x`: DXP 2.5 (Synergy 3.4, PHP 7.4+, no Flex: register with `bin/mkb-install register <bundle class>`).

Install guide: [`docs/install.md`](docs/install.md). Upgrade notes: [`UPGRADE.md`](UPGRADE.md).

Why proxy only: Joomla ships its own Composer tree (`libraries/vendor`) with its own autoloader.
Against DXP 5.x, six of its libraries are on another major than the platform's (lcobucci/jwt 4 vs 5,
psr/link 1 vs 2, symfony/uid, validator, web-link and yaml 6.4 vs 7.4); in one process the
platform's copies would load and Joomla would run on APIs it was not built for (WP0).

## What it does

- `exponential:kernel:add joomla --kernel-version=6 --set joomla-release=6.2.2 --set joomla-sha256=<sha256>`:
  Joomla is not a Composer package, so the release archive is fetched from the Joomla releases on
  GitHub and unpacked only when its SHA-256 matches the one given; then the companion plugin, the
  PHP-FPM pool with Joomla's three front controllers (site, `administrator/`, `api/`) and the signing
  key file. `--apply-system` installs the pool. Install the site with Joomla's CLI installer.
- `exponential:kernel:run <name> -- <args>`: Joomla's console (`cli/joomla.php`); `--cron` runs
  `scheduler:run --all`. Installing or updating code from the console is refused.
- Companion `plg_system_expmkb` (system plugin): verifies the platform's signed identity, refuses
  replays across the pool, links the platform user (profile key `expmkb.sub`, or by username/e-mail
  with `EXP_MKB_LINK_BY_LOGIN`) and loads that identity for the request.

Tested against a real Joomla 6.2.2: site and administrator 200 through the FastCGI transport; a
signed identity opens the administrator dashboard, a replayed one gets the login form.

## Tests

```bash
vendor/bin/phpunit
MKB_JOOMLA_ROOT=... MKB_JOOMLA_SOCKET=unix:///... MKB_JOOMLA_KEY=<base64 key of the pool> \
MKB_JOOMLA_LOGIN=<an administrator> vendor/bin/phpunit --testsuite integration
```

CI checks out the bundle and the profile from their public GitHub repositories.

## Code quality

PHPStan level 8 (`phpstan.neon.dist`) and the Symfony coding standard
(`.php-cs-fixer.dist.php`), both in CI next to the tests.

## License

GPL-2.0-or-later. See `LICENSE`.
