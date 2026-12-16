# Troubleshooting

## The plan says "Nothing to change", and you expected changes

- The mode. The default only restores environment specific settings. Try "Everything not on a never-touch list" on the plan page, and look at what appears as **Will change**.
- The snapshot was taken on the same state. Check the snapshot's date and address on its page.
- The settings aren't in the snapshot: they were new, or in a plugin that wasn't installed then. Open the snapshot, switch to *All*, search for the setting.

## A setting you expected is under "Not in scope"

It didn't look environment specific. Add a pattern under *Settings, Always include*, for example `cfg:local_myplugin/mode`. The include list is checked when the plan is built, so existing snapshots pick it up straight away.

## A setting shows as Locked

Something in `config.php` forces it (`$CFG->forced_plugin_settings`, or a plain `$CFG->name = ...`). Writing the database would change nothing. Change `config.php` instead.

## A setting shows as Gone

It doesn't exist on this system. The plugin was removed, renamed or not installed on the target. Install it, or ignore the row. Config Keeper never creates settings.

## A secret shows as "Secret missing"

The file was exported without a passphrase, or imported without one. Either:

1. Export again from the source, with a passphrase.
2. Or add a "Set a fixed value" rule for that key to a map, mark it secret, and plan with the map.

## "Wrong passphrase, or the file was changed"

It's one of those. Check for trailing whitespace in what you pasted. The command line option `--passphrase-env` reads the variable exactly as set.

## "This is not a Config Keeper export file"

You picked the wrong file, or an editor changed it. The file must start with `{"format": 1`.

## Import says the file holds locked secrets and no passphrase was given

The settings were imported but their secrets are not available. Import it again with the passphrase (a second snapshot is created, delete the first).

## Applied, but the site behaves as before

- Caches. They're purged by default, unless you switched that off. Purge by hand: `php admin/cli/purge_caches.php`.
- OPcache or a PHP-FPM that caches `config.php`. Not related to settings, but it happens after a deploy.
- The plugin runs code when its settings page is saved, and that code didn't run. Open the plugin's settings page and press *Save changes* once.

## A rollback says "Left alone"

Someone, or a restore, changed the setting after the run, so rolling back would overwrite a newer value. That is intended. Change it by hand if you want it back.

## A run says "The value was written but reading it back gave something else"

Something intercepted the write. A setting that is also forced in `config.php`, or a plugin that normalises values. Look at the setting and at the plugin.

## Two OAuth 2 services or tools with the same name

They're skipped, and the snapshot warns about it. Rename one. Matching is by name because ids aren't the same on two systems.

## The command line says "There is no snapshot yet"

You used `--id=latest` (or no `--id`) before any snapshot or import. Run `list` to see what exists.

## Very large plans

The web page posts one checkbox per setting. If a plan has more than about a thousand changes, PHP's `max_input_vars` can cut the list. Use the command line for those.

## Still stuck

Open an issue with the Moodle version, what you did and the message. Don't paste tokens, secrets or export files.
