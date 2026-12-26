# Maps and rules

You need a map when the target system uses other addresses than the system the snapshot came from. Typical cases are a
staging snapshot applied to live, or the reverse.

A map is a named list of rules. Pick it on the plan page, or with `--map=` on the command line. Rules are applied while
the plan is built, so what you see on the plan page is already translated.

![A map with five rules](images/mock-maps.png)

## The four rule types

Every rule has a **key pattern** that says which settings it applies to. `*` matches every setting. Keys look like
`cfg:auth_oidc/endpoint`, see [keys](what-is-covered.md#keys).

| Type | Does | Typical use |
|---|---|---|
| Replace text | Swaps a piece of text inside the saved value, ignoring case | `staging.example.com` to `www.example.com` |
| Replace by pattern | Regular expression, with delimiters | `~https://[a-z]+\.example\.com~` to `https://www.example.com` |
| Set a fixed value | Ignores the saved value and writes the given one | A secret the file does not hold. A setting that must differ |
| Leave alone | Never touches the matching settings | Branding, anything you set by hand on this system |

**Order of precedence:** leave alone beats fixed value, fixed value beats the text rules. The text rules (replace and
pattern) all run, one after another, in the order shown.

A replacement value can be marked as a secret. It is then stored encrypted, shown as dots, and only written to an export
file if you give a passphrase. Settings it was written to are hidden in the plan and encrypted in the history. When you
edit such a rule the field is empty: leave it empty to keep the stored value. If the setting itself is not recognised as
a secret, add it under *Extra secrets* too, so that later snapshots hide it.

A fixed value also **brings a setting into scope** even when it is not environment specific by itself. That is how you
set something you know must be different on the target.

## Text rules and structured values

Some settings are not plain text. They are handled as follows:

- **PHP-serialised values** (`a:2:{s:3:"url";s:29:"https://...`) store the length of each string. A plain text
  replacement would corrupt them. Config Keeper unserialises, replaces inside each string, and serialises again. Objects
  inside are never rewritten, the value is left as it was. This is the same for *Replace by pattern*: the pattern sees
  each string, not the serialised form.
- **JSON values** escape slashes (`https:\/\/host`). For a *Replace text* pair that contains a slash, the escaped form
  is replaced too.
- **Plain text and HTML** (for example a footer with links) are replaced as text.

## Applying a map backwards

The plan page has *Apply the map backwards* (`--reverse` on the command line). Every "replace text" rule swaps its two
sides. Pattern rules and fixed values cannot be reversed and are ignored.

One map, `Staging to live`, can therefore also be used to apply a live snapshot to staging.

## Examples

### Staging snapshot to live

| Type | Applies to | Find | Replace with |
|---|---|---|---|
| Replace text | `*` | `staging.example.com` | `www.example.com` |
| Replace text | `*` | `stg-` | `prd-` |
| Set a fixed value | `cfg:auth_oidc/clientsecret` | | the live secret, marked secret |
| Leave alone | `cfg:local_branding/*` | | |

### Mail must not go out from a refreshed staging

When refreshing staging from live (see [guide C](migration-guide.md#c-live-data-is-copied-down-to-staging)), live's mail
settings arrive with the data. Take a snapshot on staging first, as the guide says. As an additional safeguard, add
rules to the map:

| Type | Applies to | Replace with |
|---|---|---|
| Set a fixed value | `cfg:core/smtphosts` | your test mail catcher, for example `mailhog:1025` |
| Set a fixed value | `cfg:core/noreplyaddress` | `noreply@staging.example.com` |

The most reliable safeguard is outside the database. Put `$CFG->noemailever = true;` in staging's `config.php`, where a
database copy cannot change it. Config Keeper cannot set this value.

### Only one plugin's settings

Set the restore mode to "Only settings on the include list" in the settings and put `cfg:auth_oidc/*` under *Always
include*. The plan then shows only what that plugin would change.

### Everything below one host

If a plugin keeps many URLs under one host, one replace rule is enough.

## Testing a map

Plan with it and read the right-hand column, which already shows the translated values. If a value came out in a way you
did not expect, look at the order of your rules and at whether a pattern is too broad. Nothing is written until you
apply.
