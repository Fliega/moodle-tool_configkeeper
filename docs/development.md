# Development

## Layout

```
classes/local     the logic: keys, detector, policy, translator, planner, file format, managers
classes/adapter   one adapter per place settings live (config, OAuth 2, LTI)
classes/form      Moodle forms
classes/output    small display helpers
classes/event     the three events
classes/task      the optional nightly snapshot
classes/privacy   privacy provider
cli/keeper.php    command line tool
db/               tables, capabilities, tasks
tests/            PHPUnit tests, tests/fixtures/array_target.php
dev/              helper scripts, not part of the plugin
```

The rule of thumb: logic that needs no database goes in `classes/local` and gets a plain test. `planner` and `translator` are pure and carry most of the weight. Database code (adapters, managers) is thin.

## Tests

Plain PHP tests run against stand-ins, with no Moodle needed:

```bash
php dev/run_pure_tests.php
```

The tests that touch the database extend `advanced_testcase` and run inside a Moodle checkout:

```bash
vendor/bin/phpunit --testsuite tool_configkeeper_testsuite
```

`tests/migration_workflow_test.php` plays the whole story through in memory: save on live, copy staging over it, import the file, restore, plan again. It's the test to read first.

## CI

`.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5, 5.0 and 5.1 (PostgreSQL and MariaDB): phplint, phpcs with no warnings allowed, phpdoc, validate, savepoints, mustache, phpunit. `dev` is excluded from the code checks.

## Status of the checks

- **Run here:** PHP syntax check on every file, the 63 plain-PHP tests, XML validity of `install.xml`, language string audit, line length.
- **Never run:** the database tests, phpcs, phpdoc, the CI workflow, the web pages, the CLI against a real Moodle. Expect findings on the first CI run.

## Soft spots to check first

1. **OAuth 2 and LTI adapters** write straight to `oauth2_issuer`, `oauth2_endpoint`, `lti_types` and `lti_types_config`. The column names come from memory of the core schema and the test inserts them directly, so the test itself is a likely first failure.
2. **Locked settings** are detected through `$CFG->config_php_settings` (site settings) and `$CFG->forced_plugin_settings` (plugins). Check that the first is populated the way the code assumes.
3. **`set_config` and caches.** Writing through `set_config` skips admin setting callbacks. A cache purge covers most of it. A plugin with an important callback may need a manual save.
4. **Encryption.** Secrets in the database use `\core\encryption`. It must have a working key on every system that opens them.
5. **The 5.1 directory layout.** The CLI script finds `config.php` four levels up. In 5.1, with the `public/` directory, confirm that this still resolves.
6. **Admin menu.** The pages are registered under *Server*. Check the breadcrumb in each Moodle version.

Reports from a real install, positive or negative, are the most useful contribution right now.

## Adding an adapter

An adapter implements `adapter\adapter`: an id, `collect()` that yields `key => value`, `get`, `set` and `is_locked`. Register it in `live_target`'s constructor list. Keys are `id:scope/field` and must not contain database ids. Name matching must be unambiguous: skip and warn on duplicates as the OAuth 2 adapter does.

## Language strings

Edit `dev/gen_lang.py` and run it. It sorts the strings and writes `lang/en/tool_configkeeper.php`.

## Licence header

PHP files contain `//HEADER` until `python3 build_headers.py` replaces it with the Moodle licence block. Run it after adding files.
