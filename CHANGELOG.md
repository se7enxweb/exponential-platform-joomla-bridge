# Changelog

## Unreleased (2.x)

Nothing is released yet. The first release of this branch will be `2.0.0.0`; for DXP 2.5, same code as `4.x`.

- Added: Joomla 5 and 6, proxy only: release install with a required SHA-256 check, PHP-FPM pool
  with site, administrator and api front controllers, signing key file.
- Added: Joomla console for kernel:run, scheduler:run as cron, refusal of code installs.
- Added: Companion system plugin `plg_system_expmkb` for the signed identity.
- Updated: Requires the joomla profile package
  (`se7enxweb/exponential-platform-multi-kernel-profile-joomla`), whose version lifecycle kernel:add
  follows (Joomla is installed outside the platform project, so there is no Composer conflict to
  pin).
