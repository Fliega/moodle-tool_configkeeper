# How it works

## Snapshots

A snapshot is a copy of every setting this system has right now. Each setting gets a **key**, the value, and two flags:

- *environment specific*: it looks tied to a place (an address, a host name, an e-mail sender, a client id, a secret)
- *secret*: it looks like a password or a token

Secrets are encrypted in the database with Moodle's own encryption. They are never displayed.

What the plugin reads: the `config` and `config_plugins` tables (this is where nearly everything lives), OAuth 2 services by name, and external tools (LTI) by name. See [what is covered](what-is-covered.md).

## Scope: what a restore touches

A restore reads the snapshot, not the current system. For each setting in the snapshot:

| Condition | Result |
|---|---|
| On the built-in never-touch list (versions, cache revisions) | **Never touched** |
| On your never-touch list | **Excluded** |
| A map rule says leave alone | **Skipped** |
| Not environment specific, and the mode is the default | **Not in scope** |
| The snapshot has no value for it (a secret left out of the file) | **Secret missing** |
| Doesn't exist on this system any more | **Gone** |
| Fixed in `config.php` | **Locked** |
| Already has the value it would get | **Matches** |
| Otherwise | **Will change** |

Settings that are *not* in the snapshot are never part of the picture. That is how new settings from an upgrade survive: they didn't exist when the snapshot was taken.

### The three modes

- **Environment specific settings only** (default). Addresses and credentials come back, ordinary options stay as the upgrade left them.
- **Only settings on the include list.** For people who want full control: write down exactly which patterns count.
- **Everything not on a never-touch list.** Restores ordinary options as well. Use it when staging was an experiment and you really want live's old configuration back, and read the plan twice.

### The guess

"Environment specific" is a guess, made from the name and the value:

- The name sounds like an address or an identifier (`url`, `endpoint`, `host`, `server`, `domain`, `smtp`, `ldap`, `proxy`, `callback`, `redirect`, `clientid`, `tenant`, `bucket`, `region`, `webhook`, `noreply`...).
- The name sounds like a secret (`password`, `secret`, `token`, `apikey`, `privatekey`, `dbpass`, `bind_pw`, `salt`...), unless it also sounds like a policy (`passwordpolicy`, `minpasswordlength`, `tokenlifetime`).
- The setting has a password field on its admin page.
- The value looks like a URL, a host name, an e-mail address or an IP address.
- The value contains the host name of this system.

It will be wrong sometimes. Use *Always include* and *Never touch* to correct it once, and it stays corrected for every later snapshot.

## Maps

A map is a named list of rules that are applied to the values of a snapshot while it is restored. You need one only when the target uses different addresses than the system the snapshot came from. [All the details](maps-and-rules.md).

## Runs and rollback

Applying a restore creates a **run**. For every setting written, the run keeps the old and new value (secrets encrypted). Each write is read back to check that it stuck.

Rolling back puts the old values back, but only where the setting still holds the value the run wrote and may still be written. If someone changed it in the meantime it is reported as *Left alone*. That is on purpose: rolling back must never destroy a newer change.

## Design decisions

These are the choices made while building it. You can disagree with any of them, and most can be changed.

| Question | Decided | Why | Alternative |
|---|---|---|---|
| Where do snapshots travel? | A plain JSON file, secrets locked by passphrase | A database copy wipes plugin tables, so the file has to live outside | Keep them in the database only, fine for in-place upgrades |
| Restore everything or only environment specific? | Only environment specific, by default | Old ordinary options would overwrite new defaults | The "everything" mode |
| How are settings matched? | By key (`plugin/name`), never by database id | Ids differ between systems | None sensible |
| OAuth 2 services and LTI tools | Matched by **name** | Same reason. Duplicated names are skipped and reported | Match by id: wrong after a copy |
| Secrets in the file | Left out unless a passphrase is given | A file you forget about shouldn't leak | Always include them, locked |
| Writing settings | Through Moodle's own `set_config` | Keeps its caching and logging | Raw SQL: faster, riskier |
| Who may do what | Three capabilities: view, capture (also import/export/maps), apply | Reading a plan and writing it are different powers | One capability |
| Automatic snapshots | Optional nightly task, off by default | You decide if it's wanted | On by default |
| Other tables | Adapters for OAuth 2 and LTI | These hold addresses and secrets too | A generic "any table" adapter, not built yet |

## What it does not try to be

It's not a configuration management system, and it doesn't try to keep systems in sync over time. It remembers and restores. If you want values to never be overwritten, put them in `config.php`.
