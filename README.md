<p align="center"><img src="docs/images/hero.svg" alt="Config Keeper" width="100%"></p>

# Config Keeper for Moodle

`tool_configkeeper` remembers which settings belong to a system, so you can move a Moodle between test, staging and live without retyping them manually.

Here is the situation it was written for. You upgrade Moodle on staging. Once staging is happy, staging becomes live. But staging talks to `staging.example.com`, uses its own OAuth client, its own LTI keys, its own SMTP host. Live uses different ones. After the move somebody has to go through every plugin and put the live values back by hand, and nobody trusts the list they made last time.

Config Keeper keeps that list for you. Save a snapshot on live before the move. Afterwards, import it, read the plan, press apply. Only the settings that were in the snapshot are touched. Whatever the upgrade added is left alone.

Maintained by [@Fliega](https://github.com/Fliega). GPL v3 or later, like Moodle.

![The restore plan: what is on this system now, and what it will be after the restore](docs/images/mock-plan.png)

> The screenshots here are mockups drawn from the real page layout, not captures of a running site. See [Status](#status) for what has been run and what has not.

## The workflow

![Save, move, import, restore](docs/images/workflow.svg)

1. **On live, before the move:** save a snapshot and export it to a file. Lock the secrets with a passphrase.
2. **Your normal process:** copy staging over live, or upgrade, or whatever you do today.
3. **On live, afterwards:** import the file. It shows up as a snapshot.
4. **Check, then apply:** the plan page lists every setting that would change, old value next to new value. Untick what you don't want. Apply. If something looks wrong, roll the whole run back.

The export file matters. A database copy replaces the tables of this plugin too, so snapshots stored only in the database are gone with it. The file is the copy that survives.

Details with every step: [the migration guide](docs/migration-guide.md).

## What you get

**A real mapping, not a mass copy.** A restore only visits settings that are in the snapshot. New settings from an upgrade are never looked at, and by default neither are ordinary options. Restoring a three-year-old default over a new one is how upgrades go wrong.

**It guesses what is environment specific, and tells you.** Addresses, endpoints, host names, e-mail senders, client ids and anything that looks like a secret are flagged when the snapshot is taken. You can add your own patterns, or switch to "restore everything".

**Maps for when the addresses change.** Moving staging values to live? Add a rule that swaps `staging.example.com` for `www.example.com` while restoring. Rules can replace text, replace by pattern, set a fixed value (handy for secrets) or leave a setting alone. A map can also be applied backwards.

![A map with five rules](docs/images/mock-maps.png)

**Works in every direction.** Test to staging, staging to live, live back down to staging. The snapshot is just "what this system looked like". You decide which system it goes to.

**Beyond the settings table.** Besides site and plugin settings it covers OAuth 2 services (base URL, client id and secret, every endpoint) and external tools (LTI) by name, because ids differ between systems.

**Secrets stay secrets.** They are encrypted in the database with Moodle's own encryption, never shown on screen, and only written to an export file if you give a passphrase (AES-256-GCM).

**Everything can be undone.** Every written value is kept. Roll back a run and the old values return, unless someone changed that setting in the meantime. Then it's left alone and reported.

![A finished run, with the rollback button](docs/images/mock-runs.png)

**A command line for when the website is not an option.** Right after a database copy the web interface may point at the wrong address. The CLI doesn't care.

![The same workflow in a terminal](docs/images/mock-cli.png)

## Is there something that already does this?

Partly, yes, and it's worth knowing what.

- **`config.php`.** If a value should never be stored in the database at all, put it in `config.php` (`$CFG->forced_plugin_settings`). Then it can't be overwritten by a database copy. Use this wherever you can. Config Keeper shows such settings as *Locked* and doesn't try to write them.
- **Admin presets.** The core admin presets tool exports site settings to XML, imports them on another site, previews them and can roll back. It is built to carry a configuration to another site. I found no value mapping in its documentation, and it works on admin settings, so OAuth 2 services and external tools are, as far as I can tell, not part of it. It also doesn't remember what one particular system had before a move.
- **Config Keeper** is the missing middle: remember this system, move, put its own values back, translate addresses when needed.

No tool can guarantee that every last setting is back, and this one doesn't pretend to. What it gives you is a plan you can read before anything is written, a second plan afterwards that should say "nothing to change", and a list of what it doesn't cover ([here](docs/what-is-covered.md)).

## Try it

```bash
# On live, before the move
php admin/tool/configkeeper/cli/keeper.php capture --name="Before move" --environment=live
php admin/tool/configkeeper/cli/keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS

# ... staging is copied over live ...

php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
php admin/tool/configkeeper/cli/keeper.php plan        # nothing is written
php admin/tool/configkeeper/cli/keeper.php apply --yes
php admin/tool/configkeeper/cli/keeper.php plan        # should now report no changes
```

Prefer clicking? The same steps are under *Site administration, Server, Config Keeper*.

![Dashboard with snapshots, capture and import](docs/images/mock-dashboard.png)

## Install

Copy the folder to `admin/tool/configkeeper` (in Moodle 5.1: `public/admin/tool/configkeeper`), then open *Site administration, Notifications*. Install it on **every** system in your chain, because it has to exist on the target to do the restoring. [Getting started](docs/getting-started.md) has the rest.

Requires Moodle 4.5 to 5.3, PHP 8.1 or newer and the PHP `openssl` extension.

## Documentation

| | |
|---|---|
| [Getting started](docs/getting-started.md) | Install, first snapshot, what to look at |
| [Migration guide](docs/migration-guide.md) | Staging to live, live to staging, in-place upgrade, test chain, step by step |
| [How it works](docs/how-it-works.md) | Snapshots, scope, maps, the decisions behind it |
| [Maps and rules](docs/maps-and-rules.md) | The four rule types with examples |
| [What is covered](docs/what-is-covered.md) | Keys, adapters, what is not covered |
| [Security](docs/security.md) | Secrets, passphrases, permissions |
| [Troubleshooting](docs/troubleshooting.md) | The messages and what to do |
| [Development](docs/development.md) | Tests, CI, known soft spots |

## Status

Version 0.1.0, alpha.

**Run:** the plain-PHP tests (63 of them: key patterns, detection, scope, translation of text, JSON and serialised values, the planner, the encrypted export file, and a whole staging-to-live story played through in memory). Every PHP file passes a syntax check and no line is over 132 characters.

**IMPORTANT:** Use at your own risk, and backup, backup, backup: The database tests (snapshots, apply and rollback, OAuth 2 adapter, privacy etc), Moodle's code checker and the CI workflow, and every page of the web interface. Treat the OAuth 2 and external tool adapters as the least certain parts, because they write straight to core tables. Try it on a copy first. [docs/development.md](docs/development.md) lists the soft spots.

## Contributing

Issues and pull requests are welcome. Please never paste real tokens or secrets into an issue. Copyright 2026 Fliega ([@Fliega](https://github.com/Fliega)), GPL v3 or later, see [LICENSE](LICENSE).
