DOEMS — Department Officer Election Management System

OVERVIEW
- One shared login page (login.php) for both Admin and Voter accounts.
  It only asks for an ID Number and Password — there is no separate
  admin/voter login page anymore, and no sign-up button anywhere.
- Voters are registered by an Admin, not by themselves. An admin uploads
  a .xlsx or .csv roster on the "Register Students" page
  (admin/students.php); every new student on the file gets a voter
  account with an automatically generated password, shown once right
  after the upload so the admin can hand it out.
- After logging in, a voter can go to Profile Settings
  (voter/settings.php) to change their password whenever they want, and
  to add or update their name, course, year level, and email address.
- A "Continue with Google" option sits below the Login button on the
  login page. It's fully wired up (real OAuth 2.0 login, see
  GOOGLE-LOGIN-SETUP below) — it logs a person in if their Google email
  already matches an existing admin or voter account's email.

INSTALLATION
1. Copy this DOEMS folder to:
   C:\xampp\htdocs\DOEMS
2. Start Apache in XAMPP. You do NOT need XAMPP MySQL if you already have a separate MySQL Server.
3. Make sure your MySQL Server is running.
4. Open MySQL Workbench and connect to the SAME MySQL Server used by PHP.
5. Open database/doems.sql in Workbench and run the whole script.
   (If you're upgrading an older copy of this database, config/database.php
   will automatically add the couple of new columns voters needs — you
   don't have to re-run the whole .sql file.)
6. If your MySQL root account has a password, edit config/database.php:
   $pass = "YOUR_PASSWORD";
7. Open:
   http://localhost/DOEMS/

DEMO LOGIN
Administrator (ID Number: admin):
ID Number: admin
Password: password

Voter (ID Number: student ID):
ID Number: 2411015-2
Password: password

REGISTERING STUDENTS (ADMIN)
1. Log in as an admin and go to "Register Students" in the sidebar.
2. Upload a .xlsx or .csv file with two columns: Name, then ID Number.
   A header row is fine — it's detected and skipped automatically.
3. Every new student gets a voter account with a randomly generated
   password. The passwords are shown ONCE in a table right after the
   upload — copy or print them before leaving the page, since they
   can't be retrieved again afterward.
4. You can also add one student at a time, or regenerate a lost
   password for an existing student, from the same page.
5. Give each student their ID Number + password. They log in at the
   same login.php as admins do.

VOTER LOGIN AND PROFILE
- A voter logs in with their ID Number and the password an admin gave
  them, at the same login.php as admins.
- From Profile Settings they can change their password (current
  password required) and update their name, course, year level, and
  email address at any time — this is optional, not forced.

FORGOT PASSWORD
forgot-password.php is shared by both admins and voters: enter your
ID Number, then set a new password. There's no email step in this
build, so treat it as a same-device self-service reset.

DATABASE
PHP uses PDO and connects to 127.0.0.1:3306 by default. If your
Workbench connection uses another port, change $port in
config/database.php.

Old URLs like admin/login.php, voter/login.php, admin/signup.php,
voter/signup.php, admin/forgot-password.php, and
voter/forgot-password.php still work — they just redirect to the new
shared login.php / forgot-password.php pages.

GOOGLE-LOGIN-SETUP ("Continue with Google")
The button on login.php is fully functional, but needs your own Google
OAuth credentials before it will actually sign anyone in (Google
credentials can't be shared/shipped in a template — each site needs its
own so Google can verify the exact domain making the request):
1. Go to https://console.cloud.google.com/apis/credentials
2. Create/select a project, then "Create Credentials" -> "OAuth client ID".
3. Application type: "Web application".
4. Under "Authorized redirect URIs" add:
     http://localhost/DOEMS/google-callback.php
   (swap the host/path for wherever you actually deploy this).
5. Copy the "Client ID" and "Client secret" into
   config/google_oauth.php (replace the two YOUR_... placeholders), or
   set them as GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET environment
   variables instead — that's the safer option in production.
6. That's it — clicking "Continue with Google" now sends people to
   Google, then back to google-callback.php, which logs them in IF the
   Google account's email matches the email already saved on an admin
   or voter account (Settings pages). There's still no self-signup via
   Google — accounts are still only created by an admin, on purpose,
   same as the rest of this app; Google sign-in is just a faster way
   back in for people who already have an account and an email saved.
