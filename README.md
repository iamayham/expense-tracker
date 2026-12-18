<p align="center">
  <img src="assets/icons/app-icon-192.png" width="88" alt="Expense Tracker icon">
</p>

<h1 align="center">Expense Tracker</h1>

<p align="center">
  A simple app for your money: expenses, income, bills and reminders, in English and Arabic, on phone and desktop.
</p>

<p align="center">
  <a href="https://expenses.ayhamdev.com"><b>Live app</b></a> &nbsp;·&nbsp;
  <a href="https://expenses.ayhamdev.com/auth/demo.php?start=1">Try the demo (no sign-up)</a>
</p>

<p align="center">
  <img src="docs/screenshots/desktop-dashboard-light.jpg" width="49%" alt="Dashboard, light mode">
  <img src="docs/screenshots/desktop-dashboard-dark.jpg" width="49%" alt="Dashboard, dark mode">
</p>

## Screenshots

<table>
  <tr>
    <td align="center"><img src="docs/screenshots/phone-dashboard-light.jpg" width="200" alt="Phone dashboard"><br><sub>Home</sub></td>
    <td align="center"><img src="docs/screenshots/phone-dashboard-dark.jpg" width="200" alt="Phone dashboard, dark"><br><sub>Dark mode</sub></td>
    <td align="center"><img src="docs/screenshots/phone-bills.jpg" width="200" alt="Bills on phone"><br><sub>Bills and due dates</sub></td>
    <td align="center"><img src="docs/screenshots/phone-dashboard-arabic.jpg" width="200" alt="Arabic interface"><br><sub>Arabic (right to left)</sub></td>
  </tr>
</table>

<p align="center">
  <img src="docs/screenshots/desktop-analytics.jpg" width="49%" alt="Analytics">
  <img src="docs/screenshots/desktop-bills.jpg" width="49%" alt="Bills on desktop">
</p>

The screenshots use the built-in demo account and its sample data.

## Features

- **Dashboard:** total balance, this month's income and spending, monthly budget and upcoming bills at a glance.
- **Expenses and income:** add, edit and delete entries, filter by category and date, mark expenses paid or not paid.
- **Monthly category budgets:** optional limits, progress bars, and a notification when spending reaches 80%.
- **First-use guide:** three short steps to log the first expense and income.
- **Bills with due dates:** monthly repeating bills, overdue and due-soon states, one tap to mark paid.
- **Reminders:** in-app and push notifications, plus optional bill-reminder email 3 days before a bill is due and on the day. Monthly summary email has its own setting. A GitHub Actions schedule triggers them twice a day.
- **Receipts:** attach a photo of a receipt to any expense.
- **Multiple currencies:** each entry keeps its own currency and is converted with live exchange rates.
- **Analytics:** spending by category and income vs spending for the last six months.
- **Export:** monthly report as Excel (.xlsx) or a printable PDF.
- **English and Arabic:** full right-to-left layout for Arabic.
- **Light and dark mode:** follows the phone's setting by default, or pick one in Settings.
- **Installable app (PWA):** add it to the home screen. After signing in online once, add expenses without a connection; new entries are saved on that device and automatically sync to the same account when it reconnects. Offline entries do not include receipt photos. Existing history, analytics, editing, and bill actions require a connection.
- **Demo account:** try everything with sample data, no sign-up. Demo accounts are removed after a day.
- **Accounts:** register, login, remember me and password reset by email code.

## Tech stack

| Part | Used |
| --- | --- |
| Backend | PHP 8.2, PDO with prepared statements |
| Database | MySQL / MariaDB (schema updates run automatically on connect) |
| Frontend | Server-rendered PHP templates, vanilla JavaScript, CSS |
| Charts | Chart.js |
| Notifications | Web Push (VAPID, implemented in PHP), service worker |
| Email | Brevo API for password reset codes |
| Exchange rates | open.er-api.com |
| Hosting | Hostinger (PHP and MySQL), with a Dockerfile kept for container hosts |
| Scheduling | GitHub Actions (`.github/workflows/reminders.yml`) |

## How it works

1. **Accounts and sessions:** passwords are hashed with `password_hash()`, the session ID is regenerated at login, and every form that changes data checks a CSRF token.
2. **Data:** all queries go through PDO prepared statements. `config/db.php` adds any missing tables and columns, so older databases update themselves.
3. **Shared logic:** `includes/functions.php` holds validation, balance, auth and CRUD helpers; `includes/notifications.php` handles reminders and Web Push.
4. **Pages and API:** pages live in `pages/` and `auth/`, JSON endpoints in `api/`.
5. **Reminders:** `api/cron.php` sends due-bill reminders and the monthly summary when the scheduled workflow calls it.

## Requirements
- XAMPP with Apache and MySQL running, or Docker
- PHP 8.2 recommended
- MySQL 5.7+ or MariaDB equivalent

## Quick Start (XAMPP)
1. Place the project in `htdocs/expense-tracker`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin`.
4. Create a database named `expense_tracker` if it does not already exist.
5. Import `database/schema.sql`.
6. Open the app at `http://localhost/expense-tracker/`.

### Database Config (`config/db.php`)
For XAMPP, you usually do not need environment variables.

Default values:

```env
DB_HOST=localhost
DB_PORT=3306
DB_NAME=expense_tracker
DB_USER=root
DB_PASS=
```

Also supported (optional environment variables):

```env
MYSQLHOST=localhost
MYSQLPORT=3306
MYSQLDATABASE=expense_tracker
MYSQLUSER=root
MYSQLPASSWORD=
```

You can also create a local `.env` file in the project root (see `.env.example`). The app loads it automatically.

### Brevo OTP Email Config (Forgot Password)
To send password-reset OTP codes via Brevo, set:

```env
BREVO_API_KEY=your_brevo_api_key
BREVO_SENDER_EMAIL=noreply@example.com
BREVO_SENDER_NAME=Expense Tracker
```

If `BREVO_API_KEY` is missing, OTP delivery will fail.

## Docker
Build:

```bash
docker build -t expense-tracker .
```

Run:

```bash
docker run -p 8080:80 expense-tracker
```

You still need a reachable MySQL database and correct DB environment variables.

### Push notifications (optional)

Set `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` and `VAPID_SUBJECT` to send push notifications, and `APP_URL` to the site's address. Keep these in your server's environment, never in the repository.

## Demo Account
Use this account for local testing after importing the sample database:
- Email: `demo@example.com`
- Password: `password`

On the live site, the **Try the demo** button on the login page creates a private sample account instead.

## Security Notes
- All database queries use prepared statements through PDO
- Passwords are hashed with `password_hash()`
- Login regenerates the session ID
- Mutating requests require a valid CSRF token
- Output is escaped in views

## Notes
- Default categories are shared, while custom categories belong to each user
- The sample data includes starter expenses, income entries, and categories for the demo account
- `config/db.php` contains lightweight compatibility checks so older local databases can pick up newer columns and tables automatically
