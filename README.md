# Exponential Platform Joomla bridge

Joomla 6 next to Exponential Platform on every line from DXP 2.5 to 6.x, proxied with its own PHP-FPM pool: SHA-256 verified release install, signed administrator sign-in plugin, CSRF conformance checks, Joomla CLI and scheduler through exponential:kernel:run, backup-first removal.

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
