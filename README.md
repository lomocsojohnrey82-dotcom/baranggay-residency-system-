# Barangay Residency System

A web application that lets residents register, request barangay certificates online, and track their status, while barangay staff review and process those requests from an admin panel.

**Stack:** HTML, CSS, JavaScript (front end) · PHP 8+ with PDO (back end) · MySQL / MariaDB (database)

## Features

**Residents**
- Register and log in
- Request certificates (Barangay Clearance, Certificate of Residency, Certificate of Indigency, Business Clearance)
- Track request status and admin remarks

**Admin / Staff**
- Log in to a separate admin panel
- Dashboard counts by status
- Filter requests and approve, reject, or mark as ready for pickup
- Every status change is written to an audit log (`request_logs`)

## Project structure

```
barangay-residency-system/
├── index.html          Resident portal
├── admin.html          Staff admin panel
├── css/style.css       Styles
├── js/app.js           Front-end logic (fetch calls, rendering)
├── php/config.php      DB connection and helper functions
├── php/api.php         REST-style API (all endpoints via ?action=)
├── sql/schema.sql      Database schema and seed data
├── api.http            Sample requests for every endpoint
├── PROMPT_LOG.md       Log of prompts used during development
└── README.md
```

## Database design

| Table | Purpose | Relationship |
|---|---|---|
| `users` | Login accounts (resident or admin) | 1 user → 0..1 resident |
| `residents` | Resident profile details | 1 resident → many requests |
| `certificate_types` | Catalog of certificates and fees | 1 type → many requests |
| `requests` | Certificate requests | Belongs to a resident and a type; processed by a user |
| `request_logs` | Status history | Many logs → 1 request |

## Setup (local, XAMPP / WAMP / Laragon)

1. **Copy the folder** into your web root, e.g. `C:/xampp/htdocs/barangay-residency-system`.
2. **Start** Apache and MySQL.
3. **Create the database:** open phpMyAdmin, go to the SQL tab, and run `sql/schema.sql`. It creates the database, tables, and seed data.
4. **Configure the connection** if your MySQL user or password differs from the default (`root` with an empty password). Edit `php/config.php`, or set the environment variables `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.
5. **Open the app** at `http://localhost/barangay-residency-system/`.
6. **Create an admin account:** register normally, then run this in phpMyAdmin:
   ```sql
   UPDATE barangay_residency.users SET role = 'admin' WHERE email = 'you@example.com';
   ```
7. **Open the admin panel** at `http://localhost/barangay-residency-system/admin.html`.

## Testing the API

Open `api.http` in VS Code with the REST Client extension, or import the endpoints into Postman. Run the requests in order.

## Security notes

- Passwords are hashed with `password_hash()` (bcrypt) and checked with `password_verify()`.
- All database access uses prepared statements (PDO), which prevents SQL injection.
- Output is escaped in JavaScript (`esc()`), which reduces XSS risk.
- Admin-only actions are protected on the server (`require_admin()`), not just hidden in the UI.
- Sessions are regenerated on login to prevent session fixation.

## Deployment note

PHP and MySQL need a server that runs them. Vercel is designed for JavaScript and serverless functions, so it can host the static HTML/CSS/JS but not PHP or a MySQL database. For a live URL, use a PHP host with MySQL (for example, InfinityFree, Hostinger, or a VPS). Your database then needs to be on that host, and `php/config.php` should point to it.
