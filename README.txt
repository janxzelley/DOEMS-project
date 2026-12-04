# DOEMS – Department Officer Election Management System

DOEMS is a web-based election system for the officers of the Faculty of Computing and Information Sciences (FCIS) department. An administrator prepares an election and registers eligible students, students vote online, and results are shown after the election is completed.

Built with PHP, MySQL (PDO), HTML/CSS and plain JavaScript.
Course project for IT 307 – Event-Driven Programming.

## Features

**Administrator**
- Dashboard with totals, turnout of the ongoing election, and recently added voters
- Student roster: upload a `.xlsx` or `.csv` file, or add one student at a time
- Create, edit and delete elections (Draft, Upcoming, Ongoing, Completed)
- Manage positions (maximum winners, order) and candidates (partylist, platform, photo)
- Open or close voting, monitor turnout, view results
- CSV reports: roster, registered voters, election results, voter turnout
- Notifications, profile settings, system name, and other administrator accounts

**Voter (student)**
- Account activation using Student ID, Name and Gmail that match the roster, plus an emailed 6-digit code
- Login with password or "Continue with Google"
- View elections and candidate platforms
- Cast one ballot per election (duplicate votes are blocked)
- View results once an election is Completed
- Notifications, profile and password settings

**Security and other behavior**
- Passwords stored with `password_hash`; all queries use PDO prepared statements
- Voting is saved in one database transaction; a unique key `(voter_id, position_id, election_id)` blocks duplicate votes
- Email codes expire in 5 minutes with up to 5 attempts
- Failed activation matches are limited to 10 per 15 minutes per IP address
- Password recovery through an emailed code
- Event-driven ballot processing: a `ballot.cast` event runs four server-side handlers (audit log in `logs/votes.log`, tally refresh flag, confirmation message, session record), and a client-side `ballot:cast` event has four listeners

## Requirements

- PHP 8.x with these extensions: `pdo_mysql`, `curl`, `zip`, `openssl`
- MySQL or MariaDB (InnoDB)
- Apache (for example through XAMPP)
- A Gmail account with an App Password (for sending codes), optional for local testing
- A Google OAuth client (for "Continue with Google"), optional

## Installation (local, with XAMPP)

1. Copy the project folder to `C:\xampp\htdocs\DOEMS`.
2. Start **Apache** in XAMPP. XAMPP's MySQL can be used, or a separate MySQL server.
3. Make sure your MySQL server is running.
4. Import `database/doems.sql` (MySQL Workbench or phpMyAdmin) to create the tables and demo accounts.
5. Edit `config/database.php` with your own database settings, for example:
   ```php
   $host = "127.0.0.1";
   $port = 3306;
   $db   = "doems";
   $user = "root";
   $pass = "YOUR_DB_PASSWORD";
   ```
   Make sure the database name matches the one you imported into. Some columns are added automatically when the app connects, so you do not need to re-run the SQL when upgrading.
6. Open `http://localhost/DOEMS/`.

## Configuration

Real passwords and keys must never be committed to GitHub. Use placeholders in the repository and fill in your own values locally or on the server.

| File | What to set |
| --- | --- |
| `config/database.php` | Database host, port, name, user and password |
| `config/mail.php` | Set `enabled` to `true`, and fill in `host`, `port`, `encryption`, `username`, `password` (Gmail App Password), `from_email`, `from_name` |
| `config/google_oauth.php` | `client_id`, `client_secret`, and `redirect_uri` |

**Email codes.** With mail disabled or failing, messages are written to `logs/mail.log` instead of being sent, so you can still test locally.

**Gmail.** Turn on 2-Step Verification, then create an App Password at https://myaccount.google.com/apppasswords. Use `smtp.gmail.com`, port `587`, `tls`.

**Google sign-in.**
1. Open https://console.cloud.google.com/apis/credentials and create an OAuth client ID (Web application).
2. Add the redirect URI, for example `http://localhost/DOEMS/google-callback.php`. It must match `redirect_uri` in `config/google_oauth.php` exactly.
3. Copy the Client ID and Client Secret into the config file.

Google sign-in only works for people who already have an account whose email matches their verified Google email. It does not create new accounts.

## Demo accounts

Created by `database/doems.sql`. Change or delete them before real use.

| Role | ID Number | Password |
| --- | --- | --- |
| Administrator | `admin` | `password` |
| Voter | `2411015-2` | `password` |

## How to use

1. **Administrator** logs in on the shared login page.
2. Go to Elections and create an election, then add its positions and candidates.
3. Go to Students and upload the roster (`.xlsx` or `.csv` with Student ID, Name, Gmail) or add students one by one.
4. Students open the activation page, enter their Student ID, Name and Gmail, enter the emailed code, and create a password (at least 8 characters, with a letter and a number).
5. On the Voting page, set the election to **Ongoing** so students can vote. Status changes are manual; the start and end dates do not change the status automatically.
6. Voters log in, review the candidates, and submit their ballot.
7. Set the election to **Completed**. Results then become visible to voters (administrators can view results at any time).
8. Export CSV files from the Reports page.

## Project structure

```
DOEMS/
├── index.php, login.php, activate.php, verify-otp.php
├── forgot-password.php, google-login.php, google-callback.php, logout.php
├── admin/            Administrator pages (dashboard, elections, positions,
│                     candidates, students, voting, results, reports, ...)
├── voter/            Voter pages (dashboard, candidates, vote, results, ...)
├── config/           database.php, mail.php, google_oauth.php, auth.php
├── lib/              mailer, otp, voter_verification, simple_sheet_reader,
│                     event_emitter, ballot_handlers, PHPMailer/
├── database/         doems.sql
├── assets/           css, js, icons, img, uploads/
└── logs/             mail.log, votes.log (protected by .htaccess)
```

## Database tables

`elections`, `positions`, `candidates`, `votes`, `voters`, `eligible_students`, `admins`, `settings`, `activation_attempts`

Deleting an election also deletes its positions, candidates and votes (`ON DELETE CASCADE`).

## Limitations (not implemented)

- Elections do not open or close automatically by date
- Voter eligibility is by roster, not per election
- No PDF reports
- No screen for viewing the audit log inside the system

## Author

Zyrelle Jane Louise T. Cagalawan
3rd Year, BS Information Technology, FCIS
Instructor: Jefferson S. Itaok