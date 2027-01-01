# Security

## What gets stored, and where

| Data | In the database | In an export file | On screen |
|---|---|---|---|
| Ordinary values | Plain | Plain | Shown (long values are cut) |
| Secrets | Encrypted with Moodle's encryption | Left out, or locked with your passphrase | Never. Only "set" or "empty" |
| Fixed values marked secret (in maps) | Encrypted | Same as secrets | Never |
| Who saved or applied something | User id | Not included | Not shown |

"Secret" means what the plugin recognised as a secret by name (`password`, `secret`, `token`, `apikey`, `privatekey`,
`dbpass`, `bind_pw`...), every setting that has a password field on its admin page, every value that holds a private key or an
address with a password (`https://user:password@host`), plus your *Extra secrets* patterns.
If a setting holds something sensitive but its name does not suggest it, add it under *Extra secrets* **before** taking
snapshots. A pattern you add later hides the value in existing snapshots and in new export files too, but it stays
unencrypted in the database until you delete those snapshots.

An imported file can mark more settings as secret, never fewer: what this system knows to be a secret is treated as one.

## Moodle's encryption and the passphrase are different keys

Secrets inside the database are encrypted with a key file in that system's data directory. That key is per system. A
snapshot of live, sealed with live's key, cannot be opened by staging.

Export files therefore use a **passphrase** instead: the key is derived with PBKDF2-SHA256 (210,000 rounds, random
salt), and the secrets are sealed with AES-256-GCM. If the locked part is changed, decryption fails. Without the
passphrase, the secrets in the file cannot be recovered.

If the Moodle key of a system changes (restored from backup without the key, for example), secrets in snapshots saved
with the old key cannot be opened any more. The plan then shows them as *Secret missing*. Import from a file again.

## The file itself

The export is JSON. Everything that is not a secret is readable by anyone who has it: your host names, your client ids,
your SMTP server. Treat it as internal.

- Store the file where only the people who run migrations can read it.
- Do not put the file and the passphrase in the same place.
- Delete the file when the migration is done and verified. Snapshots can be deleted from the dashboard.
- The command line tool writes exported files with permissions 0600.

## Passphrases on the command line

`--passphrase=...` puts the passphrase in your shell history and in the process list. Use `--passphrase-env=VARIABLE`
and set the variable with `read -s`. The web interface uses a password field and sends it with the form, so make sure
that the site uses HTTPS.

## Permissions

| Capability | Lets you | Default |
|---|---|---|
| `tool/configkeeper:view` | See snapshots, plans, history. Never secrets | Site administrators |
| `tool/configkeeper:capture` | Save, import, export and delete snapshots, edit maps | Site administrators |
| `tool/configkeeper:apply` | Write settings, roll runs back | Site administrators |

Exporting opens the secrets: whoever may save and export can choose a passphrase and read every password in the file with it. Give
`tool/configkeeper:capture` only to people who may know the passwords of the site.

No role has these by default. Site administrators always do. The pages also need `moodle/site:config`, so these
capabilities alone are not enough. They are flagged as risky (configuration, data loss) so that Moodle warns when you
grant them.

Anyone who can apply a restore can change addresses and credentials of your single sign-on and mail. Grant it only to
people who may also edit `config.php`.

## What a restore never writes

The list of site administrators, the guest account, the default roles and other settings that hold ids of users, roles
or hosts are never written, in any mode. If `config.php` sets `$CFG->preventexecpath`, paths to programs, files and
folders are left alone as well, the same way the admin pages refuse them. Rolling back follows the same rules.

## Audit

Moodle events are written for *Snapshot saved*, *Snapshot exported* (with or without secrets), *Snapshot imported*,
*Settings restored* and *Restore rolled back*, with the user. The command line tool acts as the main administrator.
Restored site and plugin settings also appear under *Reports > Config changes*, with secrets masked. Every run stores
each old and new value, so you can see exactly what was changed. Values of secrets are stored encrypted there too.

## Privacy

The plugin stores the user id of the administrator who saved or applied something. It is declared in the privacy
provider. Data export lists it, and deletion sets the user id to 0 and keeps the record.
