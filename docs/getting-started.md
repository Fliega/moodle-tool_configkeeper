# Getting started

Ten minutes, and nothing gets changed until the last step.

## What you need

- Moodle 4.5, 5.0 or 5.1, with PHP 8.1+ and the `openssl` extension.
- Site administrator access, and shell access if you want the command line tool.
- A way to keep a file safe outside the Moodle database and data directory. A password manager's file storage, a vault, an encrypted share.

## 1. Install it on every system

Copy the plugin folder to `admin/tool/configkeeper`. On Moodle 5.1 the web root moved, so it goes to `public/admin/tool/configkeeper`. Open *Site administration, Notifications* and let Moodle install it.

Do this on test, staging and live. When you copy staging over live, the plugin arrives with it, but installing it everywhere first means you have it on live **before** the first move, which is when you need it for step 1 of the workflow.

You'll find it under *Site administration, Server, Config Keeper*.

## 2. Name this system

*Config Keeper, Settings, Environment.* Type `live`, `staging` or `test`. It is only a label that gets stored in snapshots so you can tell them apart later. It never changes what is restored.

While you are there, look at the other settings:

| Setting | What it does | Leave it |
|---|---|---|
| Which settings to restore | The default for new plans | on "Environment specific", the safe choice |
| Always include | Patterns that count as environment specific even if they don't look like it | empty for now |
| Never touch | Patterns that are never written back | empty for now |
| Extra secrets | Patterns that must be treated as secrets | empty for now |
| Purge caches after a restore | Makes new values take effect at once | on |
| Automatic snapshots to keep | Used by the nightly task, which is off by default | 7 |

## 3. Save a first snapshot

*Snapshots, Save a snapshot of this system.* Give it a name and press the button. A few seconds later you see the list of everything that was saved, sorted into three views:

- **Environment specific**: addresses, hosts, endpoints, client ids, secrets. This is what a default restore will touch.
- **Secrets**: the ones that are encrypted and never displayed.
- **All**: everything, including the ordinary options.

Scroll through the first view. If a setting you expected is missing, add a pattern under *Always include*. If a setting you don't want touched is there, add it under *Never touch*. Patterns look like `cfg:local_myplugin/*`, see [what is covered](what-is-covered.md#keys).

## 4. Look at a plan without applying it

Press *Plan restore*. Since nothing has changed since you took the snapshot, the plan says "Nothing to change". That is the sanity check: a snapshot of a system, restored onto the same system, is a no-op.

Now change one URL setting on purpose, plan again, and watch it show up as a row with the old and new value. Don't apply it. Change the setting back.

## 5. Export a file

On the snapshot page, *Export this snapshot*. Enter a passphrase and download. Without a passphrase, secrets are left out of the file. With one, they are locked inside it.

Keep the file and the passphrase in different places.

## Next

You have the pieces. The [migration guide](migration-guide.md) puts them in order for your actual move.
