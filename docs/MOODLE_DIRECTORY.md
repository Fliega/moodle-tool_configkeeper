# Listing for the Moodle plugins directory

## Name

Config Keeper: settings backup and restore for migrations

## Short summary

Back up Moodle site and plugin settings before an upgrade, migration or staging copy, then restore URLs, OAuth 2 services, LTI tools and mail settings from a checked plan with rollback. Moodle 4.5 to 5.3, alpha.

## Description

You test an upgrade on a staging site and then copy its database to production. The site starts, but single sign-on points to the staging address, the LTI tools use the wrong keys and mail goes to the test server. Now somebody has to find the correct values and enter them again, plugin by plugin.

Config Keeper saves these settings before the copy and puts them back afterwards. It works in the other direction too: after you refresh staging with production data, staging gets its own addresses and mail server back.

### What a snapshot contains

- Site settings and the settings of all plugins that store them in the standard Moodle way
- OAuth 2 services with address, client id, client secret and endpoints
- External tools (LTI) with their configuration

The plugin marks settings that belong to one environment, such as addresses, host names, client ids and passwords. You can add patterns of your own for settings to include, to leave alone or to treat as secret.

### Check first, then restore

Before anything is written, a plan lists each setting with its current and its new value. Rows you do not want can be deselected. By default, only environment specific settings are restored, so new options that came with an upgrade stay as they are.

Maps translate values on the way, for example the host name of staging to the host name of production. Values fixed in config.php are shown as locked. Every restore is kept in the history and can be rolled back.

### Moving staging to production

1. Install the plugin on both systems. The pages are under Site administration > Server > Config Keeper.
2. On production, save a snapshot and export it as a file with a passphrase.
3. Store this file outside the database and the data directory. The copy replaces the tables of this plugin as well, including its snapshots.
4. Copy the database and run the upgrade as usual.
5. On production, import the file, open the plan and check each row.
6. Apply the plan, then test the login, an external tool and an email.

All steps are also available on the command line, which helps when the web interface cannot be reached after the move. A nightly snapshot can be switched on as a scheduled task.

### Secrets and access

Values recognised as secrets are encrypted in the database and never displayed. An export file contains them only if you enter a passphrase. The rest of the file, for example host names and client ids, is readable, so treat it as internal.

Only site administrators can use the plugin. Three capabilities separate viewing, saving snapshots and applying a restore, but no role has them by default, and the pages also require the right to change the site configuration.

### Personal data

The plugin stores the user id of the person who saved a snapshot or applied a restore. This is covered by the Moodle Privacy API: it can be exported, and on deletion the reference to the person is removed. Settings can contain personal data too, such as the address of a support contact. Nothing is sent to another server. An export file leaves the site only when you download it.

### Before you rely on it

This is an alpha release. Make a full backup and practise on a copy of your site.

- The web pages and the command line tool have no automated tests yet.
- Restoring OAuth 2 services and external tools has not been verified with real services.
- Environment settings and secrets are recognised by name and value. This can be wrong, so read the plan.
- Files such as logos, web service tokens and settings that plugins keep in their own tables are not covered.
- Two services or tools with the same name are skipped, with a warning.
- The PHP extension openssl is required.

## Tags

settings backup, site migration, staging, upgrade, configuration, OAuth 2, LTI, rollback

## Links

- Source code: https://github.com/Fliega/moodle-tool_configkeeper
- Documentation: https://github.com/Fliega/moodle-tool_configkeeper#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_configkeeper/issues
