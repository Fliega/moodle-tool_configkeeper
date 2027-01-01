# Changelog

## 1.0.3 (2027-01-01)

- The stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.2 (2027-01-01)

- A map that came with a file without passphrase, or whose secrets cannot be opened any more, no longer overwrites the password of this
  system with nothing. The plan shows such a setting as *Secret missing*
- Private keys, and addresses with a password such as `https://user:password@host`, are secrets whatever the setting is called: hidden
  on every page and left out of files without a passphrase. The update encrypts those that are stored in older snapshots and in
  the history
- A plan also hides a password that only the present value has, not the one in the snapshot
- A restore that was stopped half way can be rolled back. The history notes every setting before it is written
- *Apply* writes only what the plan has shown. A setting or map that somebody else changed in the meantime is left alone and named
- Two administrators cannot restore or roll back at the same moment
- After a long break and a new login, the pages of a rule, a plan, a run and a snapshot open again. An error about a missing
  parameter appeared before
- A snapshot could not be saved when an OAuth 2 service had two endpoints, or an external tool two settings, with the same name, and on
  MySQL and MariaDB also when two names differ only in case or accents. They are left out, and the page says which ones
- A rollback no longer reports a setting as changed when it has its old value already
- A value that the system stores in another form is put back. It stayed before, and the rollback did not know about it
- A long text that contains the address of the site, such as a footer, counts as environment specific
- Names of snapshots and maps can contain `<`, as in "Load <200"
- A file with errors made by hand is refused with a message, and so is a rule with a pattern that does not work
- A rule that somebody else has deleted while it was edited is saved as a new one. Before, the page said "Saved", but it was not there

## 1.0.1 (2026-12-31)

- The heading *Snapshots* and the buttons below a map no longer touch what is above them
- Headings of tables are not broken in the middle of a word

## 1.0.0 (2026-12-27)

First stable version.

- A restore of *environment specific settings only* now includes what belongs to a secret: the key of an external tool, the user name
  and name of an external database, the account for LDAP, the public half of a pair of keys. Before, a restore wrote the password of this
  system but left the user name of the other one, so that the login or the tool did not work. This also applies to snapshots that you
  have already saved or exported
- Snapshots, plans and restores in the browser and by the nightly task raise the memory limit of PHP, as the command line tool did.
  On sites with many plugins they could end with an error at the usual limit of 128 MB
- *Delete this map* asks before it deletes
- The address of the token service of an OAuth 2 service is shown in plans. It was hidden like a secret
- Screen readers name the boxes of a plan and the search field of a snapshot
- Tried with a login through an OAuth 2 service and with the launch of an external tool, before and after a restore and after its rollback
- Automatic tests for the pages and the command line tool

## 0.1.5 (alpha) (2026-12-26)

Please check the folder `admin/tool/configkeeper/cli` on your server after the update. If it contains anything but `keeper.php`,
it is an export file from an earlier version: move it to a safe place or delete it.

- Security: an export on the command line with a relative path (`--file=live.json`) was saved in the folder of the script, where the web
  server could give it to anyone who guessed the name. It is now saved in the folder where the command was given. Values
  recognised as secrets are not readable in such a file, but host names and account names are
- An export that cannot be written ends with an error. It said "Wrote" before, although there was no file
- A plan or restore with a map or snapshot that does not exist is refused. It ran without the map before, so that addresses of the
  other system could be written
- *Replace by pattern* keeps PHP-serialised values readable. Settings changed by such a rule may have become unusable: roll the
  run back, or apply it again after the update
- Rolling back a second time tries again what was left alone the first time. It called the run "Rolled back" without doing anything
  before. The upgrade corrects the status of such runs
- The restore of an external tool also moves the domain by which Moodle finds the tool. The upgrade corrects tools that were
  restored earlier
- Snapshots work on sites where the activity *External tool* was uninstalled
- The hash of all plugins and the revision of each theme are never restored, like the other values that Moodle calculates
- Notes and descriptions with a less-than sign are stored in full
- The command line tool can handle more than 20,000 settings
- On Moodle 4.5 the states *Will change*, *Matches* and *Never touched* in a plan have white text. It was black on a dark colour.
  The boxes for map and mode stand below their labels

## 0.1.4 (alpha)

- The plugin has its own icon

## 0.1.3 (alpha)

- A long name for this system in the settings, or a service with a very long name, no longer stops every snapshot,
  the nightly one included. Labels are cut to what fits, and settings that cannot be stored are left out with a warning
- Forms say when a name or pattern is too long, and files with content that cannot be stored are refused with a message
- The export of personal data holds every snapshot and every restore of a person. Those with the same name were left
  out except for one
- Long values break inside of their column, so that the status of a restore stays on the screen, and the grey labels of
  a restore plan are readable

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
