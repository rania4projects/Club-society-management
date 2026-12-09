# Club & Society Management System

Web system for student clubs: memberships, announcements, events, registration and attendance.
**Stack:** HTML5 · CSS3 · vanilla JavaScript (ES6, fetch) · PHP 8 (PDO) · MySQL — no frameworks or libraries

Prepared by: Rahaf 441500175 · Jomanah 441500089 · Rania 441500007

Repository: https://github.com/rania4projects/club-society-management

---

## How to Run

### Laragon
1. Copy the `club-management` folder to `C:\laragon\www\`.
2. Open Laragon and click **Start All** (Apache + MySQL).
3. Click **Database** (HeidiSQL) → **Open** → **File → Run SQL file…** → choose `database/club_management.sql`.
   This creates the `club_management` database, all 8 tables and the sample data (at least 10 records in every table).
4. Open `http://localhost/club-management/` in the browser.

### XAMPP
1. Copy the `club-management` folder to `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin` → **Import** → choose `database/club_management.sql` → **Go**.
4. Open `http://localhost/club-management/` in the browser.

If your MySQL user has a password, change `DB_USER` and `DB_PASS` in `config/db.php`.

> Always open the project through `http://localhost/...` (not by double-clicking an HTML file), because the pages talk to PHP.
> The project uses no external libraries. The internet is only used to load the Inter font from Google Fonts (a fallback font is shown without it).

### Test Accounts

| Role | Email | Password |
|---|---|---|
| System Administrator | admin@example.com | Admin@123 |
| Club Administrator | rahaf@example.com | Club@123 |
| Club Administrator | rania@example.com | Club@123 |
| Student | jomanah@example.com | Student@123 |
| Student | sara@example.com | Student@123 |
| Club Administrator | huda@example.com | Club@123 |
| Other students | lama, noura, reem, maha, shahad, ghada, afnan @example.com | Student@123 |

New student accounts can be created from the **Register** page.
Re-importing the SQL file resets all data to the sample data.

---

## File & Folder Structure (same as the Phase 1 presentation)

```
club-management/
├── index.html · login.html · register.html
├── student/        dashboard · clubs · events · announcements · memberships · profile (.html)
├── club-admin/     dashboard · club-info · members · events · announcements (.html)
├── system-admin/   dashboard · users · clubs · events · announcements · reports-settings (.html)
├── php/
│   ├── auth/          login.php · register.php · logout.php
│   ├── student/       clubs.php · memberships.php · events.php
│   ├── club-admin/    club.php · members.php · events.php · announcements.php
│   └── system-admin/  users.php · clubs.php · events.php · announcements.php · reports.php
├── config/db.php              MySQL + PDO connection
├── includes/
│   ├── auth.php               sessions + role-based access
│   ├── header.php             shared header (navigation for each role)
│   └── footer.php             shared footer
├── css/style.css              common responsive styling
├── js/  main.js (common JavaScript + UI components) · student.js · club-admin.js · system-admin.js
├── uploads/club-logos/        club logo uploads
└── database/club_management.sql   database structure and sample data
```

**Helper files** (support the files above, not new parts of the plan):

| File | Used for |
|---|---|
| `php/auth/session.php` | returns the logged-in user (login check on every page) |
| `php/student/profile.php` | "Manage student profile" + change password |
| `includes/api.php` | common start of every file in `php/` (JSON, session, validation) |
| `includes/functions.php` | JSON responses, activity log, settings, logo upload |
| `.htaccess` files | protect `config/`, `includes/`, `database/`, `uploads/` |

**Shared header / footer:** every HTML page has `<header id="siteHeader">` and
`<footer id="siteFooter">`; `js/main.js` loads `includes/header.php` and `includes/footer.php`
into them with `fetch()`. `header.php` builds the navigation of the user's role and refuses
the page on the server if the user is not logged in (401) or has another role (403).

**Vanilla JavaScript (no frameworks):** `fetch()` sends every request, the DOM is
updated with `document.querySelector`, and small reusable UI functions in `js/main.js`
build the dashboard numbers, upcoming events, latest announcements, the activity table
and the searchable announcements feed. No jQuery, React or other library is used.

---

## How a typical action works

1. Student clicks **Request to Join**.
2. `js/student.js` sends a `fetch()` `POST` (with the CSRF token) to `php/student/clubs.php` (`action=request`).
3. PHP checks the session, the role (`student`), the club (must be active) and existing requests.
4. A prepared statement inserts the membership with status **pending**.
5. A JSON response `{ success, message, data }` updates the page without reloading.

---

## Features

| Feature | Page | Backend |
|---|---|---|
| Register, login, logout, remember me, 30-min session timeout | login, register | `php/auth/*`, `includes/auth.php` |
| Student dashboard: numbers, next events, latest announcements | student/dashboard | `php/student/clubs.php` (action=dashboard) |
| Browse clubs + server search by name / description | student/clubs | `php/student/clubs.php` |
| Request / cancel / request again / leave a club | student/clubs, memberships | `clubs.php`, `memberships.php` |
| Register for events within capacity, registration on/off setting | student/events | `php/student/events.php` (transaction + row lock) |
| Announcements feed with search, club filter, sort | student/announcements | `php/student/clubs.php` (action=announcements) |
| Edit profile + change password | student/profile | `php/student/profile.php` |
| Club admin dashboard numbers + quick links | club-admin/dashboard | `php/club-admin/club.php` |
| Edit club info + logo upload | club-admin/club-info | `php/club-admin/club.php` |
| Approve / reject / remove members | club-admin/members | `php/club-admin/members.php` |
| Create / update / cancel / delete events, registrations, attendance | club-admin/events | `php/club-admin/events.php` |
| Announcements & activity updates: published / draft / archived | club-admin + system-admin announcements | `php/*/announcements.php` |
| Users: add, edit, roles, activate / deactivate, reset password | system-admin/users | `php/system-admin/users.php` |
| Clubs: create, approve, assign administrator, logo, activate / deactivate, delete | system-admin/clubs | `php/system-admin/clubs.php` |
| Event monitoring (registrations + attendance) | system-admin/events | `php/system-admin/events.php` |
| Dashboard + recent activity log | system-admin/dashboard | `php/system-admin/reports.php` |
| Reports (CSV download) + settings | system-admin/reports-settings | `php/system-admin/reports.php` |

Students only see **published** announcements of **active** clubs. Publishing a draft sets today's publish date.

## Security

- Passwords: `password_hash()` / `password_verify()`.
- All SQL uses **PDO prepared statements**.
- Every endpoint checks login + role on the server; club admins can only touch their own clubs.
- Input validated in JavaScript **and** again in PHP.
- Output escaped in JavaScript (`Util.esc`) to prevent XSS.
- Protected pages are checked by `includes/header.php` + `php/auth/session.php`, and every PHP file checks the role again.
- **CSRF tokens:** a random token is created for each session (`csrf_token()` in `includes/auth.php`), given to the page by `php/auth/session.php`, sent with every POST in the `X-CSRF-Token` header and checked with `hash_equals()`. A new token is made after login.
- Session cookie: HttpOnly + SameSite=Strict.
- Logo upload: image type checked by content (JPG/PNG/GIF/WEBP, max 2 MB), random file name; scripts blocked in `uploads/` by `.htaccess`.
- `config/`, `includes/`, `database/` are blocked from the browser by `.htaccess`.
- Changing the password creates a new session ID.
