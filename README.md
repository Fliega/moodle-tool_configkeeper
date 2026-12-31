<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Config Keeper. Staging went live. Its settings should not. A restore plan replaces three staging addresses with those of production."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-tool_configkeeper/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/migration-guide.md"><img src="docs/images/button-guide.svg" width="162" alt="Migration guide"></a>
<a href="docs/what-is-covered.md#not-covered"><img src="docs/images/button-gaps.svg" width="152" alt="What it misses"></a>
</p>

<table>
<tr>
<td width="33%" valign="top"><b>1. Save</b><br>Before the move, take a snapshot on production and export it to a file.</td>
<td width="33%" valign="top"><b>2. Move</b><br>Copy the database, deploy, upgrade. Do it the way you always do.</td>
<td width="33%" valign="top"><b>3. Restore</b><br>Import the file, read the plan, apply it. You can roll it back.</td>
</tr>
</table>

> [!WARNING]
> Keep the export file away from the database and `moodledata`. The move replaces this plugin's tables too, so a snapshot
> that exists only in the database is gone afterwards. Try a restore on a copy of your site first.

<details>
<summary><b>The whole move in a terminal</b></summary>

<br>

```console
live$ keeper.php capture --name="Before move" --environment=live
live$ keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS

      ... copy the database, deploy the code, run the upgrade ...

live$ keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
live$ keeper.php plan
change     cfg:auth_oidc/endpoint
            https://login.staging.example.org
         -> https://login.example.org
change     cfg:core/smtphosts
            mail.staging.example.org
         -> mail.example.org

change 2, same 41, outofscope 2073
Nothing was changed. Use apply to write these changes.

live$ keeper.php apply --yes
```

A shortened example. The script is `admin/tool/configkeeper/cli/keeper.php`. The same steps are in the browser, under
*Site administration > Server > Config Keeper*.

</details>

<details>
<summary><b>What it misses</b>: <code>config.php</code>, uploaded files, and settings in a plugin's own tables</summary>

<br>

Read [the full list](docs/what-is-covered.md#not-covered) before the move. Also, which settings belong to one environment
and which are secrets is guessed from names and values. Check the plan, and add your own patterns where the guess is wrong.

</details>

<details>
<summary><b>What happens to passwords and keys</b></summary>

<br>

Without a passphrase they are left out of the export. With one they are encrypted with AES-256-GCM. The rest of the file is
readable text, so treat it as internal. More in [security](docs/security.md).

</details>

<details>
<summary><b>When you do not need it</b></summary>

<br>

If a value should never come from the database, set it in `config.php` with `$CFG->forced_plugin_settings`. That is better
wherever it is possible. To give one site the configuration of another, use the admin presets of Moodle.

</details>

### Install

Moodle 4.5 to 5.3, PHP with `openssl`. Install the [ZIP](https://github.com/Fliega/moodle-tool_configkeeper/releases) on
**every** system involved. Only site administrators can use it by default.

| Moving this week | Host names differ | Strange message |
|---|---|---|
| [Migration guide](docs/migration-guide.md) | [Maps and rules](docs/maps-and-rules.md) | [Troubleshooting](docs/troubleshooting.md) |

## Quality

<details>
<summary>122 unit tests, and restores of up to 2,027 settings at once. Not tried with commercial login services or LTI 1.3.</summary>

<br>

| What | How much (version 1.0.1; the rows marked * were measured with 1.0.0) |
|---|---|
| Unit tests | 122 tests with 373 checks, Moodle 5.3 (PostgreSQL, MariaDB) and 4.5 (PostgreSQL) |
| Browser tests | 10 scenarios with 162 steps in Firefox on Moodle 5.3, with accessibility checks; in Chrome with version 1.0.0 |
| Load (measured with 0.1.5) | snapshot, plan, export and import with 23,300 settings; 2,027 settings restored at once |
| Services * | OAuth 2 login and LTI 1.1 launch after a restore, and again after its rollback |

Not tested: commercial login services, LTI 1.3, browsers other than Chrome. The [test plan](docs/TEST_PLAN.md) has every
case, so you can repeat them on your own system.

</details>

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security problem](SECURITY.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
