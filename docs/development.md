# Development

## Layout

```
classes/local     the logic: keys, detector, policy, translator, planner, file format, managers
classes/adapter   one adapter per place settings live (config, OAuth 2, LTI)
classes/form      Moodle forms
classes/output    small display helpers
classes/event     the events
classes/task      the optional nightly snapshot
classes/privacy   privacy provider
cli/keeper.php    command line tool
db/               tables, capabilities, tasks
tests/            PHPUnit tests, tests/fixtures/array_target.php
dev/              helper scripts, not part of the plugin
```

Logic that needs no database belongs in `classes/local` and gets a plain test. `planner` and `translator` contain most
of the logic and use no database. The database code (adapters, managers) is kept small.

## Tests

Plain PHP tests run against stand-ins, with no Moodle needed:

```bash
php dev/run_pure_tests.php
```

The tests that touch the database extend `advanced_testcase` and run inside a Moodle checkout:

```bash
vendor/bin/phpunit --testsuite tool_configkeeper_testsuite
```

`tests/migration_workflow_test.php` runs a complete migration in memory: save on live, copy staging over it, import the
file, restore, plan again. It is a good starting point for reading the code.

## CI

`.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/) on Moodle 4.5 to 5.3
(PostgreSQL and MariaDB): phplint, phpcs with no warnings allowed, phpdoc, validate, savepoints, mustache, grunt and
phpunit. phpmd runs as an advisory check. `dev` is excluded from the code checks.

## Status of the checks

- **Covered by automated checks:** the plain PHP tests, the database tests (snapshots, apply and rollback, adapters,
  privacy) and the code checks listed above.
- **Not covered by automated tests:** the web pages and the command line tool.

## Unverified parts

The following parts have not been verified on a real installation and should be checked first.

1. **OAuth 2 and LTI adapters** write straight to `oauth2_issuer`, `oauth2_endpoint`, `lti_types` and
   `lti_types_config`. The database test inserts its own records into these tables. The adapters have not been verified
   with real services and tools.
2. **Locked settings** are detected through `$CFG->config_php_settings` (site settings) and
   `$CFG->forced_plugin_settings` (plugins). It has not been verified that the first is always populated as the code
   assumes.
3. **`set_config` and caches.** Writing through `set_config` skips admin setting callbacks. A cache purge covers most of
   it. A plugin with an important callback may need a manual save.
4. **Encryption.** Secrets in the database use `\core\encryption`. It must have a working key on every system that opens
   them.
5. **The 5.1 directory layout.** The CLI script finds `config.php` four levels up. In 5.1 and later, with the `public/`
   directory, this has not been verified.
6. **Admin menu.** The pages are registered under *Server*. Check the breadcrumb in each Moodle version.

Reports from real installations, positive or negative, are welcome.

## Adding an adapter

An adapter implements `adapter\adapter`: an id, `collect()` that yields `key => value`, `get`, `set` and `is_locked`.
Register it in `live_target`'s constructor list. Keys are `id:scope/field` and must not contain database ids. Name
matching must be unambiguous: skip and warn on duplicates as the OAuth 2 adapter does.

## Language strings

Edit `dev/gen_lang.py` and run it. It sorts the strings and writes `lang/en/tool_configkeeper.php`.

## Licence header

PHP files contain `//HEADER` until `python3 build_headers.py` replaces it with the Moodle licence block. Run it after
adding files.
