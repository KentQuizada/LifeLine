# LifeLine demo script

For the hands-on evaluation. About 10 minutes. The same steps run automatically in
`lifeline/tests/Feature/DemoScriptTest.php`, so a passing test suite means this script has no server errors.

## Before the demo

1. Start **MySQL** in the XAMPP Control Panel.
2. Reset the database to the demo data (this deletes everything in the `lifeline` database):
   ```
   cd lifeline
   php artisan migrate:fresh --seed
   ```
3. Start the app: `php artisan serve` and open http://127.0.0.1:8000.
4. Emails are written to `lifeline/storage/logs/laravel.log` (`MAIL_MAILER=log`). To show real emails, set the
   team's SMTP or Mailtrap details in `lifeline/.env`. Demo addresses (`@lifeline.test`) never get alert emails.

Every demo account uses the password `password` on a laptop.

**Live site instead of a laptop:** https://lifeline-seven-tau.vercel.app. Online, the demo accounts use the private
`SEED_PASSWORD`, and the database cannot be reset with one command. So **do not press "Record donation" while
rehearsing online**: it starts Demo Donor's 3-month waiting period, so they stop getting matched, and a donation
recorded from a request cannot be deleted. Keep the laptop ready as a backup.

| Account | Email | Role |
|---|---|---|
| Demo Requester | requester@lifeline.test | requester |
| Demo Donor | donor@lifeline.test | verified O- donor near Manuel J. Santos Hospital |
| Pending Donor | pending@lifeline.test | donor waiting for verification |
| LifeLine Admin | admin@lifeline.test | administrator |

Open two browser windows (one normal, one private) so the requester and the donor can stay logged in at the same time.
Use the browser's phone view (F12 → device toolbar, 375 px) to show the mobile design.

## 1. Requester asks for blood (window A)

1. Log in as **requester@lifeline.test**. Show the Home screen and the bottom navigation
   (**Home · Map · SOS · Alerts · Profile**).
2. **Map** tab (live Google map, DEC-030): red pins are hospitals with blood requests ("Needs O+, A-"), white pins
   are donor areas labelled by blood type ("O+ ×2"). Tap a pin for details. Tip: when the Map is open in a second
   window (for example window B after the donor logs in), a new request appears on it by itself within 30 seconds.
3. **SOS** tab: blood type **AB+**, 2 units, **Critical**, hospital **Manuel J. Santos Hospital**, patient name. Submit.
4. The Request sent screen shows the **reference number** (format `LL-YYMMDD-XXXXXX`). Copy it.
   The page lists the potential donors (waiting for reply). Each one shows only "Potential donor", a blood type and a
   rounded distance: no name or number until the donor accepts. Read the medical disclaimer.

## 2. Track without logging in

1. In any window, open **/track** and paste the reference number: status and history appear, with no patient details.
2. Try a wrong reference (`LL-000000-AAAAAA`) and a malformed one (`hello`) to show the error messages.

## 3. Donor answers (window B)

1. Log in as **donor@lifeline.test**. The **Alerts** tab has a red badge: "Critical request: AB+ blood needed".
2. Open the alert → **Requests for you** → **Accept**. The requester's name and mobile number are now visible to the donor.
3. Back in Alerts, press **Mark all as read**: the badge disappears.
4. **Profile → Edit profile**: show the approximate location (**Use my current location**, or choose the hospital nearest
   to you; kept at about 1 km), the location sharing switch, and the email notifications switch.

## 4. Requester sees the match (window A)

1. Refresh the request page: status **Donor found**, and the donor's name, mobile number, Call and SMS buttons appear.
   The Alerts badge updates by itself within a minute (no refresh needed).
2. The Alerts tab shows "Donor match found!".
3. Press **View donor** (design D3 donor profile): blood type, donations, distance from the hospital, Call and SMS.
   Press **Record donation**: the donation goes into the donor's history and the donor gets a "Thank you" alert.
4. Back on the request page, press **Mark fulfilled**.
5. Optional: show that a donor who accepted can press **I can no longer donate** on Requests for you (before a donation
   is recorded); the request goes back to "Looking for donors" and the requester is told.

## 5. Administrator (window B, log out first)

1. Log in as **admin@lifeline.test**. The **Dashboard** shows number cards and three charts.
2. **Verify donors**: verify **Pending Donor**. On a verified donor's page, **Suspend** stops them from being matched
   (**Verify again** undoes it).
3. **Requests**: search by the reference number from step 1, open a different request that is still "Looking for donors",
   and change its status to **Expired** with a reason. The status history shows the admin's name and reason, and the
   requester gets an alert.
4. **Hospitals**: add a hospital, edit it, and show that a hospital with requests cannot be deleted.
5. **Reports**: choose a date range, download the requests CSV and open it in Excel.

## Extra points to show

- Open a page that does not exist (for example /hello): LifeLine's own "Page not found" page.
- Turn on airplane mode after one visit: pages show LifeLine's "You are offline" page instead of the browser error.

## If something goes wrong

- "SQLSTATE[HY000] [2002]": MySQL is not running. Start it in XAMPP.
- Login fails for a demo account: run `php artisan migrate:fresh --seed` again. Online, check that you used
  `SEED_PASSWORD`.
- The donor gets no alert: Demo Donor may have donated in the last 3 months. On the laptop, reseed. Online, switch to
  the laptop.
