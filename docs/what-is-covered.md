# What is covered

## Keys

Every setting has a key of the form `adapter:scope/field`. You use keys in patterns (*Always include*, *Never touch*,
*Extra secrets*) and in map rules. `*` matches anything and case is ignored.

| Adapter | Key | Example |
|---|---|---|
| `cfg` | `cfg:<plugin>/<setting>`, or `cfg:core/<setting>` for the site settings | `cfg:auth_oidc/clientsecret`, `cfg:core/noreplyaddress` |
| `oauth2` | `oauth2:<service name>/<field>` where the field is `baseurl`, `clientid`, `clientsecret` or `endpoint:<name>` | `oauth2:Microsoft/endpoint:token_endpoint` |
| `lti` | `lti:<tool name>/<field>` where the field is `baseurl` or `cfg:<setting>` | `lti:Library/cfg:clientid` |

Patterns:

```
cfg:auth_oidc/*          everything of one plugin
cfg:*/*url*              every setting with url in its name
cfg:core/*               all site settings
oauth2:*                 every OAuth 2 setting
lti:Library/*            one external tool
```

## Covered

- **Site settings** (the `config` table) and **plugin settings** (`config_plugins`). This is almost every admin setting,
  including those of third-party plugins, so long as they store their settings the standard way.
- **OAuth 2 services**: base URL, client id, client secret and every endpoint URL. Matched by the service's name.
- **External tools (LTI)**: the tool's base URL and every row of its configuration (tool URL, client id, public key set
  URL, login URL, redirection URIs...). Matched by the tool's name.

If two OAuth 2 services or two external tools have the same name, they are skipped and the snapshot warns about it.
Rename one. The same goes for two endpoints or two settings with the same name inside of one of them.

## Not covered

The following is not restored. Check these points after every migration.

| What | Reason | Solution |
|---|---|---|
| `$CFG->wwwroot`, `dbhost`, `dataroot` and everything else in `config.php` | They are not in the database | Keep `config.php` per system |
| Settings that `config.php` forces (`$CFG->forced_plugin_settings`) | A database value would have no effect | The plan shows them as **Locked** |
| Paths to programs, files and folders when `config.php` sets `$CFG->preventexecpath` | Moodle does not allow changing them | The plan shows them as **Locked**. Set them in `config.php` |
| Files from the file manager (logos, theme images, uploaded certificates) | They are files, not values | Copy them or re-upload |
| Plugin tables that hold settings: web service tokens, mnet hosts, SAML metadata, custom plugin tables | Each plugin has its own layout | Check by hand. A generic table adapter does not exist |
| Course, user and activity data | Outside the purpose of the tool | The normal backup and copy process |
| Lists of enabled plugins | Some are one comma-separated setting (for example the enabled authentication plugins), so they are restored as that whole string | Include them deliberately and check the result |
| Cached or derived values | Not settings | A cache purge after a restore handles most of them |

## What a restore does not do

- It does not write the list of site administrators, the guest account, default roles or other ids of users, roles and
  hosts. They mean something different on another system.
- It writes through Moodle's `set_config`. Admin settings pages sometimes run extra code when saved (an "updated
  callback", for example rebuilding something). Writing a value directly does not run that code. Purging caches (on by
  default) covers most cases. If a plugin has an expensive callback, save its settings page once after the restore.
- It never creates a setting that does not exist, only updates existing ones. A plugin that is not installed on the
  target is reported as **Gone**.
- It does not write version numbers, release names, cache revision counters or timestamps. They are on a built-in list.
  Restoring them would break upgrades.
