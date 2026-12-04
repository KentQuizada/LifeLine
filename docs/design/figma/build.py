"""Builds LifeLine prototype screens for Figma (html.to.design plugin) in two fidelities.

python build.py  ->  lifeline-hifi.html (LifeLine design) and lifeline-lofi.html (grey wireframes),
also copied to lifeline/public/prototype/ so the live site serves them at /prototype/lifeline-hifi.html.
Every screen is a 375 x 812 frame; the plugin imports each one as its own Figma frame.
The screens follow the built system: no map, no ID upload, no Google login, Home / SOS / Alerts / Profile.
"""
from pathlib import Path

ICONS = {
    'drop': '<path d="M12 3s-6 7-6 11a6 6 0 0 0 12 0c0-4-6-11-6-11z"/>',
    'home': '<path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z"/>',
    'plus': '<path d="M12 5v14M5 12h14"/>',
    'bell': '<path d="M6 17V11a6 6 0 0 1 12 0v6l2 2H4zM10 21h4"/>',
    'user': '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    'back': '<path d="M15 5l-7 7 7 7"/>',
    'check': '<path d="M5 12l5 5 9-10"/>',
    'clock': '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'hosp': '<path d="M4 21V7l8-4 8 4v14zM12 9v6M9 12h6"/>',
    'pin': '<path d="M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    'phone': '<path d="M5 4h4l2 5-3 2a11 11 0 0 0 5 5l2-3 5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
    'mail': '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'lock': '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    'shield': '<path d="M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    'search': '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
    'chev': '<path d="M9 5l7 7-7 7"/>',
    'heart': '<path d="M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.5A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z"/>',
    'list': '<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
    'chart': '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'file': '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>',
    'cal': '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
    'eye': '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
}


def ic(name, cls=''):
    return (f'<span class="ic {cls}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
            f'stroke-linecap="round" stroke-linejoin="round">{ICONS[name]}</svg></span>')


def status(light=False):
    return f'<div class="status{" light" if light else ""}"><b>9:41</b><span>▮▮▮ ◔ ▬</span></div>'


def nav(active):
    items = [('home', 'Home'), ('plus', 'SOS'), ('bell', 'Alerts'), ('user', 'Profile')]
    out = ''
    for icon, label in items:
        if label == 'SOS':
            out += f'<div class="nav-sos">{ic("plus")}<small>SOS</small></div>'
        else:
            out += f'<div class="nav-item{" on" if label == active else ""}">{ic(icon)}<small>{label}</small></div>'
    return f'<div class="nav">{out}</div>'


def field(label, value, icon=None, hint=''):
    i = ic(icon, 'muted') if icon else ''
    h = f'<div class="hint">{hint}</div>' if hint else ''
    return f'<div class="field"><label>{label}</label><div class="input">{i}<span>{value}</span></div>{h}</div>'


def btn(text, kind='primary'):
    return f'<div class="btn {kind}">{text}</div>'


def back():
    return f'<div class="back">{ic("back")}</div>'


def steps(n, label):
    return (f'<div class="steps"><div class="bar"><i style="width:{n * 33.3}%"></i></div>'
            f'<div class="steps-row"><span class="red">STEP {n} OF 3</span><span>{label}</span></div></div>')


def types(sel=None):
    t = ''.join(f'<span class="bt{" sel" if b == sel else ""}">{b}</span>' for b in
                ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])
    return f'<div class="bt-grid">{t}</div>'


def donor_row(name, bt, meta, badge, badge_kind='wait'):
    return (f'<div class="row"><span class="blood">{bt}</span><div class="grow"><b>{name}</b>'
            f'<small>{meta}</small></div><span class="pill {badge_kind}">{badge}</span></div>')


S = []  # (code, title, html)

S.append(('A1', 'Welcome', f'''
<div class="screen hero-full">{status(True)}
  <div class="center col gap16 pad24" style="margin-top:150px">
    <div class="logo-tile">{ic("drop", "xl")}</div>
    <h1 class="white">LifeLine</h1>
    <p class="white70 center-t">Find compatible blood donors near you: fast, verified and safe.</p>
  </div>
  <div class="col gap12 pad24 bottom">{btn("Get started", "white")}{btn("I already have an account", "ghost-white")}
    <div class="dots light"><i class="on"></i><i></i><i></i></div></div>
</div>'''))

for code, kicker, title, body, art, cta, dot in [
    ('A2', 'EMERGENCY READY', 'Find blood donors in minutes',
     'No more hours of posts and calls. Send one emergency request and LifeLine alerts compatible donors near the hospital.',
     '<div class="art-circle">SOS</div>', 'Next', 1),
    ('A3', 'SMART MATCHING', 'The right donors, nearest first',
     'LifeLine checks blood type compatibility, availability and the 3-month donation interval, then lists verified donors nearest to the hospital first.',
     f'<div class="art-circle soft">{ic("drop", "xl red")}</div>', 'Next', 2),
    ('A4', 'SAVE LIVES', 'Be a hero in your community',
     'Register as a donor and get alerted when someone needs your blood type. Your exact home is never shown, and your number only after you accept.',
     f'<div class="art-circle green">{ic("heart", "xl")}</div>', 'Get started', 3)]:
    d = ''.join(f'<i{" class=on" if k == dot else ""}></i>' for k in (1, 2, 3))
    S.append((code, f'Onboarding {dot}/3', f'''
<div class="screen">{status()}<div class="art-band">{art}</div>
  <div class="pad24 col gap12"><div class="dots">{d}</div><span class="kicker">{kicker}</span><h2>{title}</h2><p class="muted">{body}</p></div>
  <div class="pad24 bottom">{btn(cta + " →")}</div>
</div>'''))

S.append(('B1', 'Register · Basic info', f'''
<div class="screen">{status()}<div class="pad24 col gap12">{back()}
  <h2>Create Account</h2><p class="muted">Join the LifeLine community and save lives</p>{steps(1, "BASIC INFO")}
  <label class="cap">I WANT TO REGISTER AS</label>
  <div class="two"><div class="role sel">{ic("drop", "red")}<b>Blood donor</b><small>I can donate blood</small></div>
    <div class="role">{ic("hosp")}<b>Requester</b><small>I need blood for a patient</small></div></div>
  <div class="two">{field("FIRST NAME", "Juan")}{field("LAST NAME", "Dela Cruz")}</div>
  {field("MOBILE NUMBER", "0917 123 4567", "phone")}{field("EMAIL ADDRESS", "juan@email.com", "mail")}
  {btn("Next")}</div></div>'''))

S.append(('B2', 'Register · Medical info', f'''
<div class="screen">{status()}<div class="pad24 col gap12">{back()}
  <h2>Medical Info</h2><p class="muted">Donors only; requesters skip this step</p>{steps(2, "MEDICAL INFO")}
  <label class="cap">BLOOD TYPE</label>{types("O+")}
  <div class="two">{field("BIRTHDATE", "05/12/2004", "cal")}{field("WEIGHT (KG)", "62")}</div>
  {field("CITY / MUNICIPALITY", "Butuan City", "pin")}
  <div class="note">{ic("clock", "red")}<span>Donors who gave blood in the last 3 months are not matched until the interval ends.</span></div>
  {btn("Next")}{btn("Back", "outline")}</div></div>'''))

S.append(('B3', 'Register · Account', f'''
<div class="screen">{status()}<div class="pad24 col gap12">{back()}
  <h2>Account &amp; Privacy</h2><p class="muted">Choose a password and review how we use your data</p>{steps(3, "ACCOUNT")}
  {field("PASSWORD", "••••••••", "lock", "At least 8 characters, with letters and numbers.")}
  {field("CONFIRM PASSWORD", "••••••••", "lock")}
  <div class="check on">{ic("check")}<span>Share my approximate location (about 1 km) so nearby requests reach me first. Optional.</span></div>
  <div class="check on">{ic("check")}<span>I agree to the <b class="red">Terms</b> and the <b class="red">Privacy Notice</b> (Data Privacy Act of 2012).</span></div>
  <div class="note">{ic("shield", "red")}<span>No ID upload: an administrator reviews new donors before they are matched.</span></div>
  {btn("Create account")}{btn("Back", "outline")}</div></div>'''))

S.append(('B4', 'Log in', f'''
<div class="screen">{status()}<div class="pad24 col gap16" style="margin-top:24px">
  <div class="logo-small">{ic("drop")}</div><h2>Welcome Back</h2><p class="muted">Log in to your LifeLine account</p>
  {field("EMAIL OR MOBILE NUMBER", "juan@email.com", "user")}{field("PASSWORD", "••••••••", "lock")}
  <div class="right-t"><b class="red small-t">Forgot password?</b></div>{btn("Log in")}
  <p class="center-t muted">Don't have an account? <b class="red">Sign up</b></p>
  <div class="link-card">{ic("search", "red")}<span>Track a blood request without logging in</span>{ic("chev", "muted")}</div>
</div></div>'''))

S.append(('B5', 'Verify email', f'''
<div class="screen soft-bg">{status()}<div class="pad24 col gap16 center" style="margin-top:110px">
  <div class="art-circle soft sm">{ic("mail", "xl red")}</div><h2 class="center-t">Check your email</h2>
  <p class="muted center-t">We sent a verification link to <b>juan@email.com</b>. Click it to activate your account.</p>
  <div class="note">{ic("bell", "red")}<span>Not in your inbox? Check the Spam or Promotions folder.</span></div>
  {btn("Resend verification email")}{btn("Wrong email address? Change it", "outline")}<p class="muted center-t">Log out</p>
</div></div>'''))

S.append(('C1', 'Home (donor)', f'''
<div class="screen">{status(True)}<div class="hero pad24 col gap12"><small class="white70">Good morning</small><h2 class="white">Juan Dela Cruz</h2>
  <div class="stats"><div><b>O+</b><small>Blood type</small></div><div><b>3</b><small>Donations</small></div><div><b>Verified</b><small>Status</small></div></div></div>
  <div class="pad20 col gap12 lift">
  <div class="toggle-card">{ic("check")}<div class="grow"><b>Available to donate</b><small>Tap the switch to change your status</small></div><span class="switch on"><i></i></span></div>
  <div class="sos-card">{ic("plus")}<div class="grow"><b>Emergency Blood Request</b><small>Send an SOS in seconds</small></div>{ic("chev")}</div>
  <div class="menu">{ic("heart", "tile")}<div class="grow"><b>Requests for you</b><small>Emergencies that match your blood type</small></div><span class="count">2</span></div>
  <div class="menu">{ic("list", "tile")}<div class="grow"><b>My requests</b><small>Track requests you sent</small></div>{ic("chev", "muted")}</div>
  <div class="menu">{ic("cal", "tile")}<div class="grow"><b>Donation history</b><small>Last donation: Aug 12, 2026</small></div>{ic("chev", "muted")}</div>
  </div>{nav("Home")}</div>'''))

S.append(('C2', 'Requests for you', f'''
<div class="screen">{status()}<div class="pad20 col gap12"><h2>Requests for you</h2>
  <p class="muted">Nearby patients who may receive your blood type.</p>
  <div class="card col gap8"><div class="flex"><span class="blood">O+</span><div class="grow"><b>Critical · 2 units</b><small>Sample General Hospital</small></div><span class="pill crit">Critical</span></div>
    <div class="meta">{ic("pin", "muted")}<span>about 2 km away</span>{ic("clock", "muted")}<span>8 min ago</span></div>
    <div class="two">{btn("Accept", "green")}{btn("Decline", "outline")}</div></div>
  <div class="card col gap8"><div class="flex"><span class="blood">O+</span><div class="grow"><b>Urgent · 1 unit</b><small>Sample General Hospital</small></div><span class="pill ok">Accepted</span></div>
    <div class="meta">{ic("pin", "muted")}<span>about 4 km away</span>{ic("clock", "muted")}<span>Yesterday</span></div>
    <p class="small-t muted">Your number is now shared with the requester. Can't make it?</p>{btn("Withdraw", "outline")}</div>
  <p class="disclaimer">LifeLine only suggests potential donors. Final compatibility is confirmed by health professionals.</p>
  </div>{nav("Home")}</div>'''))

S.append(('C3', 'Alerts', f'''
<div class="screen">{status()}<div class="pad20 col gap12"><div class="flex"><h2 class="grow">Alerts</h2><span class="pill-outline">Mark all as read</span></div>
  <label class="cap">TODAY</label>
  <div class="alert unread">{ic("plus", "tile red-tile")}<div class="grow"><b>Critical request: O+ blood needed</b><small>Sample General Hospital needs 2 units (about 2 km from you).</small><em>8 minutes ago</em></div></div>
  <div class="alert unread">{ic("check", "tile green-tile")}<div class="grow"><b>Donor match found!</b><small>Maria Santos accepted your request LL-261204-K7QM2P. Contact info is on the request page.</small><em>1 hour ago</em></div></div>
  <label class="cap">EARLIER</label>
  <div class="alert">{ic("heart", "tile")}<div class="grow"><b>Thank you for donating!</b><small>Your donation was recorded in your history.</small><em>2 days ago</em></div></div>
  </div>{nav("Alerts")}</div>'''))

S.append(('D1', 'SOS request form', f'''
<div class="screen">{status(True)}<div class="hero short pad20 flex gap12">{back()}<div><h2 class="white">Emergency Request</h2><small class="white70">Find blood donors fast</small></div></div>
  <div class="pad20 col gap12"><label class="cap red">BLOOD TYPE NEEDED</label>{types("O+")}
  <div class="two">{field("UNITS", "2")}<div class="field"><label>URGENCY</label><div class="seg"><span class="on">Critical</span><span>Urgent</span></div></div></div>
  {field("HOSPITAL", "Sample General Hospital  ▾", "hosp")}{field("PATIENT NAME", "Ana Dela Cruz", "user")}
  {field("NOTES (OPTIONAL)", "For surgery tomorrow morning")}
  {btn("Send emergency request")}</div>{nav("")}</div>'''))

S.append(('D2', 'Request sent', f'''
<div class="screen">{status()}<div class="pad20 col gap12">
  <div class="done-card col gap8 center"><div class="ok-circle">{ic("check", "xl")}</div><h2>Request sent!</h2>
  <p class="muted center-t">Keep this reference number to track your request.</p><div class="ref">LL-261204-K7QM2P</div></div>
  <div class="card col gap8"><div class="flex"><b class="grow">O+ · 2 units · Critical</b><span class="pill wait">Looking for donors</span></div><small class="muted">Sample General Hospital</small></div>
  <label class="cap">POTENTIAL DONORS (3)</label>
  {donor_row("Potential donor", "O-", "about 2 km away", "Waiting")}
  {donor_row("Maria Santos", "O+", "about 3 km · 0917 555 0142", "Accepted", "ok")}
  {donor_row("Potential donor", "O+", "distance unknown", "Waiting")}
  {btn("Find more donors", "outline")}</div>{nav("")}</div>'''))

S.append(('D3', 'Donor profile', f'''
<div class="screen soft-bg">{status()}<div class="pad20 col gap12">{back()}
  <div class="col center gap8"><div class="avatar">MS</div><h2>Maria Santos</h2><span class="pill ok">Verified donor · accepted</span><span class="blood big">O+</span></div>
  <div class="stats light"><div><b>3 km</b><small>From hospital</small></div><div><b>4</b><small>Donations</small></div><div><b>Jun 2026</b><small>Last donation</small></div></div>
  <div class="two">{btn(ic("phone") + " Call", "green")}{btn(ic("mail") + " Message", "outline")}</div>
  <div class="card col gap8"><b>Record the donation</b><small class="muted">After Maria donates, save it to her history (counts for the 3-month interval).</small>
  {field("DATE DONATED", "12/04/2026", "cal")}{btn("Record donation")}</div></div></div>'''))

S.append(('E1', 'My profile', f'''
<div class="screen">{status(True)}<div class="hero tall col center gap8"><div class="avatar light">JD</div><h2 class="white">Juan Dela Cruz</h2>
  <small class="white70">Donor · Butuan City</small><span class="blood white-pill">O+</span></div>
  <div class="pad20 col gap12 lift">
  <div class="stats light"><div><b>3</b><small>Donations</small></div><div><b>Aug 12</b><small>Last donation</small></div><div><b>Verified</b><small>Status</small></div></div>
  <label class="cap">ACCOUNT</label>
  <div class="menu">{ic("user", "tile")}<div class="grow"><b>Edit profile</b><small>Name, mobile number, location</small></div>{ic("chev", "muted")}</div>
  <div class="menu">{ic("drop", "tile")}<div class="grow"><b>Medical info</b><small>Blood type, birthdate, weight, city</small></div>{ic("chev", "muted")}</div>
  <div class="menu">{ic("cal", "tile")}<div class="grow"><b>Donation history</b><small>3 recorded</small></div>{ic("chev", "muted")}</div>
  {btn("Log out", "outline")}</div>{nav("Profile")}</div>'''))

S.append(('F1', 'Track a request', f'''
<div class="screen">{status()}<div class="pad20 col gap12">{back()}<h2>Track a request</h2>
  <p class="muted">Enter the reference number you received. No login needed.</p>
  {field("REFERENCE NUMBER", "LL-261204-K7QM2P", "search")}{btn("Track")}
  <div class="card col gap8"><div class="flex"><b class="grow">LL-261204-K7QM2P</b><span class="pill ok">Donor found</span></div>
    <small class="muted">O+ · 2 units · Sample General Hospital</small>
    <div class="timeline"><div class="tl on"><i></i><span><b>Looking for donors</b><small>Dec 4, 9:12 AM</small></span></div>
    <div class="tl on"><i></i><span><b>Donor found</b><small>Dec 4, 10:05 AM</small></span></div>
    <div class="tl"><i></i><span><b>Fulfilled</b><small>Waiting</small></span></div></div></div>
  <p class="disclaimer">This page shows the request status only. Patient and contact details are never shown.</p>
  </div></div>'''))

from admin_screens import add_admin_screens  # noqa: E402
ADMIN_CSS = add_admin_screens(S, ic, status, btn, field)

BASE_CSS = '''
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--canvas);font-family:var(--font);color:var(--ink);padding:48px}
.board-title{font-size:40px;font-weight:800;margin-bottom:8px}.board-sub{color:var(--muted);margin-bottom:40px;font-size:16px}
.board{display:flex;flex-wrap:wrap;gap:48px 40px}
.frame-wrap{display:flex;flex-direction:column;gap:12px}.frame-label{font-size:13px;font-weight:700;letter-spacing:1.5px;color:var(--muted);text-transform:uppercase}
.screen{position:relative;width:375px;height:812px;overflow:hidden;background:var(--bg);border-radius:var(--radius);box-shadow:var(--shadow);display:flex;flex-direction:column}
.status{height:44px;display:flex;justify-content:space-between;align-items:center;padding:0 24px;font-size:14px;color:var(--ink);flex-shrink:0}
.status.light{color:#fff;position:absolute;top:0;left:0;right:0;z-index:2}
.pad24{padding:0 24px}.pad20{padding:0 20px}.col{display:flex;flex-direction:column}.flex{display:flex;align-items:center}
.gap8{gap:8px}.gap12{gap:12px}.gap16{gap:16px}.grow{flex:1;display:flex;flex-direction:column;gap:2px;min-width:0}
.center{align-items:center}.center-t{text-align:center}.right-t{text-align:right}.bottom{margin-top:auto;padding-bottom:32px}
h1{font-size:40px;font-weight:800}h2{font-size:24px;font-weight:800;line-height:1.2}
p{font-size:14px;line-height:1.5}small{font-size:12px;color:var(--muted)}b{font-weight:700}
.muted{color:var(--muted)}.small-t{font-size:12px}.red{color:var(--red)}.white{color:#fff}.white70{color:rgba(255,255,255,.8)}
.ic{display:inline-flex;width:20px;height:20px;flex-shrink:0}.ic svg{width:100%;height:100%}.ic.xl{width:44px;height:44px}
.ic.muted{color:var(--muted)}.ic.red{color:var(--red)}
.ic.tile{width:40px;height:40px;padding:10px;border-radius:12px;background:var(--soft);color:var(--red)}
.ic.red-tile{background:var(--red);color:#fff}.ic.green-tile{background:var(--green-soft);color:var(--green)}
.hero-full{background:var(--hero)}.hero{background:var(--hero);padding-top:56px;padding-bottom:28px}
.hero.short{padding-top:52px;padding-bottom:20px}.hero.tall{padding:52px 20px 22px}.lift{margin-top:-8px;padding-top:16px}
.logo-tile{width:88px;height:88px;border-radius:24px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;color:#fff}
.logo-small{width:56px;height:56px;border-radius:16px;background:var(--hero);display:flex;align-items:center;justify-content:center;color:#fff}
.btn{height:50px;border-radius:14px;display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;font-size:15px;width:100%}
.btn.primary{background:var(--red-grad);color:#fff;box-shadow:var(--btn-shadow)}.btn.white{background:#fff;color:var(--red)}
.btn.ghost-white{border:1.5px solid rgba(255,255,255,.6);color:#fff}.btn.outline{border:1.5px solid var(--line);color:var(--ink);background:var(--bg)}
.btn.green{background:var(--green);color:#fff}
.dots{display:flex;gap:6px}.dots i{width:8px;height:8px;border-radius:4px;background:var(--line)}.dots i.on{width:24px;background:var(--red)}
.dots.light{justify-content:center}.dots.light i{background:rgba(255,255,255,.4)}.dots.light i.on{background:#fff}
.art-band{height:300px;background:var(--soft);display:flex;align-items:center;justify-content:center;margin-bottom:24px}
.art-circle{width:150px;height:150px;border-radius:75px;background:var(--red-grad);color:#fff;font-size:36px;font-weight:800;display:flex;align-items:center;justify-content:center;box-shadow:var(--btn-shadow)}
.art-circle.soft{background:var(--bg);box-shadow:var(--shadow)}.art-circle.green{background:var(--green);color:#fff}.art-circle.sm{width:110px;height:110px}
.kicker{align-self:flex-start;font-size:11px;font-weight:800;letter-spacing:1px;color:var(--red);background:var(--soft);padding:4px 10px;border-radius:999px}
.back{width:40px;height:40px;border-radius:12px;border:1.5px solid var(--line);display:flex;align-items:center;justify-content:center;background:var(--bg)}
.steps{display:flex;flex-direction:column;gap:6px}.bar{height:4px;background:var(--line);border-radius:2px}.bar i{display:block;height:4px;background:var(--red);border-radius:2px}
.steps-row{display:flex;justify-content:space-between;font-size:11px;font-weight:700;color:var(--muted)}
.cap{font-size:11px;font-weight:800;letter-spacing:1px;color:var(--muted)}
.two{display:flex;gap:12px}.two>*{flex:1}
.role{border:1.5px solid var(--line);border-radius:16px;padding:14px;display:flex;flex-direction:column;align-items:center;gap:4px;text-align:center}
.role.sel{border:2px solid var(--red);background:var(--soft)}
.field{display:flex;flex-direction:column;gap:6px}.field label{font-size:11px;font-weight:800;letter-spacing:.8px;color:var(--muted)}
.input{height:48px;border:1.5px solid var(--line);border-radius:12px;display:flex;align-items:center;gap:10px;padding:0 14px;font-size:14px;background:var(--bg)}
.hint{font-size:11px;color:var(--muted)}
.bt-grid{display:flex;flex-wrap:wrap;gap:8px}.bt{width:72px;height:44px;border:1.5px solid var(--line);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:700}
.bt.sel{background:var(--red);border-color:var(--red);color:#fff}
.note{display:flex;gap:10px;align-items:flex-start;background:var(--soft);border-radius:12px;padding:12px;font-size:12px;line-height:1.45}
.check{display:flex;gap:10px;align-items:flex-start;font-size:12px;line-height:1.45}.check .ic{width:20px;height:20px;border-radius:6px;padding:3px;background:var(--red);color:#fff}
.link-card{display:flex;align-items:center;gap:10px;border:1.5px dashed var(--line);border-radius:14px;padding:14px;font-size:13px}.link-card span{flex:1}
.soft-bg{background:var(--soft)}
.stats{display:flex;gap:10px}.stats div{flex:1;background:rgba(255,255,255,.16);border-radius:14px;padding:12px;display:flex;flex-direction:column;gap:2px;color:#fff}
.stats div b{font-size:18px}.stats div small{color:rgba(255,255,255,.8)}
.stats.light div{background:var(--bg);color:var(--ink);box-shadow:var(--shadow-sm);text-align:center}.stats.light div small{color:var(--muted)}
.toggle-card{display:flex;align-items:center;gap:12px;background:var(--green);color:#fff;border-radius:16px;padding:16px}.toggle-card small{color:rgba(255,255,255,.85)}
.switch{width:46px;height:26px;border-radius:13px;background:var(--line);padding:3px;display:flex}.switch i{width:20px;height:20px;border-radius:10px;background:#fff}
.switch.on{background:rgba(255,255,255,.4);justify-content:flex-end}.menu .switch.on{background:var(--green)}
.sos-card{display:flex;align-items:center;gap:12px;background:var(--red-grad);color:#fff;border-radius:16px;padding:18px;box-shadow:var(--btn-shadow)}.sos-card small{color:rgba(255,255,255,.85)}
.menu{display:flex;align-items:center;gap:12px;background:var(--bg);border:1px solid var(--line);border-radius:16px;padding:12px 14px}
.count{min-width:24px;height:24px;border-radius:12px;background:var(--red);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center}
.nav{position:absolute;left:0;right:0;bottom:0;height:76px;background:var(--bg);border-top:1px solid var(--line);display:flex;align-items:center;justify-content:space-around;padding-bottom:10px}
.nav-item{display:flex;flex-direction:column;align-items:center;gap:3px;color:var(--muted)}.nav-item.on{color:var(--red)}.nav-item small{color:inherit;font-size:11px}
.nav-sos{display:flex;flex-direction:column;align-items:center;gap:3px;margin-top:-26px}.nav-sos .ic{width:54px;height:54px;padding:14px;border-radius:18px;background:var(--red-grad);color:#fff;box-shadow:var(--btn-shadow)}
.nav-sos small{font-size:11px}
.card{background:var(--bg);border:1px solid var(--line);border-radius:16px;padding:14px;box-shadow:var(--shadow-sm)}
.blood{min-width:44px;height:44px;padding:0 6px;border-radius:12px;background:var(--red);color:#fff;font-weight:800;display:flex;align-items:center;justify-content:center;margin-right:12px}
.blood.big{min-width:64px;height:36px;border-radius:18px;margin:0}.white-pill{background:#fff;color:var(--red);height:32px;border-radius:16px;margin:0}
.pill{font-size:11px;font-weight:700;padding:4px 10px;border-radius:999px;white-space:nowrap}
.pill.wait{background:var(--yellow-soft);color:var(--yellow-ink)}.pill.ok{background:var(--green-soft);color:var(--green)}.pill.crit{background:var(--soft);color:var(--red)}
.pill-outline{font-size:12px;font-weight:700;color:var(--red);border:1.5px solid var(--red);border-radius:999px;padding:6px 12px}
.meta{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--muted)}.meta .ic{width:16px;height:16px}
.disclaimer{font-size:11px;color:var(--muted);line-height:1.5}
.alert{display:flex;gap:12px;background:var(--bg);border:1px solid var(--line);border-radius:16px;padding:14px}.alert.unread{border-left:4px solid var(--red)}
.alert em{font-size:11px;color:var(--muted);font-style:normal}
.seg{height:48px;border:1.5px solid var(--line);border-radius:12px;display:flex;padding:4px;gap:4px}.seg span{flex:1;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700}
.seg span.on{background:var(--red);color:#fff}
.done-card{background:var(--green-soft);border-radius:20px;padding:20px}.ok-circle{width:72px;height:72px;border-radius:36px;background:var(--green);color:#fff;display:flex;align-items:center;justify-content:center}
.ref{font-family:Consolas,monospace;font-weight:800;font-size:18px;color:var(--red);background:var(--bg);border:1.5px dashed var(--red);border-radius:12px;padding:10px 16px;letter-spacing:1px}
.row{display:flex;align-items:center;background:var(--bg);border:1px solid var(--line);border-radius:14px;padding:10px 12px}
.avatar{width:84px;height:84px;border-radius:26px;background:var(--red-grad);color:#fff;font-size:28px;font-weight:800;display:flex;align-items:center;justify-content:center}
.avatar.light{background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.5)}
.timeline{display:flex;flex-direction:column;gap:10px;margin-top:4px}.tl{display:flex;gap:10px;align-items:flex-start}
.tl i{width:14px;height:14px;border-radius:7px;border:2px solid var(--line);margin-top:3px}.tl.on i{background:var(--green);border-color:var(--green)}
.tl span{display:flex;flex-direction:column}
.tabs{display:flex;gap:6px}.tabs span{font-size:12px;font-weight:700;color:rgba(255,255,255,.8);padding:6px 10px;border-radius:999px}.tabs span.on{background:#fff;color:var(--red)}
'''

THEMES = {
    'hifi': {
        'title': 'LifeLine · High-fidelity prototype',
        'sub': 'Phone screens for donors and requesters, laptop screens for the admin, all matching the built system. 375 × 812 frames. Import with the html.to.design plugin.',
        'font_link': '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">',
        'vars': ''':root{--font:'Poppins',Arial,sans-serif;--canvas:#F4F4F7;--bg:#FFFFFF;--ink:#1F1F29;--muted:#6B6B78;--line:#E6E6EC;
--red:#D32F2F;--red-grad:linear-gradient(135deg,#E53935 0%,#C62828 100%);--hero:linear-gradient(160deg,#E53935 0%,#B71C1C 100%);
--soft:#FFF1F1;--green:#2E9D4F;--green-soft:#E6F6EB;--yellow-soft:#FFF4D6;--yellow-ink:#8A6100;--radius:36px;
--shadow:0 20px 50px rgba(31,31,41,.14);--shadow-sm:0 4px 14px rgba(31,31,41,.06);--page:#F6F6F8;--radius-desk:16px;--btn-shadow:0 8px 20px rgba(211,47,47,.28)}''',
        'extra': '',
    },
    'lofi': {
        'title': 'LifeLine · Low-fidelity wireframes',
        'sub': 'Grey wireframes of the same screens: layout and content only (phone 375 × 812, laptop 1280 × 800).',
        'font_link': '',
        'vars': ''':root{--font:Arial,Helvetica,sans-serif;--canvas:#FFFFFF;--bg:#FFFFFF;--ink:#333333;--muted:#8A8A8A;--line:#BDBDBD;
--red:#555555;--red-grad:#666666;--hero:#9E9E9E;--soft:#EEEEEE;--green:#757575;--green-soft:#E6E6E6;--yellow-soft:#EEEEEE;
--yellow-ink:#555555;--radius:4px;--page:#FFFFFF;--radius-desk:4px;--shadow:none;--shadow-sm:none;--btn-shadow:none}''',
        # wireframe look: icons become placeholder squares, artwork becomes crossed boxes, everything flat
        'extra': '''.screen{border:2px solid #333}.ic svg{opacity:0}.ic{background:#CFCFCF;border-radius:3px}
.ic.tile,.ic.red-tile,.ic.green-tile{background:#CFCFCF}.art-circle,.logo-tile,.ok-circle,.avatar{background:#E0E0E0!important;color:#9E9E9E!important;border:2px dashed #9E9E9E;font-size:14px}
.art-circle .ic,.logo-tile .ic,.ok-circle .ic{background:transparent}.blood{background:#BDBDBD}.white-pill{background:#fff;color:#555}
.desk{border:2px solid #333}.tile,.panel,.tbl,.slide,.mini,.bt-chip,.btn,.card,.menu,.row,.input,.role,.alert,.bt,.seg,.note,.toggle-card,.sos-card,.link-card,.done-card,.back,.stats div{border-radius:4px!important}
h1,h2,b{font-weight:700}''',
    },
}

for key, th in THEMES.items():
    frames = ''.join(
        f'<div class="frame-wrap"><div class="frame-label">{code} · {title}</div>{html}</div>' for code, title, html in S)
    doc = f'''<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{th["title"]}</title>{th["font_link"]}
<style>{th["vars"]}{BASE_CSS}{ADMIN_CSS}{th["extra"]}</style></head>
<body><div class="board-title">{th["title"]}</div><div class="board-sub">{th["sub"]}</div>
<div class="board">{frames}</div></body></html>'''
    out = Path(__file__).with_name(f'lifeline-{key}.html')
    out.write_text(doc, encoding='utf-8')
    # Also served by the live app at /prototype/..., so Figma's html.to.design plugin can import it by URL.
    hosted = Path(__file__).resolve().parents[3] / 'lifeline' / 'public' / 'prototype' / out.name
    hosted.parent.mkdir(exist_ok=True)
    hosted.write_text(doc, encoding='utf-8')
    print(out.name, len(S), 'screens', len(doc), 'bytes')
