# Migration guide

Five situations, each as a list of steps. Pick yours.

Every one of them starts the same way: **the snapshot is taken on the system whose values you want to keep.**

Commands assume you are in the Moodle root. The web interface does the same thing, with the same names. Set a passphrase in your shell once, and keep it out of the history:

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
2. Export it with a passphrase. If addresses differ between staging and live and you want the rules to travel with the file, add `--map="Staging to live"` (see [maps](maps-and-rules.md)).
   ```bash
   php admin/tool/configkeeper/cli/keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS
   ```
3. Copy the file somewhere that is **not** part of the database copy and not in `moodledata` if you copy that too.
4. Make sure Config Keeper is installed in the code you are about to deploy. If it is installed on staging, it is.

**The move**

5. Do what you always do. Maintenance mode, copy the database, deploy the code, copy `moodledata`, run the upgrade.

**After the move, on live**

6. Import the file.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
   ```
   You see a new snapshot. If the file carried a map, the output also says which map number was created. Use it below with `--map=`.
7. Plan.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php plan                # no map
   php admin/tool/configkeeper/cli/keeper.php plan --map=3        # with the map from the file
   ```
   Read it. You expect rows like `cfg:auth_oidc/endpoint` going from `staging...` to `live...`. You do not expect rows you can't explain. In the web interface this is the plan page, where you can untick individual rows.
8. Check the other groups on the plan page: *Locked* (fixed in `config.php`, so no database write would help), *Gone* (the setting doesn't exist any more), *Secret missing* (the file had no passphrase, supply them with a "fixed value" rule).
9. Apply.
   ```bash
   php admin/tool/configkeeper/cli/keeper.php apply --yes         # add --map=3 if you planned with it
   ```
10. Plan once more. It should say there is nothing left to change. If it doesn't, look at what remains.
11. Test the things that talk to the outside: log in with SSO, open an LTI tool, send a test e-mail.
12. Something wrong? `php admin/tool/configkeeper/cli/keeper.php rollback --run=<id>`.

Why export a file when the plugin has snapshots? Because step 5 replaces the plugin's own tables with staging's. The snapshot you saved in step 1 is gone from live's database. The file is not.

---

## B. Live is upgraded in place

No copy involved, you simply run the upgrade on live.

Upgrades rarely overwrite settings, so most of the time there is nothing to restore. Config Keeper still earns its keep: it is a record of every setting before the upgrade, and you can see afterwards if anything environment specific moved.

1. Capture before the upgrade. The snapshot stays in the database this time, no file needed (but exporting one costs nothing).
2. Upgrade.
3. Plan from that snapshot. Expect "nothing to change" or a short list. Apply if it is what you intended.

If you turn on the nightly task (*Site administration, Server, Scheduled tasks, Save an automatic snapshot*) you always have a recent snapshot, even on the day you forget.

---

## C. Live data is copied down to staging

You refresh staging from live, so testers work on realistic data. Now staging has live's addresses, and staging users would start sending e-mail through live's SMTP server. Not good.

The trick is to take the snapshot on **staging**, before the refresh.

1. On staging, capture and export.
2. Refresh staging from live.
3. On staging, import, plan, apply.

Your staging is back with staging addresses, staging OAuth clients and staging mail settings, on top of live's data.

**No snapshot of staging?** Use a map instead. Take a snapshot on live, add a map with the opposite rules, for example `www.example.com` to `staging.example.com`, then import the live file on staging and apply it with the map. The addresses are translated on the way. Rules can also be applied backwards with the *Apply the map backwards* checkbox (`--reverse` on the command line), which swaps every "replace text" rule. It ignores pattern and fixed-value rules, since those can't be turned around.

Always test this on staging first. A wrong map is easy to roll back, but a wrongly configured staging that mails real people is not.

---

## D. A chain: test, staging, live

Take a snapshot on each system and export the three files. Keep them with the system name in the file name. Now every system can be rebuilt from any other:

| Moving | Snapshot taken on | Applied on |
|---|---|---|
| Staging promoted to live | live | live |
| Live refreshed to staging | staging | staging |
| Test refreshed from staging | test | test |

Or keep one map per direction and one snapshot per environment, and always apply the snapshot of the *target* on the target. The target's own snapshot is the one that knows the right values.

---

## E. You don't have a snapshot, only the other system

Happens. Staging was copied over live yesterday and nobody saved anything.

1. Find any old snapshot, automatic or exported, from live. If one exists, import it and follow A from step 6.
2. If not, take a snapshot of **staging** (which still has its own values), build a map `staging to live` with the replace rules, and apply it on live. For the host names a few replace rules are enough. Secrets and client ids that differ need "fixed value" rules.
3. Read the plan very carefully. This is the least safe path, because you are inventing the live values from the staging ones. Anything you can't derive, set by hand.

---

## When the web interface is out of reach

After a database copy, live's `wwwroot` may point at the wrong address for a while, or the site may be in maintenance mode. The command line tool works either way. It never needs a browser, and it doesn't use the web session.

## A checklist you can paste into your runbook

- [ ] Snapshot on the system that keeps its values
- [ ] Exported, passphrase set, file stored outside the database
- [ ] Config Keeper present in the code that will be deployed
- [ ] (After) imported, plan read, unexpected rows explained
- [ ] (After) applied, second plan shows nothing to change
- [ ] (After) SSO, LTI, mail and cron tested
- [ ] Run number noted, in case of rollback
