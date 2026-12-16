# Security

## What gets stored, and where

| Data | In the database | In an export file | On screen |
|---|---|---|---|
| Ordinary values | Plain | Plain | Shown (long values are cut) |
| Secrets | Encrypted with Moodle's encryption | Left out, or locked with your passphrase | Never. Only "set" or "empty" |
| Fixed values marked secret (in maps) | Encrypted | Same as secrets | Never |
| Who saved or applied something | User id | Not included | Not shown |

"Secret" means what the plugin recognised as a secret by name (`password`, `secret`, `token`, `apikey`, `privatekey`...) plus your *Extra secrets* patterns. If a setting holds something sensitive but is named oddly, add it under *Extra secrets* **before** taking snapshots. Existing snapshots keep the flags they were taken with.

## Moodle's encryption and the passphrase are different keys

Secrets inside the database are encrypted with a key file in that system's data directory. That key is per system. A snapshot of live, sealed with live's key, cannot be opened by staging.

That's why a file that travels uses a **passphrase** instead: the key is derived with PBKDF2-SHA256 (210,000 rounds, random salt), and the secrets are sealed with AES-256-GCM. Change one byte of the file and decryption fails. Lose the passphrase and the secrets in the file are gone for good.

If the Moodle key of a system changes (restored from backup without the key, for example), secrets in snapshots saved with the old key can't be opened any more. The plan then shows them as *Secret missing*. Import from a file again.

## The file itself

The export is JSON. Everything that isn't a secret is readable by anyone who has it: your host names, your client ids, your SMTP server. Treat it as internal. It is not public, but it isn't a vault either.

- Store the file where only the people who run migrations can read it.
- Don't put the file and the passphrase in the same place.
- Delete the file when the migration is done and verified. Snapshots can be deleted from the dashboard.
- The command line tool writes exported files with permissions 0600.

## Passphrases on the command line

`--passphrase=...` puts the passphrase in your shell history and in the process list. Use `--passphrase-env=VARIABLE` and set the variable with `read -s`. The web interface uses a password field and posts it over HTTPS (make sure it is).

## Permissions

| Capability | Lets you | Default |
|---|---|---|
| `tool/configkeeper:view` | See snapshots, plans, history. Never secrets | Site administrators |
| `tool/configkeeper:capture` | Save, import, export and delete snapshots, edit maps | Site administrators |
| `tool/configkeeper:apply` | Write settings, roll runs back | Site administrators |

No role has these by default. Site administrators always do. They are flagged as risky (configuration, data loss) so that Moodle warns when you grant them.

Anyone who can apply a restore can change addresses and credentials of your single sign-on and mail. Give it to as few people as you'd trust with `config.php`.

## Audit

Moodle events are written for *Snapshot saved*, *Settings restored* and *Restore rolled back*, with the user. Every run stores each old and new value, so you can see exactly what was changed. Values of secrets are stored encrypted there too.

## Privacy

The plugin stores the user id of the administrator who saved or applied something. It is declared in the privacy provider. Data export lists it, and deletion sets the user id to 0 and keeps the record.
