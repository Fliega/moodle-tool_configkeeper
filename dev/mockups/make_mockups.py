"""Renders the Config Keeper README mockups (PNG) from small HTML files. Run: python3 dev/mockups/make_mockups.py"""
import pathlib, html
from playwright.sync_api import sync_playwright

OUT = pathlib.Path(__file__).resolve().parents[2] / "docs" / "images"
OUT.mkdir(parents=True, exist_ok=True)

CSS = """
*{box-sizing:border-box}body{margin:0;background:#f3f5f7;font:14px/1.5 -apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d2125}
.nav{background:#fff;border-bottom:1px solid #dee2e6;height:56px;display:flex;align-items:center;padding:0 22px;gap:22px}
.logo{font-weight:700;color:#f98012;font-size:20px}.nav a{color:#495057;text-decoration:none}.nav .sp{flex:1}
.av{width:32px;height:32px;border-radius:50%;background:#0f6cbf;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px}
.wrap{display:flex}.side{width:230px;background:#fff;border-right:1px solid #dee2e6;min-height:620px;padding:16px 0}
.side div{padding:7px 22px;color:#495057}.side .on{background:#e8f1fa;color:#0f6cbf;border-left:3px solid #0f6cbf;padding-left:19px;font-weight:600}
.side .h{font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#868e96;margin-top:10px}
.main{flex:1;padding:26px 34px}.main h1{font-size:26px;font-weight:400;margin:0 0 6px}.lead{color:#6a737b;margin:0 0 18px;max-width:760px}
.card{background:#fff;border:1px solid #dee2e6;border-radius:6px;padding:18px 20px;margin-bottom:16px}
table{border-collapse:collapse;width:100%;background:#fff;border:1px solid #dee2e6;border-radius:6px}
th{background:#f8f9fa;text-align:left;font-weight:600;padding:9px 12px;border-bottom:1px solid #dee2e6;font-size:13px;color:#495057}
td{padding:9px 12px;border-bottom:1px solid #eef0f2;vertical-align:top}tr:last-child td{border-bottom:0}
.btn{display:inline-block;border-radius:4px;padding:7px 14px;font-size:14px;border:1px solid #0f6cbf;background:#0f6cbf;color:#fff;margin-right:6px}
.btn.o{background:#fff;color:#0f6cbf}.btn.s{background:#fff;color:#495057;border-color:#ced4da}
.b{display:inline-block;border-radius:10px;padding:1px 9px;font-size:12px;color:#fff;font-weight:600}
.ok{background:#1b8a3d}.wa{background:#b87503}.er{background:#c3281b}.dr{background:#5b6b7b}.mu{background:#6c757d}
a.l{color:#0f6cbf;text-decoration:none}.muted{color:#6a737b}.small{font-size:12px}
.row{display:flex;gap:12px;margin-bottom:12px;align-items:flex-start}.row label{width:200px;padding-top:7px;color:#343a40;font-weight:600}
.in{flex:1;border:1px solid #ced4da;border-radius:4px;padding:7px 10px;background:#fff;max-width:520px;min-height:34px}
.in.t{min-height:92px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px;line-height:1.5}
.hint{color:#6a737b;font-size:12px;margin:-6px 0 12px 212px;max-width:520px}.sec{font-size:15px;font-weight:700;margin:20px 0 12px;padding-top:6px;border-top:1px solid #e3e6e9;color:#343a40}
.pill{display:inline-block;background:#e8f1fa;color:#0f6cbf;border-radius:4px;padding:1px 7px;font-size:12px;font-family:ui-monospace,Menlo,monospace}
.conf{background:#fff;min-height:620px}.cside{width:260px;background:#f4f5f7;border-right:1px solid #dfe1e6;padding:18px 14px;min-height:620px}
.cside div{padding:6px 10px;border-radius:3px;color:#42526e}.cside .on{background:#deebff;color:#0052cc;font-weight:600}.cside .k{font-size:11px;color:#6b778c;text-transform:uppercase;margin:10px 10px 4px}
.cmain{flex:1;padding:30px 48px}.cmain h1{font-size:28px;font-weight:600;color:#172b4d;margin:0 0 14px}
.panel{background:#deebff;border-left:4px solid #4c9aff;border-radius:3px;padding:10px 14px;color:#172b4d;margin-bottom:18px}
.cnav{background:#0052cc;color:#fff;height:48px;display:flex;align-items:center;padding:0 18px;gap:18px;font-weight:600}
"""

def page(body, title="Moodle", side="", nav_right=""):
    return f"<!doctype html><meta charset=utf-8><style>{CSS}</style><body>{body}</body>"


CSS += '''
.code{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px}
td code,.cell{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12.5px;background:#f1f3f5;border-radius:3px;padding:1px 5px;word-break:break-all}
.old{color:#b02a37}.new{color:#146c43;font-weight:600}
.badge{display:inline-block;border-radius:4px;padding:2px 8px;font-size:12px;color:#fff;font-weight:600}
.b-p{background:#0f6cbf}.b-s{background:#198754}.b-w{background:#ffc107;color:#212529}.b-g{background:#6c757d}.b-d{background:#212529}
.alert{border-radius:4px;padding:10px 14px;margin-bottom:14px}.a-i{background:#cff4fc;border:1px solid #b6effb;color:#055160}
.a-w{background:#fff3cd;border:1px solid #ffecb5;color:#664d03}.a-s{background:#d1e7dd;border:1px solid #badbcc;color:#0f5132}
.tabs{display:flex;gap:2px;border-bottom:1px solid #dee2e6;margin-bottom:16px}.tabs div{padding:8px 16px;color:#0f6cbf}.tabs .on{border:1px solid #dee2e6;border-bottom:1px solid #f3f5f7;margin-bottom:-1px;color:#495057;background:#f3f5f7;border-radius:4px 4px 0 0}
.term{background:#0d1117;color:#e6edf3;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13.5px;line-height:1.55;padding:22px 26px;white-space:pre}
.term .p{color:#7ee787}.term .c{color:#79c0ff}.term .o{color:#ffa198}.term .g{color:#7ee787}.term .y{color:#e3b341}.term .d{color:#8b949e}
'''

def moodle(active, inner, crumbs="Site administration / Server / Config Keeper"):
    items = [("Snapshots", "dash"), ("Maps", "maps"), ("History", "runs"), ("Settings", "set")]
    side = "<div class=h>Config Keeper</div>" + "".join(f"<div class='{'on' if k==active else ''}'>{n}</div>" for n, k in items)
    side += "<div class=h>Server</div><div>Server</div><div>Environment</div><div>Scheduled tasks</div><div>Notifications</div>"
    return page(f"<div class=nav><span class=logo>moodle</span><a>Home</a><a>Dashboard</a><a>My courses</a><a>Site administration</a><span class=sp></span><div class=av>NX</div></div>"
                f"<div class=wrap><div class=side>{side}</div><div class=main><div class='muted small' style='margin-bottom:10px'>{crumbs}</div>{inner}</div></div>")

def tabs(active):
    t = [("Snapshots", "dash"), ("Maps", "maps"), ("History", "runs")]
    return "<div class=tabs>" + "".join(f"<div class='{'on' if k==active else ''}'>{n}</div>" for n, k in t) + "</div>"

shots = {}

shots["mock-dashboard"] = (1280, 760, moodle("dash", tabs("dash") + """
<h1>Config Keeper</h1>
<p class=lead>Save what this system looks like, move or upgrade, then put the environment specific settings back. Only the settings that were saved are touched, so everything new that an upgrade brought stays as it is.</p>
<div class='alert a-i'><b>This system</b>: https://www.example.com (live) · Moodle 5.0.2</div>
<div class='alert a-w'>The newest snapshot, "Live before copy 2026-12-12", was taken on https://www.example.com, which is not this system. That is what you want after a migration. Plan a restore from it.</div>
<div style='display:flex;gap:30px'>
<div style='flex:1'><h3 style='margin-top:0'>Save a snapshot of this system</h3>
<div class=row><label style='width:110px'>Name</label><div class=in>Before upgrade 2026-12-12</div></div>
<div class=row><label style='width:110px'>Environment</label><div class=in>live</div></div>
<p><span class=btn>Save snapshot</span></p></div>
<div style='flex:1'><h3 style='margin-top:0'>Import an export file</h3>
<div class=row><label style='width:110px'>Export file</label><div class=in>configkeeper-live-20261212.json</div></div>
<div class=row><label style='width:110px'>Passphrase</label><div class=in>••••••••••</div></div>
<p><span class=btn>Import</span></p></div></div>
<h3>Snapshots</h3>
<table><tr><th>Name</th><th>Environment</th><th>Address</th><th>Moodle</th><th>Settings</th><th>Source</th><th>Created</th><th></th></tr>
<tr><td><a class=l>Live before copy 2026-12-12</a></td><td>live</td><td>https://www.example.com</td><td>5.0.1</td><td>2318</td><td>Imported</td><td>12 Dec 2026, 21:40</td><td><a class=l>View</a> · <a class=l>Plan restore</a> · <a class=l>Delete</a></td></tr>
<tr><td><a class=l>Automatic 2026-12-11</a></td><td>live</td><td>https://www.example.com</td><td>5.0.1</td><td>2318</td><td>Automatic</td><td>11 Dec 2026, 01:23</td><td><a class=l>View</a> · <a class=l>Plan restore</a> · <a class=l>Delete</a></td></tr>
<tr><td><a class=l>Staging baseline</a></td><td>staging</td><td>https://staging.example.com</td><td>5.0.2</td><td>2331</td><td>Saved here</td><td>05 Dec 2026, 09:12</td><td><a class=l>View</a> · <a class=l>Plan restore</a> · <a class=l>Delete</a></td></tr></table>
"""))

def prow(key, cur, new, checked=True):
    scope, field = key.rsplit("/", 1)
    return (f"<tr><td>{'☑' if checked else '☐'}</td><td><span class=muted>{scope}/</span><b>{field}</b></td>"
            f"<td><code class=old>{cur}</code></td><td><code class=new>{new}</code></td></tr>")

shots["mock-plan"] = (1280, 990, moodle("dash", tabs("dash") + """
<h1 style='font-size:24px'>Restore plan for Live before copy 2026-12-12</h1>
<div class='alert a-i'>This page only shows what would happen. Nothing is written until you press the button at the bottom.</div>
<div class=row style='margin-bottom:6px'><div style='width:260px'><div class=small muted>Map</div><div class=in>No map ▾</div></div>
<div style='width:360px'><div class=small>Which settings to restore</div><div class=in>Environment specific settings only (recommended) ▾</div></div></div>
<p><span class='badge b-p'>Will change</span> 203 &nbsp; <span class='badge b-w'>Locked</span> 2 &nbsp; <span class='badge b-w'>Gone</span> 3 &nbsp; <span class='badge b-s'>Matches</span> 11 &nbsp; <span class='badge b-g'>Not in scope</span> 2094 &nbsp; <span class='badge b-d'>Never touched</span> 5</p>
<table><tr><th></th><th>Setting</th><th>Now</th><th>After restore</th></tr>""" +
prow("cfg:auth_oidc/endpoint", "https://login.staging.example.com/oauth2/auth", "https://login.example.com/oauth2/auth") +
prow("cfg:auth_oidc/clientid", "stg-4f1c-a9", "prd-81be-c2") +
prow("cfg:auth_oidc/clientsecret", "••••••••", "••••••••") +
prow("cfg:mod_lti/toolurl", "https://lti.staging.example.com/launch", "https://lti.example.com/launch") +
prow("cfg:tool_mobile/apppackage", "com.example.staging", "com.example.app") +
prow("cfg:core/noreplyaddress", "noreply@staging.example.com", "noreply@example.com") +
prow("cfg:core/smtphosts", "smtp.staging.example.com:587", "smtp.example.com:587") +
prow("oauth2:Microsoft/baseurl", "https://graph.staging.example.com", "https://graph.example.com") +
prow("cfg:enrol_lti/issuerurl", "https://staging.example.com", "https://www.example.com") +
"""</table>
<p style='margin-top:12px'><span class=btn>Apply 203 changes</span> <span class='muted small'>&nbsp;Untick a row to leave that setting alone.</span></p>
<p class=small><span class='badge b-p'>…</span> 194 more rows</p>
<p class='small muted'>▸ <span class='badge b-w'>Locked</span> 2 - Fixed in config.php, so a value written to the database would have no effect.<br>▸ <span class='badge b-w'>Gone</span> 3 - The setting does not exist on this system any more.<br>▸ <span class='badge b-d'>Never touched</span> 5 - Version numbers, cache revisions and similar.</p>
"""))

shots["mock-snapshot"] = (1280, 700, moodle("dash", tabs("dash") + """
<h1 style='font-size:24px'>Live before copy 2026-12-12</h1>
<p class=muted>Environment: live. Address: https://www.example.com. Moodle 5.0.1. 2318 settings. Saved 12 Dec 2026, 21:40.</p>
<p><span class=btn>Plan restore</span></p>
<p><b>Environment specific (214)</b> · <a class=l>Secrets (17)</a> · <a class=l>All (2318)</a></p>
<table><tr><th>Setting</th><th>Value</th><th></th></tr>
<tr><td><span class=muted>cfg:auth_oidc/</span><b>endpoint</b></td><td><code>https://login.example.com/oauth2/auth</code></td><td></td></tr>
<tr><td><span class=muted>cfg:auth_oidc/</span><b>clientid</b></td><td><code>prd-81be-c2</code></td><td></td></tr>
<tr><td><span class=muted>cfg:auth_oidc/</span><b>clientsecret</b></td><td><span class=muted>••••••••</span></td><td>secret</td></tr>
<tr><td><span class=muted>cfg:core/</span><b>smtppass</b></td><td><span class=muted>••••••••</span></td><td>secret</td></tr>
<tr><td><span class=muted>cfg:mod_lti/</span><b>toolurl</b></td><td><code>https://lti.example.com/launch</code></td><td></td></tr>
<tr><td><span class=muted>lti:Library/</span><b>cfg:clientid</b></td><td><code>library-prod-7d2</code></td><td></td></tr>
<tr><td><span class=muted>oauth2:Microsoft/</span><b>endpoint:token_endpoint</b></td><td><code>https://login.microsoftonline.com/…/token</code></td><td></td></tr></table>
<h3>Export this snapshot</h3>
<p class=muted>The file is plain JSON. A database copy replaces the snapshots stored in the database, so the file is your safe copy.</p>
<div class=row><label style='width:130px'>Passphrase</label><div class=in>••••••••••••</div></div>
<div class=row><label style='width:130px'>Include a map</label><div class=in>No map ▾</div></div>
<p><span class=btn>Download export file</span></p>
"""))

shots["mock-maps"] = (1280, 640, moodle("maps", tabs("maps") + """
<h1 style='font-size:24px'>Staging to live</h1>
<p class=muted>Used when a staging snapshot is pushed to live, or the other way round.</p>
<table><tr><th>#</th><th>Type</th><th>Applies to settings</th><th>Find</th><th>Replace with</th><th></th></tr>
<tr><td>1</td><td>Replace text</td><td><code>*</code></td><td><code>staging.example.com</code></td><td><code>www.example.com</code></td><td><a class=l>Edit</a> · <a class=l>Delete</a></td></tr>
<tr><td>2</td><td>Replace text</td><td><code>*</code></td><td><code>stg-</code></td><td><code>prd-</code></td><td><a class=l>Edit</a> · <a class=l>Delete</a></td></tr>
<tr><td>3</td><td>Set a fixed value</td><td><code>cfg:auth_oidc/clientsecret</code></td><td></td><td><span class=muted>••••••••</span></td><td><a class=l>Edit</a> · <a class=l>Delete</a></td></tr>
<tr><td>4</td><td>Leave alone</td><td><code>cfg:local_branding/*</code></td><td></td><td></td><td><a class=l>Edit</a> · <a class=l>Delete</a></td></tr>
<tr><td>5</td><td>Replace by pattern</td><td><code>cfg:tool_mobile/*</code></td><td><code>~\\.staging$~</code></td><td><code>.app</code></td><td><a class=l>Edit</a> · <a class=l>Delete</a></td></tr></table>
<p style='margin-top:14px'><span class=btn>Add rule</span> <span class='btn s'>Delete this map</span></p>
<p class='muted small'>Rules run top to bottom. "Leave alone" wins over everything, then "Set a fixed value", then the text rules.</p>
"""))

shots["mock-rule"] = (1280, 640, moodle("maps", """
<h1>Add rule</h1>
<div class=row><label>Type</label><div class=in>Replace text ▾</div></div>
<div class=row><label>Applies to settings</label><div class=in>*</div></div>
<div class=hint>A key pattern. Keys look like cfg:auth_oidc/clientsecret, oauth2:Microsoft/baseurl or lti:My tool/baseurl. A star matches anything.</div>
<div class=row><label>Find</label><div class=in>staging.example.com</div></div>
<div class=row><label>Replace with</label><div class=in>www.example.com</div></div>
<div class=row><label>Enabled</label><div class=in style='max-width:30px'>☑</div></div>
<p><span class=btn>Save changes</span><span class='btn s'>Cancel</span></p>
"""))

shots["mock-runs"] = (1280, 640, moodle("runs", tabs("runs") + """
<h1 style='font-size:24px'>Run 4</h1>
<p class=muted>Snapshot: Live before copy 2026-12-12. Map: -. Restore mode: Environment specific settings only. 12 Dec 2026, 21:52. Status: Applied. Written: 203, failed: 0.</p>
<p><span class='btn' style='background:#ffc107;border-color:#ffc107;color:#212529'>Roll this run back</span></p>
<table><tr><th>Setting</th><th>Before</th><th>After</th><th>Status</th></tr>
<tr><td><span class=muted>cfg:auth_oidc/</span><b>endpoint</b></td><td><code>https://login.staging.example.com/oauth2/auth</code></td><td><code>https://login.example.com/oauth2/auth</code></td><td>Written</td></tr>
<tr><td><span class=muted>cfg:auth_oidc/</span><b>clientsecret</b></td><td><span class=muted>••••••••</span></td><td><span class=muted>••••••••</span></td><td>Written</td></tr>
<tr><td><span class=muted>cfg:mod_lti/</span><b>toolurl</b></td><td><code>https://lti.staging.example.com/launch</code></td><td><code>https://lti.example.com/launch</code></td><td>Written</td></tr>
<tr><td><span class=muted>cfg:core/</span><b>smtphosts</b></td><td><code>smtp.staging.example.com:587</code></td><td><code>smtp.example.com:587</code></td><td>Written</td></tr></table>
<p class='muted small' style='margin-top:12px'>A setting is only put back while it still holds the value this run wrote. If someone changed it since, it is left alone and reported.</p>
"""))

shots["mock-cli"] = (1180, 530, page("""<div class=term><span class=d>$</span> <span class=p>export</span> KEEPER_PASS='correct horse battery staple'
<span class=d>$</span> php admin/tool/configkeeper/cli/keeper.php capture --name="Live before copy" --environment=live
Saved snapshot 12 (2318 settings).
<span class=d>$</span> php admin/tool/configkeeper/cli/keeper.php export --id=12 --file=/secure/live.json --passphrase-env=KEEPER_PASS
Wrote /secure/live.json (secrets are locked)

<span class=d>   ... staging database copied over live, code deployed ...</span>

<span class=d>$</span> php admin/tool/configkeeper/cli/keeper.php import --file=/secure/live.json --passphrase-env=KEEPER_PASS
Imported as snapshot 13 (2318 settings).
<span class=d>$</span> php admin/tool/configkeeper/cli/keeper.php plan --id=13
<span class=c>change     </span>cfg:auth_oidc/endpoint
            https://login.staging.example.com/oauth2/auth
         -> https://login.example.com/oauth2/auth
<span class=c>change     </span>cfg:core/smtphosts
            smtp.staging.example.com:587
         -> smtp.example.com:587
<span class=d>   ... 201 more ...</span>

change 203, locked 2, gone 3, same 11, outofscope 2094, denied 5
<span class=g>Nothing was changed. Use apply to write these changes.</span>
<span class=d>$</span> php admin/tool/configkeeper/cli/keeper.php apply --id=13 --yes
Run 4: 203 applied, 0 failed. Undo with: rollback --run=4</div>"""))

with sync_playwright() as p:
    b = p.chromium.launch(args=["--no-sandbox"])
    for name, (w, h, content) in shots.items():
        pg = b.new_page(viewport={"width": w, "height": h}, device_scale_factor=1.5)
        pg.set_content(content)
        pg.screenshot(path=str(OUT / f"{name}.png"))
        print("wrote", name)
    b.close()
