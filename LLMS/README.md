# Lemuel Learning Management System (LLMS)

Native PHP and MySQL application for XAMPP, with the student/teacher portal at `/LLMS` and an independently authenticated admin portal at `/LLMS_admin`.

## Setup on XAMPP

1. Keep the main project in `C:\xampp\htdocs\LLMS` and the separate admin project in `C:\xampp\htdocs\LLMS_admin`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Import `LLMS\schema.sql` in phpMyAdmin. It creates `llms_db` and the normalized user, course, lesson, assignment, enrollment, submission, calendar, attendance, and announcement tables.
4. The default database connection is `127.0.0.1`, database `llms_db`, user `root`, and an empty password. Override with `LLMS_DB_HOST`, `LLMS_DB_NAME`, `LLMS_DB_USER`, and `LLMS_DB_PASSWORD` environment variables when needed.
5. Create the first admin from a Windows command prompt (do not run this script in a browser):

   ```bat
   set LLMS_ADMIN_NAME=LLMS Administrator
   set LLMS_ADMIN_EMAIL=admin@example.com
   set LLMS_ADMIN_PASSWORD=replace-with-a-strong-password
   C:\xampp\php\php.exe C:\xampp\htdocs\LLMS_admin\create_admin.php
   ```

6. Visit `http://localhost/LLMS_admin` to manage accounts. Student and teacher accounts are created from User Management. Students and teachers sign in at `http://localhost/LLMS`.

The main portal uses the `LLMS_USER` session cookie scoped to `/LLMS`; admin authentication uses a separate `LLMS_ADMIN` cookie scoped to `/LLMS_admin`. Both use the same users table but verify distinct roles.

## Features

- Role-specific student and teacher dashboards, mobile bottom navigation, instructor profiles, lesson planning, attendance and grades.
- Teacher course content management for lessons and assignments, enrolled student lists, submission grading, and PDF/DOC/DOCX attachment validation.
- Admin dashboard and user CRUD with server-filtered search and pagination.
- Search and pagination on course, student, assignment, submission, and user tables.
- Assignment deadlines are stored as `due_date` and `due_time`, shown in the student interface, and rechecked by the server before accepting a submission.

Passwords are stored using PHP `password_hash()` / `password_verify()`. Forms use CSRF tokens and database access uses PDO prepared statements.
