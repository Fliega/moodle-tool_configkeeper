# Listing for the Moodle Marketplace

## Name

Config Keeper: settings backup and restore for migrations

## Short summary

Save Moodle site and plugin settings before a migration, upgrade or staging copy, and put URLs, OAuth 2 login, LTI tools and mail servers back afterwards. You see every change first and can undo it. Moodle 4.5 to 5.3.

## Description

`Admin tool [admin/tool/configkeeper]`

After copying a database, the login button leads to the staging server. Config Keeper saves the settings of your site before a move and puts them back afterwards. It is an admin tool and needs no other plugin.

**Highlights**

- **Snapshot**: site settings, plugin settings, OAuth 2 logins and external tools (LTI)
- **What belongs to this site**: it finds addresses, host names, client ids and passwords by itself
- **A plan to read**: old and new value side by side; untick what you do not want
- **Undo**: roll the restore back if something looks wrong
- **Export**: take the settings along as a file. Passwords go in only with a passphrase
- **Both directions**: staging to production, or real data to staging without mails to real people
- **Command line**: helps if the login is what broke
- **Own rules**: turn one host name into another, or leave out a setting

*Limits: Does not save config.php, uploaded files or web service tokens, and does not replace a backup. LTI 1.3 and commercial login services are not yet tried.*

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Config Keeper. Staging went live. Its settings should not. A restore plan replaces three staging addresses with those of production.
2. Start page of Config Keeper with a form to save a snapshot of this site and one to import an export file. The list below holds two snapshots, one from staging and one from production.
3. Contents of a saved snapshot, searched for the university login. Addresses and the client id are readable, the client secret is hidden. Below is the export to a file with a passphrase.
4. Restore plan with nine settings that will change. Each row shows the present staging address and the production address after the restore, with a box to leave it out.
5. Result of a restore. The table lists the nine settings with the value before and after, all of them written, and a button above rolls the whole run back.
6. Rules for moving settings from staging to production: two replace host names, two set a fixed value such as the mail server, and one leaves a setting alone.

## Tags

settings backup, site migration, staging, upgrade, configuration, OAuth 2, LTI, rollback

## Links

- Source code: https://github.com/Fliega/moodle-tool_configkeeper
- Documentation: https://github.com/Fliega/moodle-tool_configkeeper#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_configkeeper/issues
