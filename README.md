# Config Keeper for Moodle

An administration tool that saves the settings of a Moodle system in a snapshot and restores the environment specific
ones after an upgrade, a migration or a database copy.

[![CI](https://github.com/Fliega/moodle-tool_configkeeper/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-tool_configkeeper/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-tool_configkeeper?include_prereleases&label=release)](https://github.com/Fliega/moodle-tool_configkeeper/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Documentation](#documentation) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Mockup of the restore plan with the current value and the value after the restore](docs/images/mock-plan.png)

## Overview

Test, staging and production systems use different addresses, OAuth clients, LTI keys and mail servers. When a staging
system is copied to production, its values replace those of the production system, and the original values have to be
entered again in every plugin. Config Keeper saves them in a snapshot before the move and restores them afterwards.

A restore starts with a plan that lists every setting with its current and its new value. Nothing is written until the
plan is applied. Only settings contained in the snapshot are considered, so settings added by an upgrade stay as they
are. By default, only settings recognised as environment specific are restored.

> **Status:** This is an alpha release. Create a full backup and test it on a copy of the site before using it in
> production. The parts that have not been verified are listed under [Known limitations](#known-limitations).

## Features

### Snapshots

- Site settings, plugin settings, OAuth 2 services with their endpoints, and external tools (LTI)
- Detection of environment specific settings, such as addresses, host names, client ids, e-mail senders and secrets
- Own patterns for settings to include, to exclude or to treat as secrets
- Export and import as a JSON file; secrets are included only when a passphrase is given
- Optional nightly snapshot, off by default

### Restore

- Plan with the reason for every setting that is not changed, and selection of individual settings
- Three modes: environment specific settings, settings on the include list, or all settings
- Maps that translate values, for example from the staging host name to the production host name; text replacements can
  also be applied in reverse
- OAuth 2 services and external tools are matched by name, because ids differ between systems
- Rollback of a completed restore; settings changed in the meantime are left alone and reported
- Command line tool for all steps, for cases in which the web interface is not reachable

## Workflow

![Diagram of the four steps: save a snapshot, move, import the file, plan and restore](docs/images/workflow.svg)

1. **On the production system, before the move:** save a snapshot and export it to a file with a passphrase.
2. **Move:** copy staging to production, or upgrade, with the existing process.
3. **On the production system, after the move:** import the file. It appears as a snapshot.
4. **Plan and apply:** check the plan, deselect settings that should not change, and apply it. The run can be rolled
   back.

> **Important:** A database copy also replaces the tables of this plugin, including its snapshots. Keep the exported
> file outside the database and the data directory.

The [migration guide](docs/migration-guide.md) describes five scenarios step by step.

## Screenshots

The images are mockups based on the page layout. They are not captures of a running site.

**Dashboard with snapshots, capture and import**

![Mockup of the dashboard with the list of snapshots](docs/images/mock-dashboard.png)

**Map with five rules**

![Mockup of a map with five translation rules](docs/images/mock-maps.png)

**Completed run with the rollback button**

![Mockup of a completed restore run](docs/images/mock-runs.png)

**Command line tool**

![Mockup of the workflow in a terminal](docs/images/mock-cli.png)

## Compatibility

| | |
| --- | --- |
| Component | `tool_configkeeper` |
| Install path | `admin/tool/configkeeper` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 0.1.5 (alpha) |
| Dependencies | PHP extension `openssl`. No other plugins. |

## Quality

Version 0.1.5, 26 December 2026:

| What | How much |
| --- | --- |
| Unit tests | 119 tests with 347 checks on Moodle 5.3 (PostgreSQL and MariaDB) and Moodle 4.5 (PostgreSQL and MariaDB) |
| Load | Snapshot, plan, export and import with 6,300 and 23,300 settings; restore of 2,027 settings at once |
| Move | Site moved to another address with a map, and moved back with a rollback |
| Rights | Pages and requests as visitor, student, teacher, manager and administrator |
| Update | Snapshots, runs and export files of the last version still work after the update |

There are no automatic browser tests. Not tested: login with a real OAuth 2 provider, launch of a real external tool, and
other browsers than Chrome. These figures do not replace a trial on your own site. The
[test plan](docs/TEST_PLAN.md) has all cases, the test data and the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-tool_configkeeper/releases) and
   upload it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `admin/tool/configkeeper` (`public/admin/tool/configkeeper` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Repeat this on every system involved, because the plugin has to be present on the system that is restored.

The pages are under *Site administration > Server > Config Keeper*. [Getting started](docs/getting-started.md)
describes the first snapshot.

## Command line usage

Run the commands from the Moodle root. In Moodle 5.1 and later, the path starts with `public/admin`.

```bash
# On the production system, before the move
php admin/tool/configkeeper/cli/keeper.php capture --name="Before move" --environment=live
php admin/tool/configkeeper/cli/keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS

# After staging has been copied to production
php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
php admin/tool/configkeeper/cli/keeper.php plan        # nothing is written
php admin/tool/configkeeper/cli/keeper.php apply --yes
php admin/tool/configkeeper/cli/keeper.php plan        # should report no further changes
```

## Configuration

*Site administration > Server > Config Keeper > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Environment | Empty | Label of this system, stored in snapshots |
| Which settings to restore | Environment specific settings only | Default mode for new plans |
| Always include | Empty | Patterns that count as environment specific |
| Never touch | Empty | Patterns that are never written back |
| Extra secrets | Empty | Patterns that are treated as secrets |
| Purge caches after a restore | On | Makes restored values take effect at once |
| Automatic snapshots to keep | 7 | Used by the nightly task, which is disabled by default |

## Related Moodle functions

- **`config.php`:** Values that should never come from the database can be set there, for example with
  `$CFG->forced_plugin_settings`. This is the preferred solution where it is possible. Config Keeper shows such
  settings as *Locked* and does not write them.
- **Admin presets:** The core tool transfers a configuration to another site. Config Keeper restores the values that
  one system had before a move.

[How it works](docs/how-it-works.md#comparison-with-related-moodle-functions) contains the detailed comparison.

## Documentation

| Document | Content |
| --- | --- |
| [Getting started](docs/getting-started.md) | Installation and first snapshot |
| [Migration guide](docs/migration-guide.md) | Staging to production, production to staging, upgrade in place, chains |
| [How it works](docs/how-it-works.md) | Snapshots, scope, maps, runs and design decisions |
| [Maps and rules](docs/maps-and-rules.md) | The four rule types with examples |
| [What is covered](docs/what-is-covered.md) | Keys, adapters and settings that are not covered |
| [Security](docs/security.md) | Secrets, passphrases, permissions and audit |
| [Troubleshooting](docs/troubleshooting.md) | Messages, causes and solutions |
| [Development](docs/development.md) | Code layout, tests, unverified parts |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `tool/configkeeper:view` | None (site administrators) | See snapshots, plans and history |
| `tool/configkeeper:capture` | None (site administrators) | Save, import, export and delete snapshots; edit maps |
| `tool/configkeeper:apply` | None (site administrators) | Apply restores and roll them back |

The pages also require `moodle/site:config`.

## Security and privacy

- Values recognised as secrets are encrypted in the database with Moodle's encryption and are not displayed.
- Export files contain secrets only when a passphrase is given. They are then encrypted with AES-256-GCM. All other
  values in the file are readable, so the file should be treated as internal.
- The list of site administrators, default roles, version numbers and similar settings are never restored.
- Snapshots, exports, imports, restores and rollbacks are recorded as Moodle events.
- The Privacy API is implemented. The plugin stores the user id of the person who saved a snapshot or applied a
  restore.
- The plugin provides no web services.

## Known limitations

- The web pages and the command line tool are not covered by automated tests, only by the [test plan](docs/TEST_PLAN.md).
- The adapters for OAuth 2 services and external tools write directly to core tables. They have not been tried with the
  login of a real provider or a real tool. [Development](docs/development.md#unverified-parts) has the complete list.
- The detection of environment specific settings and secrets is based on names and values and can be wrong. Check the
  plan before applying it, and add patterns where needed.
- A complete restore cannot be guaranteed. Settings in `config.php`, files such as logos, and settings that plugins
  keep in their own tables are not covered. See [What is covered](docs/what-is-covered.md#not-covered).
- Callbacks that run when an administration page is saved are not run by a restore.
- Services and tools with duplicate names are skipped, and the snapshot shows a warning.
- For plans with more than about a thousand changes, use the command line tool, because PHP can cut long forms.

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
