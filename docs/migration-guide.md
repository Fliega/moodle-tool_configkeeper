# Migration guide

This guide describes five scenarios. In all of them, **the snapshot is taken on the system whose values you want to
keep.**

Commands assume you are in the Moodle root. In Moodle 5.1 and later, the path starts with `public/admin`. The web
interface offers the same steps with the same names. Set a passphrase in your shell once, and keep it out of the
history:

```bash
read -s KEEPER_PASS && export KEEPER_PASS
```

---

## A. Staging becomes live (database is copied)

This is the main case. Staging was upgraded and tested. Its database and code replace live.

**Before the move, on live**

1. Save a snapshot.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php capture --name="Live before move" --environment=live
   ```
2. Export it with a passphrase. If addresses differ between staging and live and you want the rules to travel with the
   file, add `--map="Staging to live"` (see [maps](maps-and-rules.md)).
   ```bash
   php admin/tool/configkeeper/cli/keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS
   ```
3. Copy the file somewhere that is **not** part of the database copy and not in `moodledata` if you copy that too.
4. Make sure Config Keeper is installed in the code you are about to deploy. This is the case if it is installed on
   staging.

**The move**

5. Follow the existing process: maintenance mode, copy the database, deploy the code, copy `moodledata`, run the
   upgrade.

**After the move, on live**

6. Import the file.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
   ```
   You see a new snapshot. If the file carried a map, the output also says which map number was created. Use it below
   with `--map=`.
7. Plan.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php plan                # no map
   php admin/tool/configkeeper/cli/keeper.php plan --map=3        # with the map from the file
   ```
   Check the plan. Expected are rows like `cfg:auth_oidc/endpoint` going from `staging...` to `live...`. Clarify every
   row that is unexpected. In the web interface this is the plan page, where you can untick individual rows.
8. Check the other groups on the plan page: *Locked* (fixed in `config.php`, so no database write would help), *Gone*
   (the setting does not exist any more), *Secret missing* (the file had no passphrase, supply them with a "fixed value"
   rule).
9. Apply.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php apply --yes         # add --map=3 if you planned with it
   ```
10. Plan once more. It should say there is nothing left to change. If it does not, look at what remains.
11. Test the connections to other systems: log in with SSO, open an LTI tool, send a test e-mail.
12. If something is wrong, roll the run back: `php admin/tool/configkeeper/cli/keeper.php rollback --run=<id>`.

The export file is necessary because step 5 replaces the tables of the plugin with those of staging. The snapshot saved
in step 1 is then no longer in the live database.

---

## B. Live is upgraded in place

In this scenario nothing is copied. The upgrade runs on live.

Upgrades rarely overwrite settings, so most of the time there is nothing to restore. The snapshot is still useful as a
record of the settings before the upgrade, and a plan afterwards shows whether environment specific settings have
changed.

1. Capture before the upgrade. The snapshot stays in the database this time, so an export file is optional.
2. Upgrade.
3. Plan from that snapshot. Expect "nothing to change" or a short list. Apply if it is what you intended.

If you turn on the nightly task (*Site administration, Server, Scheduled tasks, Save an automatic snapshot*) a recent
snapshot is always available.

---

## C. Live data is copied down to staging

Staging is refreshed from live, so that tests use realistic data. Afterwards staging has the addresses of live and would
send e-mail through the SMTP server of live. To avoid this, take the snapshot on **staging**, before the refresh.

1. On staging, capture and export.
2. Refresh staging from live.
3. On staging, import, plan, apply.

Staging then has its own addresses, OAuth clients and mail settings again, together with the data of live.

**Without a snapshot of staging**, use a map instead. Take a snapshot on live, add a map with the opposite rules, for
example `www.example.com` to `staging.example.com`, then import the live file on staging and apply it with the map. The
addresses are translated on the way. Rules can also be applied backwards with the *Apply the map backwards* checkbox
(`--reverse` on the command line), which swaps every "replace text" rule. It ignores pattern and fixed-value rules,
since those cannot be reversed.

Always test this on staging first. A restore with a wrong map can be rolled back, but e-mail sent to real people cannot
be recalled.

---

## D. A chain: test, staging, live

Take a snapshot on each system and export the three files. Keep them with the system name in the file name. The settings
of every system can then be restored after a copy from any other:

| Moving | Snapshot taken on | Applied on |
|---|---|---|
| Staging promoted to live | live | live |
| Live refreshed to staging | staging | staging |
| Test refreshed from staging | test | test |

Alternatively, keep one map per direction and one snapshot per environment, and always apply the snapshot of the
*target* on the target. The snapshot of the target contains the right values.

---

## E. No snapshot of the target exists

Example: staging was copied over live, and no snapshot was saved before.

1. Find any old snapshot, automatic or exported, from live. If one exists, import it and follow A from step 6.
2. If not, take a snapshot of **staging** (which still has its own values), build a map `staging to live` with the
   replace rules, and apply it on live. For the host names a few replace rules are enough. Secrets and client ids that
   differ need "fixed value" rules.
3. Check the plan very carefully. This is the least safe scenario, because the live values are derived from the staging
   values. Set values that cannot be derived by hand.

---

## When the web interface is not reachable

After a database copy, live's `wwwroot` may point at the wrong address for a while, or the site may be in maintenance
mode. The command line tool works either way. It never needs a browser, and it does not use the web session.

## Checklist

- [ ] Snapshot on the system that keeps its values
- [ ] Exported, passphrase set, file stored outside the database
- [ ] Config Keeper present in the code that will be deployed
- [ ] (After) imported, plan read, unexpected rows explained
- [ ] (After) applied, second plan shows nothing to change
- [ ] (After) SSO, LTI, mail and cron tested
- [ ] Run number noted, in case of rollback
