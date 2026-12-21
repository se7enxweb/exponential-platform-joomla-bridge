# Installing the Joomla bridge

> Private and unreleased: install from the private GitHub repositories with a read-only token until
> the first release. The bundle's `docs/install.md` covers the repositories and the token.

```bash
composer require se7enxweb/exponential-platform-multi-kernel-bundle:^5.0
composer require se7enxweb/exponential-platform-joomla-bridge:^5.0   # also its profile
bin/console exponential:kernel:doctor
```

The bridge's major follows the bundle's (one per platform line). It requires its profile package,
`se7enxweb/exponential-platform-multi-kernel-profile-joomla`, whose version lifecycle
`kernel:add` follows, and never Joomla itself: `kernel:add` installs Joomla for the site that asks.

```bash
bin/console exponential:kernel:add joomla --kernel-version=6 --name=portal --host=portal.example.com \
    --set joomla-release=6.2.2 --set joomla-sha256=<sha256 of the release package> --dry-run
```

The plan names the environment variables to set (database credentials, signing key file); no
secret is written into the configuration. `bin/console exponential:kernel:add --help` lists the
options; bridge settings go through `--set key=value`.

## Removing an instance

```bash
bin/console exponential:kernel:remove <name> --yes                                  # registration only
bin/console exponential:kernel:remove <name> --purge --yes --confirm-name=<name>     # data too, backed up first
```

The tables `configuration.php` names (its database and `dbprefix`) are dumped into the backup, then dropped. A root outside the project loses the companion plugin once its tables are purged too.
