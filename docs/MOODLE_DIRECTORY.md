# Listing for the Moodle plugins directory

## Name

Config Keeper: settings backup and restore for migrations

## Short summary

Save Moodle site and plugin settings before a migration, upgrade or staging copy, and put URLs, OAuth 2 login, LTI tools and mail servers back afterwards. You see every change first and can undo it. Moodle 4.5 to 5.3.

## Description

The upgrade worked on staging, so you copied the staging database to production. The site is up. Then the first message arrives: the login button leads to the staging server. The mail server is the test one, and the external tools use test keys. The right values were in the database you have just replaced.

Config Keeper is an admin tool for that day. You save the settings of production before the copy and restore them after it. The other direction works as well: refresh staging with real data, then give staging its own addresses back, so that it does not send mail to real people.

**The move, step by step**

1. Install Config Keeper on both sites. You find it under Site administration > Server > Config Keeper.
2. On production, save a snapshot. Export it to a file with a passphrase and keep this file somewhere else, not in the database and not in moodledata. The copy also replaces the tables of this plugin, so a snapshot that exists only there is lost.
3. Copy the database and upgrade as you always do.
4. On production, import the file and open the plan. It shows the present and the new value of each setting, for example login.staging.example.org and login.example.org. Untick what you do not want.
5. Apply it. Then log in once, open an external tool and send a test mail.

If something looks wrong, roll the restore back. All of this also works on the command line, which you will be glad about if the login is what broke.

**Which settings does it restore?**

Site settings, settings of plugins that keep them in the usual place, OAuth 2 services, and external tools (LTI). By default it only touches values that belong to one site, such as addresses, host names, client ids and passwords. New options that came with the upgrade stay as they are.

How does it know? It guesses from names and values. That is usually right and sometimes not, which is why there is a plan to read. You can add your own patterns, and rules that turn one host name into another.

**What it leaves out**

It does not save config.php, uploaded files such as logos, web service tokens, or settings that a plugin keeps in tables of its own. If two services or tools have the same name, it skips them and tells you.

It does not replace a backup. Make a full one, and practise on a copy of your site before the real move. I have tried OAuth 2 login and LTI 1.1 with test services, but no commercial login service and no LTI 1.3.

**Do you need it at all?**

If a value should never come from the database, set it in config.php; Moodle can do that without a plugin. If you want one site to look like another, the admin presets of Moodle are made for that. Config Keeper is for the many values in between.

**Passwords, access and personal data**

Passwords and keys are encrypted and never shown. They are in the export file only if you set a passphrase; the rest of the file is readable, so keep it inside your team. Only site administrators can open the tool unless you decide otherwise.

The plugin remembers who saved a snapshot or applied a restore. The Privacy API exports this and removes it. Nothing is sent to another server. No other plugin is needed, only the PHP extension openssl.

## Picture

The header drawing of the README, as a still PNG in the ratio 2:1.

## Tags

settings backup, site migration, staging, upgrade, configuration, OAuth 2, LTI, rollback

## Links

- Source code: https://github.com/Fliega/moodle-tool_configkeeper
- Documentation: https://github.com/Fliega/moodle-tool_configkeeper#readme
- Issue tracker: https://github.com/Fliega/moodle-tool_configkeeper/issues
