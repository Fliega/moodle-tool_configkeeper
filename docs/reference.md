# Config Keeper: reference

## Configuration

*Site administration > Server > Config Keeper > Settings*

| Setting | Default | Purpose |
| --- | --- | --- |
| Environment | Empty | Label of this system, stored in snapshots |
| Which settings to restore | Environment specific settings only | Default mode for new plans |
| Always include | Empty | Patterns that count as environment specific |
| Never touch | Empty | Patterns that are never written back |
| Extra secrets | Empty | Patterns that are treated as secrets |
| Purge caches after a restore | On | Makes restored values take effect at once |
| Automatic snapshots to keep | 7 | Used by the nightly task, which is disabled by default |

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `tool/configkeeper:view` | None (site administrators) | See snapshots, plans and history |
| `tool/configkeeper:capture` | None (site administrators) | Save, import, export and delete snapshots; edit maps |
| `tool/configkeeper:apply` | None (site administrators) | Apply restores and roll them back |

The pages also require `moodle/site:config`.

## Command line usage

Run the commands from the Moodle root. In Moodle 5.1 and later, the path starts with `public/admin`.

```bash
# On the production system, before the move
php admin/tool/configkeeper/cli/keeper.php capture --name="Before move" --environment=live
php admin/tool/configkeeper/cli/keeper.php export --id=latest --file=/secure/live.json --passphrase-env=KEEPER_PASS

# After staging has been copied to production
php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
php admin/tool/configkeeper/cli/keeper.php plan        # nothing is written
php admin/tool/configkeeper/cli/keeper.php apply --yes
php admin/tool/configkeeper/cli/keeper.php plan        # should report no further changes
```

## Security and privacy

- Values recognised as secrets are encrypted in the database with Moodle's encryption and are not displayed.
- Export files contain secrets only when a passphrase is given. They are then encrypted with AES-256-GCM. All other
  values in the file are readable, so the file should be treated as internal.
- The list of site administrators, default roles, version numbers and similar settings are never restored.
- Snapshots, exports, imports, restores and rollbacks are recorded as Moodle events.
- The Privacy API is implemented. The plugin stores the user id of the person who saved a snapshot or applied a
  restore.
- The plugin provides no web services.

## Known limitations

- OAuth 2 services and external tools were tried with a test provider and an LTI 1.1 test tool, not with a commercial service
  and not with LTI 1.3. [Development](development.md#unverified-parts) has the complete list.
- The detection of environment specific settings and secrets is based on names and values and can be wrong. Check the
  plan before applying it, and add patterns where needed.
- A complete restore cannot be guaranteed. Settings in `config.php`, files such as logos, and settings that plugins
  keep in their own tables are not covered. See [What is covered](what-is-covered.md#not-covered).
- Callbacks that run when an administration page is saved are not run by a restore.
- Services and tools with duplicate names are skipped, and the snapshot shows a warning.
