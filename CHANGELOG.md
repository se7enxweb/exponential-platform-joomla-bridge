# Changelog

## Unreleased (5.x)

Nothing is released yet. The first release of this branch will be `5.0.0.0`; same code as `6.x`, on Synergy 7.4 and PHP 8.3+.

- Added: Joomla 5 and 6, proxy only: release install with a required SHA-256 check, PHP-FPM pool
  with site, administrator and api front controllers, signing key file.
- Added: Joomla console for kernel:run, scheduler:run as cron, refusal of code installs.
- Added: Companion system plugin `plg_system_expmkb` for the signed identity.
- Updated: Requires the joomla profile package
  (`se7enxweb/exponential-platform-multi-kernel-profile-joomla`), whose version lifecycle kernel:add
  follows (Joomla is installed outside the platform project, so there is no Composer conflict to
  pin).
- Added: kernel:remove steps for the instance's own database and a companion outside the project;
  PHPStan level 8 and the coding standard in CI; install guide (docs/install.md) and upgrade notes
  (UPGRADE.md).
