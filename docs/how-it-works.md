# How it works

## Snapshots

A snapshot is a copy of every setting this system has right now. Each setting gets a **key**, the value, and two flags:

- *environment specific*: it looks tied to a place (an address, a host name, an e-mail sender, a client id, a secret)
- *secret*: it looks like a password or a token

Secrets are encrypted in the database with Moodle's own encryption. They are never displayed.

What the plugin reads: the `config` and `config_plugins` tables (which hold nearly all settings), OAuth 2 services by
name, and external tools (LTI) by name. See [what is covered](what-is-covered.md).

## Scope: what a restore touches

A restore reads the snapshot, not the current system. For each setting in the snapshot:

| Condition | Result |
|---|---|
| On the built-in never-touch list (versions, cache revisions) | **Never touched** |
| On your never-touch list | **Excluded** |
| A map rule says leave alone | **Skipped** |
| Not environment specific, and the mode is the default | **Not in scope** |
| The snapshot has no value for it (a secret left out of the file) | **Secret missing** |
| Does not exist on this system any more | **Gone** |
| Fixed in `config.php` | **Locked** |
| Already has the value it would get | **Matches** |
| Otherwise | **Will change** |

Settings that are *not* in the snapshot are never considered. Settings added by an upgrade are therefore kept, because
they did not exist when the snapshot was taken.

### The three modes

- **Environment specific settings only** (default). Addresses and credentials come back, ordinary options stay as the
  upgrade left them.
- **Only settings on the include list.** For full control over the settings that are restored.
- **Everything not on a never-touch list.** Restores ordinary options as well. Use it when the complete previous
  configuration of the live system is needed, and check the plan carefully.

### Detection

Whether a setting is environment specific is estimated from its name and value:

- The name suggests an address or an identifier (`url`, `endpoint`, `host`, `server`, `domain`, `smtp`, `ldap`, `proxy`,
  `callback`, `redirect`, `clientid`, `tenant`, `bucket`, `region`, `webhook`, `noreply`...).
- The name suggests a secret (`password`, `secret`, `token`, `apikey`, `privatekey`, `dbpass`, `bind_pw`, `salt`...),
  unless it also suggests a policy (`passwordpolicy`, `minpasswordlength`, `tokenlifetime`).
- The setting has a password field on its admin page.
- The value looks like a URL, a host name, an e-mail address or an IP address, or contains the host name of this system.
- The value holds a private key or an address with a password. It is then a secret as well.
- The value contains the host name of this system.

The detection can be wrong. Correct it with *Always include* and *Never touch*. The corrections also apply to later
snapshots.

## Maps

A map is a named list of rules that are applied to the values of a snapshot while it is restored. You need one only when
the target uses different addresses than the system the snapshot came from. [All the details](maps-and-rules.md).

## Runs and rollback

Applying a restore creates a **run**. For every setting written, the run keeps the old and new value (secrets
encrypted). Each write is read back to check that it stuck.

Rolling back puts the old values back, but only where the setting still holds the value the run wrote and may still be
written. If someone changed it in the meantime it is reported as *Left alone*. This is intended, because a rollback must
not overwrite a newer change.

## Design decisions

| Question | Decision | Reason | Alternative |
|---|---|---|---|
| Transport of snapshots | A plain JSON file, secrets locked by passphrase | A database copy wipes plugin tables, so the file has to live outside | Keep them in the database only, fine for in-place upgrades |
| Default scope of a restore | Only environment specific, by default | Old ordinary options would overwrite new defaults | The "everything" mode |
| Matching of settings | By key (`plugin/name`), never by database id | Ids differ between systems | None suitable |
| OAuth 2 services and LTI tools | Matched by **name** | Same reason. Duplicated names are skipped and reported | Match by id: wrong after a copy |
| Secrets in the file | Left out unless a passphrase is given | A forgotten file should not disclose secrets | Always include them, locked |
| Writing settings | Through Moodle's own `set_config` | Keeps its caching and logging | Direct SQL: faster, with a higher risk |
| Permissions | Three capabilities: view, capture (also import/export/maps), apply | Reading a plan and applying it are different rights | One capability |
| Automatic snapshots | Optional nightly task, off by default | Administrators decide whether it is needed | On by default |
| Other tables | Adapters for OAuth 2 and LTI | These hold addresses and secrets too | A generic "any table" adapter, not built yet |

## Comparison with related Moodle functions

- **`config.php`:** A value that should never be stored in the database can be set in `config.php`
  (`$CFG->forced_plugin_settings`). A database copy cannot overwrite it. This is the preferred solution where it is
  possible. Config Keeper shows such settings as *Locked* and does not try to write them.
- **Admin presets:** The core tool exports site settings to XML, imports them on another site, previews them and can
  roll back. It is designed to carry a configuration to another site. Its documentation does not describe a mapping of
  values, and it works on administration settings, so OAuth 2 services and external tools do not appear to be included.
  It does not record what one particular system had before a move.
- **Config Keeper:** It saves the state of one system, restores the values of that system after a move, and translates
  addresses when needed.

No tool can guarantee that every setting is restored. Config Keeper shows a plan before anything is written, a second
plan afterwards that should report no changes, and a [list of what is not covered](what-is-covered.md#not-covered).

## Scope of the tool

Config Keeper is not a configuration management system and does not keep systems in sync over time. Values that must
never be overwritten belong in `config.php`.
