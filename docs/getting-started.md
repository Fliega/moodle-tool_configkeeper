# Getting started

This guide covers the installation, a first snapshot and an export file. No restore is applied in this guide.

## Requirements

- Moodle 4.5 to 5.3, with PHP 8.1 or later and the `openssl` extension.
- Site administrator access, and shell access if you want the command line tool.
- A safe place for a file outside the Moodle database and data directory, for example the file storage of a password
  manager, a vault or an encrypted share.

## 1. Install it on every system

Copy the plugin folder to `admin/tool/configkeeper`. In Moodle 5.1 and later, copy it to
`public/admin/tool/configkeeper`. Open *Site administration, Notifications* and let Moodle install it.

Do this on test, staging and live. The plugin is needed on live **before** the first move, because the snapshot is saved
there.

The plugin is under *Site administration, Server, Config Keeper*.

## 2. Name this system

*Config Keeper, Settings, Environment.* Type `live`, `staging` or `test`. It is only a label that gets stored in
snapshots so you can tell them apart later. It never changes what is restored.

The other settings:

| Setting | Purpose | Recommended for the start |
|---|---|---|
| Which settings to restore | The default for new plans | "Environment specific" |
| Always include | Patterns that count as environment specific even if they are not recognised | Empty |
| Never touch | Patterns that are never written back | Empty |
| Extra secrets | Patterns that must be treated as secrets | Empty |
| Purge caches after a restore | Makes new values take effect at once | On |
| Automatic snapshots to keep | Used by the nightly task, which is off by default | 7 |

## 3. Save a first snapshot

*Snapshots, Save a snapshot of this system.* Give it a name and press the button. The saved settings are then listed in
three views:

- **Environment specific**: addresses, hosts, endpoints, client ids, secrets. This is what a default restore will touch.
- **Secrets**: the ones that are encrypted and never displayed.
- **All**: everything, including the ordinary options.

Check the first view. If a setting you expected is missing, add a pattern under *Always include*. If a setting you do
not want touched is there, add it under *Never touch*. Patterns look like `cfg:local_myplugin/*`, see [what is
covered](what-is-covered.md#keys).

## 4. Look at a plan without applying it

Press *Plan restore*. Since nothing has changed since you took the snapshot, the plan says "Nothing to change". This
confirms that restoring a snapshot onto an unchanged system has no effect.

Then change one URL setting, plan again, and check that it appears with the current and the new value. Do not apply the
plan. Change the setting back.

## 5. Export a file

On the snapshot page, *Export this snapshot*. Enter a passphrase and download. Without a passphrase, secrets are left
out of the file. With one, they are locked inside it.

Keep the file and the passphrase in different places.

## Next steps

The [migration guide](migration-guide.md) describes complete migrations.
