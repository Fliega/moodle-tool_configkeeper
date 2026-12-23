# Maps and rules

You need a map when the target system uses other addresses than the system the snapshot came from. Typical: you push a staging snapshot to live, or the other way round.

A map is a named list of rules. Pick it on the plan page, or with `--map=` on the command line. Rules are applied while the plan is built, so what you see on the plan page is already translated.

![A map with five rules](images/mock-maps.png)

## The four rule types

Every rule has a **key pattern** that says which settings it applies to. `*` matches every setting. Keys look like `cfg:auth_oidc/endpoint`, see [keys](what-is-covered.md#keys).

| Type | Does | Typical use |
|---|---|---|
| Replace text | Swaps a piece of text inside the saved value, ignoring case | `staging.example.com` to `www.example.com` |
| Replace by pattern | Regular expression, with delimiters | `~https://[a-z]+\.example\.com~` to `https://www.example.com` |
| Set a fixed value | Ignores the saved value, writes yours | A secret the file doesn't hold. A setting that must differ |
| Leave alone | Never touches the matching settings | Branding, anything you set by hand on this system |

**Order of precedence:** leave alone beats fixed value, fixed value beats the text rules. The text rules (replace and pattern) all run, one after another, in the order shown.

A replacement value can be marked as a secret. It is then stored encrypted, shown as dots, and only written to an export file if you give a passphrase. Settings it was written to are hidden in the plan and encrypted in the history. When you edit such a rule the field is empty: leave it empty to keep the stored value. If the setting itself isn't recognised as a secret, add it under *Extra secrets* too, so that later snapshots hide it.

A fixed value also **brings a setting into scope** even when it isn't environment specific by itself. That is how you set something you know must be different on the target.

## What the text rules do to odd values

Some settings aren't plain text. Replace text handles them:

- **PHP-serialised values** (`a:2:{s:3:"url";s:29:"https://...`) store the length of each string. A naive replace corrupts them. Config Keeper unserialises, replaces inside each string, and serialises again. Objects inside are never rewritten, the value is left as it was.
- **JSON values** escape slashes (`https:\/\/host`). For a pair that contains a slash, the escaped form is replaced too.
- **Plain text and HTML** (for example a footer with links) are replaced as text.

## Applying a map backwards

The plan page has *Apply the map backwards* (`--reverse` on the command line). Every "replace text" rule swaps its two sides. Pattern rules and fixed values can't be reversed and are ignored.

So one map, `Staging to live`, can also take a live snapshot to staging.

## Recipes

### Staging snapshot to live

| Type | Applies to | Find | Replace with |
|---|---|---|---|
| Replace text | `*` | `staging.example.com` | `www.example.com` |
| Replace text | `*` | `stg-` | `prd-` |
| Set a fixed value | `cfg:auth_oidc/clientsecret` | | the live secret, marked secret |
| Leave alone | `cfg:local_branding/*` | | |

### Mail must not go out from a refreshed staging

When refreshing staging from live (see [guide C](migration-guide.md#c-live-data-is-copied-down-to-staging)), live's mail settings arrive with the data. Take a snapshot on staging first, as the guide says. As a second line of defence, add rules to the map:

| Type | Applies to | Replace with |
|---|---|---|
| Set a fixed value | `cfg:core/smtphosts` | your test mail catcher, for example `mailhog:1025` |
| Set a fixed value | `cfg:core/noreplyaddress` | `noreply@staging.example.com` |

The strongest guard isn't a setting in the database. Put `$CFG->noemailever = true;` in staging's `config.php`, where a database copy can't touch it. Config Keeper can't set that for you.

### Only one plugin's settings

Set the restore mode to "Only settings on the include list" in the settings and put `cfg:auth_oidc/*` under *Always include*. The plan then shows only what that plugin would change.

### Everything below one host

If a plugin keeps a dozen URLs under one host, one replace rule is enough. You don't need a rule per setting.

## Trying a map

Plan with it and read the right-hand column, which already shows the translated values. If a value came out in a way you didn't expect, look at the order of your rules and at whether a pattern is too broad. Nothing is written until you apply.
