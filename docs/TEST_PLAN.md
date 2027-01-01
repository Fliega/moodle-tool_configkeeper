# Test plan

Tester: ______  Date: ______  Version: ______  Browser: ______  Site: ______

Tick the boxes in your own copy. "Auto" names the automatic test that covers the case as well.

## Setup

- Moodle 4.5 to 5.3 with PostgreSQL or MariaDB. Debugging level DEVELOPER, as the script below needs it.
- **Never on a production system.** The cases write settings. Make a copy of the database first and restore it afterwards.
- Everything as a site administrator, unless a case says something else.
- Two sites are best. With one, the script plays both: it writes the values of the staging system, and with `--live` those of
  the live system.

From the Moodle root (in Moodle 5.1 and later, the path starts with `public/admin`):

```bash
cd admin/tool/configkeeper
php tests/real/seed.php                      # values of staging
php cli/keeper.php capture --name=Staging --environment=staging
php tests/real/seed.php --live               # the same settings, now with the values of live
```

`--settings=20000` makes a large site, `--remove` deletes everything again.

## Test data

| What | Name | For |
|---|---|---|
| Settings | 3000 of the made-up plugin `local_keepertest`, every tenth with an address | size, scope |
| Special values | `serviceurl`, `servicesecret`, `serialised`, `json`, `html`, `unicode`, `long` (47,000 letters), `zero`, `empty`, `lines` | each kind of value |
| OAuth 2 services | "Campus login", "Files / archive" with three endpoints each | names with a slash |
| External tools | "Library & media", "Video "studio"" | names with quotes |
| Map | "Staging & live": replaces the host, sets `servicesecret` to a secret, leaves `contact` alone | maps |
| Hosts | `staging.example.com`, `www.example.com` | move |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite tool_configkeeper_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_second_rollback admin/tool/configkeeper/tests/run_manager_test.php` | OK |
| Without Moodle | `php dev/run_pure_tests.php` in the folder of the plugin | 0 failed; files that need a database are skipped |
| Code | `moodle-plugin-ci phpcs --max-warnings 0`, also `phplint`, `phpmd`, `phpdoc`, `validate`, `savepoints`, `mustache`, `grunt` | no error, no warning |

| Pages and command line | `vendor/bin/behat --tags=@tool_configkeeper`, or one file of `tests/behat` | all scenarios passed |

`long_work.feature` covers TP-48 in part, TP-63 and TP-68. `restore.feature` covers TP-02 to TP-05, TP-22 and TP-24 in part. `maps_and_files.feature` covers TP-08, TP-09, TP-10, TP-31, TP-34,
TP-53, TP-55 and TP-60.

## Short round

- [ ] TP-01 *Site administration > Server > Config Keeper* opens. Save a snapshot with the note `only <5 users online`.
- [ ] TP-02 Open the snapshot, show *Secrets*. Every value is dots. Search the source of the page for `live-key-7`: nothing.
- [ ] TP-03 *Plan restore* for "Staging" with "Everything that is not on a never-touch list". About 327 changes, nothing written.
- [ ] TP-04 Tick only `contact` and `unicode`, apply. Two settings written, and `serviceurl` still has the host `www`.
- [ ] TP-05 *Roll this run back*. Two settings put back.
- [ ] TP-06 Plan again with the map "Staging & live". Eight changes. `servicesecret` is dots, `contact` is *Left alone*.
- [ ] TP-07 Download an export file with a passphrase. It contains neither `staging-key-3` nor the passphrase.
- [ ] TP-08 Import it with a wrong passphrase: refused. With the right one: a new snapshot with the same number of settings.
- [ ] TP-09 `php cli/keeper.php plan` prints the plan, "Nothing was changed", and ends with exit code 0.
- [ ] TP-10 As a manager without extra rights, open the address of Config Keeper. Refused.
- [ ] TP-11 Open a plan on Moodle 4.5 at 390 and 1366 pixels. The boxes for map and mode stand below their labels,
  and *Never touched* is white on black.

## Restore and rollback

- [ ] TP-20 Apply the whole snapshot without a map. All kinds of values from the table are the same as before the move, letter
  by letter, including the line breaks in `lines`. (Auto: `migration_workflow_test`)
- [ ] TP-21 Roll it back. Every value of live is back.
- [ ] TP-22 Apply, then change `zero` by hand, then roll back. All others are put back, `zero` is *Left alone*, and the run is
  *Partly rolled back*.
- [ ] TP-23 Roll the same run back again. It is still *Partly rolled back*. Give `zero` the value that the restore had written,
  and try once more: now it is put back and the run is *Rolled back*. (Auto:
  `run_manager_test::test_second_rollback_tries_again_what_was_left_alone`)
- [ ] TP-24 Untick everything and apply. Nothing is written.
- [ ] TP-25 Double click on *Apply*. The settings are written once. The second run, if there is one, has 0 settings.
- [ ] TP-26 Set `$CFG->smtphosts` and a value in `$CFG->forced_plugin_settings` in `config.php`. The plan shows both as
  *Locked*.
- [ ] TP-27 `php tests/real/seed.php --remove`, then plan. The settings of the plugin that is gone are *Gone*. Applying does not
  create them.
- [ ] TP-28 After an update of Moodle or of a plugin, a plan with everything does not offer `core/version`,
  `core/allcomponenthash`, `core/themerev` or `theme_boost/themerev`. (Auto: `policy_test`)
- [ ] TP-29 Start to apply 300 changes and stop the web server while the page is loading. *History* has the run with the settings that
  were written. Roll it back: all have their old values. (Auto: `interrupted_restore_test`)
- [ ] TP-38 Two administrators press *Apply* for different snapshots at the same moment. One run after the other, or "Another restore or
  rollback is running" for the second. No setting has a value that is in neither snapshot. (Auto: `interrupted_restore_test`)
- [ ] TP-68 Open a plan. In another browser, change `smtphosts` by hand. Apply: `smtphosts` keeps the new value and is *Failed* with the
  reason, the others are written.

## Maps

- [ ] TP-37 *Delete this map*, then *Cancel*: the map is still there. Then *Continue*: it is gone. (Auto: `maps_and_files.feature`)
- [ ] TP-30 A map with the name `A & <b>B</b>` and the description `p<0.05`. The description is kept in full. (Auto:
  `text_form_test`)
- [ ] TP-31 Rule *Replace by pattern* with `([`. Refused, with an example of a right one.
- [ ] TP-32 *Replace text* and *Replace by pattern* with `~staging\.example\.com~` on `serialised`. PHP can still read the value
  after both. (Auto: `translator_test`)
- [ ] TP-33 *Replace text* on `json`. The address with `\/` is replaced as well.
- [ ] TP-34 Edit a rule with a secret. The field is empty, saving keeps the value. (Auto: `rule_form_test`)
- [ ] TP-35 Apply the map backwards. Only *Replace text* works in that direction.
- [ ] TP-36 Open a plan with a map, delete the map in another tab, then press *Apply*. An error, nothing is written. (Auto:
  `run_manager_test::test_a_map_that_is_gone_is_an_error`)
- [ ] TP-67 Snapshots and a map at 1100 pixels: there is room above *Snapshots* and above *Add rule*, and "Environment" stays in one line.
- [ ] TP-39 Two administrators edit the same rule. One deletes it, the other saves: the rule is there with the text of the second. (Auto:
  `interrupted_restore_test`)
- [ ] TP-47 Export "Staging" with the map "Staging & live" and without a passphrase, import the file and plan with the new map.
  `servicesecret` is *Secret missing*. After applying, it has the value of before. (Auto: `secrets_test`)

## Services and tools

- [ ] TP-40 Restore both OAuth 2 services. Address, client id, secret and all endpoints are changed. (Auto: `adapters_test`)
- [ ] TP-41 Restore the external tools. The address and settings are changed, and in the table `lti_types` the column `tooldomain`
  has the new domain. An activity that has only the address of the tool finds it. (Auto: `adapters_test`)
- [ ] TP-42 Give two tools the same name and save a snapshot on the command line. Both are left out with a warning.
- [ ] TP-43 Uninstall the activity *External tool*. Snapshots and plans still work. (Auto: `adapters_test`)
- [ ] TP-48 Give the service "Campus login" a second endpoint `userinfo_endpoint` and save a snapshot in the browser. The snapshot is
  saved, and a message names the endpoint that was left out. (Auto: `sources_test`)
- [ ] TP-49 On MariaDB, two tools "Médiathèque" and "mediatheque": the snapshot is saved with the first one and a message. On
  PostgreSQL, both are in it. (Auto: `sources_test`)

- [ ] TP-44 A login through an OAuth 2 service with a test provider that checks client id and secret. Save a snapshot, change the
  service to a second provider, log in there. Restore: the login goes to the first provider again. Roll back: to the second.
- [ ] TP-45 The same with an external tool (LTI 1.1) that checks the signature. The plan lists address, `resourcekey` and
  `password`. The activity must not have an own key, as this one comes before the key of the tool.
- [ ] TP-46 Fill in host, name, user and password in *External database* (enrolment), save a snapshot, change all four, plan with
  *Environment specific settings only*. All four will change. (Auto: `detector_test`)

## Command line

- [ ] TP-50 In your home folder, export with `--file=live.json`. The file is there, only you may read it, and there is none in
  `admin/tool/configkeeper/cli`. (Auto: `snapshot_file_test`)
- [ ] TP-51 Export to a folder that does not exist. "The file could not be written", exit code 1.
- [ ] TP-52 `plan --id=999`, `plan --map=99`, `plan --map=nope`, `plan --mode=foo`, `rollback --run=77`. Each ends with a message
  and exit code 1.
- [ ] TP-53 `apply` without `--yes` writes nothing.
- [ ] TP-54 Import a JSON file from another program and an empty file. "This is not a Config Keeper export file."
- [ ] TP-55 Import without the passphrase. A warning; the plan shows the secrets as missing and does not write them.
- [ ] TP-56 Open an export file in an editor and write a word instead of a list for `rules`, then for `secrets`. Import it each time: a
  message, no new snapshot and no new map. (Auto: `sources_test`)
- [ ] TP-57 Set the variable for `--passphrase-env` to `0`. The export is locked with it, and the import opens it.

## Rights and requests

- [ ] TP-60 A role with only `moodle/site:config` and `tool/configkeeper:view`: sees snapshots, maps and history. No forms, no
  *Plan restore*, no *Delete*.
- [ ] TP-61 The same person sends the requests for delete, export, apply and roll back by hand. Refused, nothing changes.
- [ ] TP-62 Send delete, apply and roll back as an administrator without `sesskey`. Refused.
- [ ] TP-63 The session ends while a plan is open. *Apply* leads to the login page, nothing is written. After the login, the
  same plan with the same map is open. The same with the form of a rule and with the download of a file.
- [ ] TP-64 Export the personal data of the person who saved snapshots, then erase it. The snapshots stay without the person.
  (Auto: `privacy_provider_test`)
- [ ] TP-69 Put `https://solr:tulip77@solr.example.com` into a setting called `connection`, and a private key into another one. Look for
  `tulip77` and the key in the source of the pages for snapshot, plan and run, in a file without passphrase and in *Config changes*:
  nothing. (Auto: `secrets_test`)
- [ ] TP-70 Save a snapshot of these two settings with version 1.0.1, restore it, then update the plugin. In the tables
  `tool_configkeeper_item` and `tool_configkeeper_change` neither `tulip77` nor the text of the key is readable any more, and a
  rollback still puts the old values back. (Auto: `snapshot_manager_test`)

- [ ] TP-65 Set `max_input_vars` to 20 for PHP and apply a plan with 30 changes. All 30 are written.
- [ ] TP-66 Set `memory_limit` to 128M. Save a snapshot and open a plan with everything on a site with many plugins. No error page.

## Real test

**A site moves to another address.**

1. Put the old address into the footer (*Additional HTML*) and into a setting with a serialised value.
2. Save a snapshot, export it, and keep a copy of the database.
3. Change `$CFG->wwwroot` in `config.php` to the new address.
4. Make a map that replaces the old host by the new one. Plan: only these settings change. Apply.
5. The start page opens, the footer has the new address, and PHP can read the serialised value.
6. A second plan with the same map shows no changes.
7. Roll back and put `config.php` back.

**Staging over live.** The three commands of the setup, then TP-20, TP-21 and TP-06. Compare the tables `config`,
`config_plugins`, `oauth2_issuer`, `oauth2_endpoint`, `lti_types` and `lti_types_config` before and after. After the
rollback they are the same.

**Size.** The same with `--settings=20000`.

| Measured, version 0.1.5, 26 December 2026 | 6,300 settings | 23,300 settings | Limit |
|---|---|---|---|
| Save a snapshot | 1.8 s | 1.1 s | 30 s |
| Export with passphrase | 1.3 s, 1.2 MB | 1.5 s, 4.3 MB | 30 s |
| Import | 1.3 s | 1.6 s | 30 s |
| Plan with everything, page | 1.3 s | 4.0 s | 20 s |
| Apply 327 changes | 1.9 s | | 30 s |
| Roll them back | 0.3 s | | 30 s |
| Memory for plan and apply | 94 MB | 140 MB | |

Moodle 5.3.2 with 40 additional plugins, PHP 8.3, PostgreSQL 18, everything on one computer. The time of a snapshot depends
mostly on whether the caches are filled.

## Tracing a bug

- *History* shows every value before and after, and the reason for each setting that failed or was left alone.
- `php cli/keeper.php plan --all --mode=all` lists every setting with its status.
- The reports of Moodle: *Config changes* has every setting that was written, *Logs* the events of the plugin.
- Tables: `tool_configkeeper_snap`, `_item` (settings of a snapshot), `_map`, `_rule`, `_run`, `_change`.
- A setting that is missing in the plan as a change: is it *Out of scope*? Try the mode with everything.
- A value that has no effect after a restore: purge the caches, then save the page of this setting once.
- A report needs: version, Moodle version, database, the key of the setting, its kind of value and the rule. Never send an export
  file: it contains names of hosts and accounts.
