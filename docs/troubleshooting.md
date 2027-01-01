# Troubleshooting

## The plan says "Nothing to change" although changes were expected

- The restore mode limits the plan. The default only restores environment specific settings. Try "Everything not on a
  never-touch list" on the plan page, and look at what appears as **Will change**.
- The snapshot was taken on the same state. Check the snapshot's date and address on its page.
- The settings are not in the snapshot: they were new, or in a plugin that was not installed then. Open the snapshot,
  switch to *All*, search for the setting.

## An expected setting is under "Not in scope"

It was not recognised as environment specific. Add a pattern under *Settings, Always include*, for example
`cfg:local_myplugin/mode`. The include list is checked when the plan is built, so existing snapshots pick it up straight
away.

## A setting shows as Locked

Something in `config.php` forces it (`$CFG->forced_plugin_settings`, or a plain `$CFG->name = ...`). Writing the
database would change nothing. Change `config.php` instead.

## A setting shows as Gone

It does not exist on this system. The plugin was removed, renamed or not installed on the target. Install it, or ignore
the row. Config Keeper never creates settings.

## A secret shows as "Secret missing"

The file was exported without a passphrase, or imported without one. Either:

1. Export again from the source, with a passphrase.
2. Or add a "Set a fixed value" rule for that key to a map, mark it secret, and plan with the map.

The same appears for a rule of a map whose secret was left out of the file. Edit the rule and enter the value again.

## A run says "changed after the plan was shown"

Somebody changed the setting or the map while the plan was open, so the setting was left alone. Open the plan again and look at
the new values.

## "Another restore or rollback is running"

Only one of them runs at a time. Wait until it is complete, look at *History*, and build the plan again.

## "Wrong passphrase, or the file was changed"

Check the passphrase, for example for trailing whitespace. The command line option `--passphrase-env` reads the variable
exactly as set.

## "This is not a Config Keeper export file"

The wrong file was selected, or an editor changed it. The file must start with `{"format": 1`.

## Import says the file holds locked secrets and no passphrase was given

The settings were imported but their secrets are not available. Import it again with the passphrase (a second snapshot
is created, delete the first).

## Applied, but the site behaves as before

- Caches are purged by default, unless this is switched off. To purge them by hand: `php admin/cli/purge_caches.php`.
- OPcache or PHP-FPM may still use an old `config.php` after a deployment. This is not related to the restored settings.
- The plugin runs code when its settings page is saved, and that code did not run. Open the plugin's settings page and
  press *Save changes* once.

## A rollback says "Left alone"

Someone, or a restore, changed the setting after the run, so rolling back would overwrite a newer value. That is
intended. Change it by hand if you want it back.

## A run says "The value was written but reading it back gave something else"

The stored value differs from the written one. Possible causes are a setting that is also forced in `config.php`, or a
plugin that normalises values. Check the setting and the plugin.

## Two OAuth 2 services or tools with the same name

They are skipped, and the snapshot warns about it. Rename one. Matching is by name because ids are not the same on two
systems.

## The command line says "There is no snapshot yet"

You used `--id=latest` (or no `--id`) before any snapshot or import. Run `list` to see what exists.

## Getting help

See [SUPPORT.md](../SUPPORT.md). In an issue, include the Moodle version, the steps and the message. Do not paste
tokens, secrets or export files.
