# Changelog

## 0.1.2 (alpha)

- Works on MySQL and MariaDB. Two column names are reserved words there, so snapshots, rules and the history could not
  be saved. The upgrade renames the columns and keeps existing data. Export files do not change

## 0.1.1 (alpha)
Security fixes. Please update, then look through the snapshots and export files you already have.

- A restore never writes the list of site administrators, the guest account, the default roles or other settings
  that hold ids of users, roles or hosts
- Paths to programs, files and folders show as Locked when `config.php` sets `preventexecpath`
- Passwords of LDAP, external databases, incoming mail and mobile notifications are recognised as secrets, and so is
  every setting with a password field on its admin page. The upgrade encrypts those that are already in snapshots and
  in the history. Export files made with 0.1.0 may contain them in readable form: delete those files, and change the
  passwords if somebody else had access
- What counts as a secret is decided by this system, not only by the imported file
- A value that comes from a secret rule is hidden in the plan and encrypted in the history
- The form for a rule no longer sends the stored secret to the browser
- Rolling back leaves protected and locked settings alone
- Export files with an unreasonable number of key derivation rounds are refused
- Events for exports and imports, and restored settings appear in Moodle's configuration changes report
- The capability to see snapshots is marked with the configuration risk
- The helper that runs the plain tests works on the command line only

## 0.1.0 (alpha)
First public version.

- Snapshots of site settings, plugin settings, OAuth 2 services and external tools (LTI)
- Heuristic flags for environment specific settings and secrets
- Restore plan with per-setting selection, apply, and rollback
- Maps with replace, pattern, fixed value and leave-alone rules, and reverse mode
- JSON export and import, secrets locked with a passphrase
- Command line tool, optional nightly automatic snapshot, privacy provider
