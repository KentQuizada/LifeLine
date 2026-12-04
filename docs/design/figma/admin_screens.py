"""Laptop frames (1280 x 800): the guest welcome and the seven admin pages, with the real admin menu and columns."""

ADMIN_CSS = '''
.desk{position:relative;width:1280px;height:800px;overflow:hidden;background:var(--page);border-radius:var(--radius-desk);box-shadow:var(--shadow);display:flex;flex-direction:column}
.topbar{height:60px;background:var(--hero);display:flex;align-items:center;justify-content:space-between;padding:0 48px;color:#fff;flex-shrink:0}
.topbar .brand{display:flex;align-items:center;gap:10px;font-size:20px;font-weight:800}
.topbar .out{border:1.5px solid rgba(255,255,255,.7);border-radius:10px;padding:6px 14px;font-size:13px;font-weight:700}
.adminnav{height:52px;background:var(--bg);border-bottom:1px solid var(--line);display:flex;align-items:stretch;gap:4px;padding:0 40px;flex-shrink:0}
.adminnav span{display:flex;align-items:center;gap:8px;padding:0 14px;font-size:14px;color:var(--muted);border-bottom:3px solid transparent}
.adminnav span.on{color:var(--red);border-bottom-color:var(--red);font-weight:700}.adminnav .ic{width:18px;height:18px}
.content{padding:20px 48px;display:flex;flex-direction:column;gap:14px;overflow:hidden}
.page-title{display:flex;align-items:center;justify-content:space-between}.page-title h2{font-size:26px}
.tiles{display:flex;flex-wrap:wrap;gap:14px}.tile{width:282px;background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:10px 16px;display:flex;align-items:center;gap:12px;box-shadow:var(--shadow-sm)}
.tile b{font-size:24px}.tile .ic{width:40px;height:40px;padding:10px;border-radius:12px;background:var(--soft);color:var(--red)}
.panels{display:flex;gap:14px}.panel{flex:1;background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:16px;display:flex;flex-direction:column;gap:12px;box-shadow:var(--shadow-sm)}
.panel h3{font-size:15px;font-weight:700}
.vbars{height:84px;display:flex;align-items:flex-end;gap:6px;border-bottom:1px solid var(--line)}.vbars i{flex:1;background:var(--red);border-radius:4px 4px 0 0;opacity:.9}
.vbars.slim i{opacity:.75}.axis{display:flex;justify-content:space-between;font-size:10px;color:var(--muted)}
.hbars{display:flex;flex-direction:column;gap:9px}.hb{display:flex;align-items:center;gap:8px;font-size:12px}.hb span{width:120px;color:var(--muted)}
.hb i{height:12px;border-radius:6px;background:var(--red)}.hb em{font-style:normal;font-weight:700}
.tbl{background:var(--bg);border:1px solid var(--line);border-radius:14px;overflow:hidden;box-shadow:var(--shadow-sm)}
.tr{display:flex;align-items:center;min-height:46px;padding:0 16px;border-top:1px solid var(--line);font-size:13px}.tr:first-child{border-top:none}
.tr.th{background:var(--soft);font-weight:700;font-size:12px;color:var(--ink);min-height:40px}
.tr>span{flex:1;padding-right:10px;display:flex;align-items:center;gap:6px}.tr>span.w2{flex:2}.tr>span.w15{flex:1.5}
.mono{font-family:Consolas,monospace;font-weight:700;color:var(--red)}
.mini{height:32px;padding:0 12px;border-radius:9px;font-size:12px;font-weight:700;display:inline-flex;align-items:center}
.mini.green{background:var(--green);color:#fff}.mini.outline{border:1.5px solid var(--line)}.mini.primary{background:var(--red-grad);color:#fff}
.filters{display:flex;gap:10px;align-items:center}.filters .input{height:40px;font-size:13px}.filters .grow-in{flex:2}.filters .sel{flex:1}
.bt-chip{min-width:36px;height:26px;padding:0 6px;border-radius:7px;background:var(--red);color:#fff;font-weight:800;font-size:12px;display:inline-flex;align-items:center;justify-content:center}
.kv{display:flex;font-size:13px;padding:7px 0;border-bottom:1px solid var(--line)}.kv span{width:130px;color:var(--muted)}
.hist{display:flex;gap:10px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--line)}.hist i{width:10px;height:10px;border-radius:5px;background:var(--red);margin-top:4px}
.guest{flex-direction:row;background:var(--bg)}
.brandpanel{width:480px;background:var(--hero);color:#fff;padding:64px 48px;display:flex;flex-direction:column;gap:18px}
.brandpanel .point{display:flex;align-items:center;gap:12px;background:rgba(255,255,255,.14);border-radius:12px;padding:12px 14px;font-size:14px}
.brandpanel .foot{margin-top:auto;font-size:13px;color:rgba(255,255,255,.8)}
.guestmain{flex:1;background:var(--soft);display:flex;align-items:center;justify-content:center}
.slidecard{width:560px;display:flex;flex-direction:column;gap:16px}
.slide{background:var(--bg);border-radius:20px;padding:36px;display:flex;flex-direction:column;align-items:center;gap:12px;text-align:center;box-shadow:var(--shadow-sm)}
.navrow{display:flex;justify-content:space-between;font-size:14px;font-weight:700;color:var(--red)}
'''


def add_admin_screens(S, ic, status, btn, field):
    def frame(active, body):
        tabs = [('chart', 'Dashboard'), ('shield', 'Verify donors'), ('drop', 'Donors'), ('user', 'Users'),
                ('list', 'Requests'), ('hosp', 'Hospitals'), ('file', 'Reports')]
        nav = ''.join(f'<span class="{"on" if t == active else ""}">{ic(i)}{t}</span>' for i, t in tabs)
        return (f'<div class="desk"><div class="topbar"><div class="brand">{ic("drop")}LifeLine</div>'
                f'<span class="out">Log out</span></div><div class="adminnav">{nav}</div>'
                f'<div class="content">{body}</div></div>')

    def table(head, rows, widths=None):
        widths = widths or [''] * len(head)
        h = ''.join(f'<span class="{w}">{c}</span>' for c, w in zip(head, widths))
        r = ''.join('<div class="tr">' + ''.join(f'<span class="{w}">{c}</span>' for c, w in zip(row, widths)) + '</div>'
                    for row in rows)
        return f'<div class="tbl"><div class="tr th">{h}</div>{r}</div>'

    chip = lambda t: f'<span class="bt-chip">{t}</span>'
    pill = lambda t, k: f'<span class="pill {k}">{t}</span>'
    status_pill = {'Looking for donors': 'wait', 'Donor found': 'ok', 'Fulfilled': 'ok', 'Cancelled': 'crit'}

    # A0 · laptop welcome (guest layout)
    points = ''.join(f'<div class="point">{ic(i)}<span>{t}</span></div>' for i, t in [
        ('bell', 'Send an emergency request in minutes'), ('user', 'Compatible donors listed nearest first'),
        ('shield', 'Every donor is verified by an admin')])
    S.insert(0, ('A0', 'Welcome (laptop)', f'''
<div class="desk guest"><div class="brandpanel"><div class="logo-tile">{ic("drop", "xl")}</div><h1 class="white">LifeLine</h1>
  <p class="white70">Find compatible blood donors near you: fast, verified and safe.</p>{points}
  <div class="foot">Butuan City · Caraga State University</div></div>
  <div class="guestmain"><div class="slidecard"><div class="slide"><div class="art-circle sm">SOS</div>
  <span class="kicker">EMERGENCY READY</span><h2>Find blood donors in minutes</h2>
  <p class="muted">No more hours of posts and calls. Send one emergency request and LifeLine alerts compatible donors near the hospital.</p>
  <div class="dots"><i class="on"></i><i></i><i></i></div></div>
  <div class="navrow"><span>← Back</span><span>Next →</span></div>{btn("Get started →")}{btn("I already have an account", "outline")}</div></div>
</div>'''))

    # G1 · Dashboard
    tiles = ''.join(f'<div class="tile">{ic(i)}<div class="grow"><b>{n}</b><small>{t}</small></div></div>' for i, n, t in [
        ('drop', 38, 'Donors'), ('shield', 3, 'Waiting for verification'), ('search', 27, 'Searchable donors'),
        ('user', 14, 'Requesters'), ('list', 22, 'Blood requests'), ('clock', 5, 'Looking for donors'),
        ('check', 9, 'Donors accepted'), ('heart', 8, 'Fulfilled')])
    days = ''.join(f'<i style="height:{h}%"></i>' for h in [20, 35, 15, 50, 30, 60, 40, 25, 70, 45, 55, 35, 80, 50])
    by_status = ''.join(f'<div class="hb"><span>{t}</span><i style="width:{w}px"></i><em>{n}</em></div>' for t, w, n in [
        ('Looking for donors', 60, 5), ('Donor found', 96, 8), ('Fulfilled', 96, 8), ('Cancelled', 12, 1)])
    by_type = ''.join(f'<i style="height:{h}%"></i>' for h in [55, 15, 40, 10, 20, 8, 90, 30])
    latest = table(['Reference', 'Blood type', 'Hospital', 'Urgency', 'Status', 'Submitted'], [
        ['<span class="mono">LL-261204-K7QM2P</span>', chip('O+'), 'Sample General Hospital', 'Critical',
         pill('Donor found', 'ok'), 'Dec 4, 9:12 AM'],
        ['<span class="mono">LL-261203-BDZNKE</span>', chip('A+'), 'Sample City Blood Bank', 'Urgent',
         pill('Looking for donors', 'wait'), 'Dec 3, 4:40 PM']], ['w15', '', 'w2', '', 'w15', ''])
    S.append(('G1', 'Admin · Dashboard', frame('Dashboard', f'''
<div class="page-title"><h2>Dashboard</h2><span class="pill-outline">All requests</span></div><div class="tiles">{tiles}</div>
<div class="panels"><div class="panel"><h3>Requests in the last 14 days</h3><div class="vbars">{days}</div><div class="axis"><span>Nov 21</span><span>Dec 4</span></div></div>
<div class="panel"><h3>Requests by status</h3><div class="hbars">{by_status}</div></div>
<div class="panel"><h3>Donors by blood type</h3><div class="vbars slim">{by_type}</div><div class="axis"><span>A+</span><span>A-</span><span>B+</span><span>B-</span><span>AB+</span><span>AB-</span><span>O+</span><span>O-</span></div></div></div>
<h3>Latest requests</h3>{latest}''')))

    # G2 · Verify donors
    pending = table(['Name', 'Blood type', 'City', 'Email verified', 'Registered', ''], [
        ['<b>Juan Dela Cruz</b>', chip('A+'), 'Butuan City', pill('Yes', 'ok'), 'Dec 3, 2026',
         '<span class="mini green">Verify</span><span class="mini outline">Reject</span>'],
        ['<b>Ana Reyes</b>', chip('O-'), 'Butuan City', pill('Yes', 'ok'), 'Dec 2, 2026',
         '<span class="mini green">Verify</span><span class="mini outline">Reject</span>'],
        ['<b>Mark Aquino</b>', chip('B+'), 'Cabadbaran City', pill('No', 'wait'), 'Dec 1, 2026',
         '<span class="mini green">Verify</span><span class="mini outline">Reject</span>']],
        ['w15', '', '', '', '', 'w15'])
    S.append(('G2', 'Admin · Verify donors', frame('Verify donors', f'''
<div class="page-title"><h2>Donors waiting for verification</h2></div>
<div class="note">{ic("shield", "red")}<span>Only verified donors are matched to requests. Before verifying, call the donor's mobile number to confirm they are real and willing.</span></div>
{pending}''')))

    # G3 · Donors
    donors = table(['Name', 'Blood type', 'City', 'Verification', 'Availability', 'Location', 'Registered'], [
        ['<b>Maria Santos</b>', chip('O+'), 'Butuan City', pill('Verified', 'ok'), 'Available', 'Shared', 'Nov 20'],
        ['<b>Carlo Reyes</b>', chip('O-'), 'Butuan City', pill('Verified', 'ok'), 'Available', 'Not set', 'Nov 19'],
        ['<b>Grace Flores</b>', chip('A+'), 'Butuan City', pill('Verified', 'ok'), 'Unavailable', 'Shared', 'Nov 18'],
        ['<b>Juan Dela Cruz</b>', chip('A+'), 'Butuan City', pill('Pending', 'wait'), 'Available', 'Shared', 'Dec 3']],
        ['w15', '', '', '', '', '', ''])
    S.append(('G3', 'Admin · Donors', frame('Donors', f'''
<div class="page-title"><h2>Donors</h2></div>
<div class="filters"><div class="input grow-in">{ic("search", "muted")}<span>Name, email or mobile</span></div><div class="input sel">Blood type ▾</div>
<div class="input sel">Verification ▾</div><div class="input sel">Availability ▾</div><span class="mini primary">Filter</span></div>{donors}''')))

    # G4 · Users
    users = table(['Name', 'Role', 'Email', 'Mobile', 'Email verified', 'Requests', 'Joined'], [
        ['<b>Neth Diazar</b>', 'Requester', 'neth@example.com', '0917 123 4567', pill('Yes', 'ok'), '2', 'Nov 23'],
        ['<b>Maria Santos</b>', 'Donor', 'maria@example.com', '0917 555 0142', pill('Yes', 'ok'), '0', 'Nov 20'],
        ['<b>LifeLine Admin</b>', 'Admin', 'admin@lifeline.test', '0917 000 0001', pill('Yes', 'ok'), '0', 'Nov 13']],
        ['w15', '', 'w2', 'w15', '', '', ''])
    S.append(('G4', 'Admin · Users', frame('Users', f'''
<div class="page-title"><h2>Users</h2></div>
<div class="filters"><div class="input grow-in">{ic("search", "muted")}<span>Name, email or mobile</span></div><div class="input sel">Role ▾</div><span class="mini primary">Filter</span></div>{users}''')))

    # G5 · Requests list
    reqs = table(['Reference', 'Patient', 'Blood type', 'Units', 'Urgency', 'Hospital', 'Status', 'Submitted'], [
        [f'<span class="mono">{r}</span>', p, chip(b), u, g, h, pill(s, status_pill[s]), d] for r, p, b, u, g, h, s, d in [
            ('LL-261204-K7QM2P', 'Ana Dela Cruz', 'O+', '2', 'Critical', 'Sample General Hospital', 'Donor found', 'Dec 4'),
            ('LL-261203-BDZNKE', 'Neth Diazar', 'A+', '1', 'Urgent', 'Sample City Blood Bank', 'Looking for donors', 'Dec 3'),
            ('LL-261123-5PG5KV', 'Lorena Giza', 'O+', '1', 'Urgent', 'Sample General Hospital', 'Fulfilled', 'Nov 23'),
            ('LL-261120-QX8R2M', 'Pedro Lim', 'B-', '3', 'Critical', 'Sample City Blood Bank', 'Cancelled', 'Nov 20')]],
        ['w15', 'w15', '', '', '', 'w2', 'w15', ''])
    S.append(('G5', 'Admin · Requests', frame('Requests', f'''
<div class="page-title"><h2>Blood requests</h2></div>
<div class="filters"><div class="input grow-in">{ic("search", "muted")}<span>Reference number or patient</span></div><div class="input sel">Status ▾</div>
<div class="input sel">Blood type ▾</div><span class="mini primary">Filter</span></div>{reqs}''')))

    # G6 · Request detail
    kv = ''.join(f'<div class="kv"><span>{k}</span><b>{v}</b></div>' for k, v in [
        ('Patient', 'Ana Dela Cruz'), ('Blood type', 'O+'), ('Units', '2'), ('Urgency', 'Critical'),
        ('Hospital', 'Sample General Hospital'), ('Requester', 'Neth Diazar · 0917 123 4567'), ('Submitted', 'Dec 4, 2026 9:12 AM')])
    hist = ''.join(f'<div class="hist"><i></i><div class="grow"><b>{t}</b><small>{m}</small></div></div>' for t, m in [
        ('Looking for donors', 'Dec 4, 9:12 AM · by Neth Diazar · Request submitted'),
        ('Donor found', 'Dec 4, 10:05 AM · by Maria Santos · A donor accepted')])
    pots = ''.join(f'<div class="row"><span class="blood">{b}</span><div class="grow"><b>{n}</b><small>{m}</small></div>{pill(s, k)}</div>'
                   for b, n, m, s, k in [('O+', 'Maria Santos', 'about 3 km', 'Accepted', 'ok'),
                                         ('O-', 'Carlo Reyes', 'about 2 km', 'Waiting for reply', 'wait'),
                                         ('O+', 'Grace Aquino', 'distance unknown', 'Waiting for reply', 'wait')])
    S.append(('G6', 'Admin · Request detail', frame('Requests', f'''
<div class="page-title"><h2>Request <span class="mono">LL-261204-K7QM2P</span></h2>{pill("Donor found", "ok")}</div>
<div class="panels"><div class="panel"><h3>Details</h3>{kv}</div>
<div class="panel"><h3>Status history</h3>{hist}<h3>Potential donors (3)</h3>{pots}</div></div>
<div class="panel"><h3>Change status</h3><div class="filters"><div class="input sel">Fulfilled ▾</div>
<div class="input grow-in"><span class="muted">Reason (saved in the status history)</span></div><span class="mini primary">Save status</span></div></div>''')))

    # G7 · Hospitals
    hosp = table(['Name', 'Type', 'Address', 'Contact', 'Requests', ''], [
        ['<b>Sample General Hospital</b>', 'Hospital', 'J.C. Aquino Ave, Butuan City', '(085) 000 0001', '14',
         '<span class="mini outline">Edit</span><span class="mini outline">Delete</span>'],
        ['<b>Sample City Blood Bank</b>', 'Blood bank', 'Montilla Blvd, Butuan City', '(085) 000 0002', '8',
         '<span class="mini outline">Edit</span><span class="mini outline">Delete</span>'],
        ['<b>Sample District Hospital</b>', 'Hospital', 'Cabadbaran City', '(085) 000 0003', '0',
         '<span class="mini outline">Edit</span><span class="mini outline">Delete</span>']],
        ['w2', '', 'w2', 'w15', '', 'w15'])
    S.append(('G7', 'Admin · Hospitals', frame('Hospitals', f'''
<div class="page-title"><h2>Hospitals and blood banks</h2><span class="mini primary">+ Add hospital</span></div>{hosp}''')))

    # G8 · Reports
    small = lambda title, rows: (f'<div class="panel"><h3>{title}</h3>' + ''.join(
        f'<div class="kv"><span>{a}</span><b>{b}</b></div>' for a, b in rows) + '</div>')
    S.append(('G8', 'Admin · Reports', frame('Reports', f'''
<div class="page-title"><h2>Reports</h2></div>
<div class="filters"><div class="input sel">{ic("cal", "muted")}<span>From 11/01/2026</span></div><div class="input sel">{ic("cal", "muted")}<span>To 12/04/2026</span></div>
<span class="mini primary">Show</span><span class="mini outline">Download requests (CSV)</span><span class="mini outline">Download donors (CSV)</span></div>
<div class="panels">{small("By status", [("Looking for donors", 5), ("Donor found", 8), ("Fulfilled", 8), ("Cancelled", 1)])}
{small("By blood type", [("O+", 9), ("A+", 5), ("B+", 4), ("O-", 2), ("AB+", 2)])}
{small("By hospital", [("Sample General Hospital", 14), ("Sample City Blood Bank", 8)])}</div>''')))
    return ADMIN_CSS
