# HRM System

A PHP and MySQL Human Resource Management system for managing employees, attendance, leave, payroll, hiring, expenses, policies, requests, and notifications.

## Features

- Employee profiles and role-based access
- Attendance stamping with optional office IP and location controls
- Leave requests, holidays, and working-day calculations
- Salary slips, deductions, tax calculations, payments, and email delivery
- Hiring pipeline and candidate records
- Office expenses and employee expenses
- Employee assets, warnings, comments, bonuses, appreciations, and reviews
- HR policies, document assignments, acknowledgements, and requests
- In-app notifications and email notifications
- Reports and CSV attendance export

## Requirements

- PHP 8.1 or newer
- MySQL 8 or compatible MySQL/MariaDB server
- Apache with PHP and PDO MySQL enabled
- HTTPS for browser location-based attendance in production

## Local XAMPP Setup

1. Copy the project to:

   ```text
   C:\xampp\htdocs\HRM
   ```

2. Start **Apache** and **MySQL** from the XAMPP Control Panel.

3. Open phpMyAdmin:

   ```text
   http://localhost/phpmyadmin
   ```

4. Create a database named `hrm_system`, select it, and import:

   ```text
   database/schema.sql
   ```

5. Create the local configuration file:

   ```powershell
   Copy-Item config.local.example.php config.local.php
   ```

6. Update `config.local.php` with the database and email settings. The default local database settings are:

   ```php
   const DB_HOST = 'localhost';
   const DB_NAME = 'hrm_system';
   const DB_USER = 'root';
   const DB_PASS = '';
   ```

7. Open the application:

   ```text
   http://localhost/hrm/
   ```

## Default Admin

The fresh schema creates one admin account:

```text
Email: admin@example.com
Password: Admin@12345
```

Change the password after the first login.

## Configuration and Security

- Keep all environment-specific values in `config.local.php`.
- Never commit `config.local.php`; it is excluded by `.gitignore`.
- Use a Gmail App Password for SMTP, not the normal Gmail password.
- Rotate any SMTP or database credentials that were previously exposed.
- The `database/.htaccess` file blocks direct access to SQL files.
- Use HTTPS in production, especially when location attendance is enabled.

## Production / cPanel Deployment

1. Upload the project to the required `public_html` or subdomain directory.
2. Create a MySQL database and database user in cPanel.
3. Import `database/schema.sql` into the new database.
4. Copy `config.local.example.php` to `config.local.php`.
5. Set the cPanel database credentials, production `APP_URL`, and SMTP App Password in `config.local.php`.
6. Use PHP 8.1 or newer and make `uploads`, `uploads/bills`, and `uploads/policies` writable if uploads are required.

## Project Structure

```text
config.php                 Shared application logic and helpers
config.local.php           Local/private configuration (do not commit)
config.local.example.php   Safe configuration template
database/schema.sql        Fresh database schema and admin seed
assets/css/styles.css      Application styles
assets/js/app.js           Shared browser-side behavior
includes/                  Shared header, footer, and export helpers
uploads/                   Uploaded bills and policy documents
```

## Troubleshooting

- **Database connection failed:** verify `config.local.php`, MySQL status, and database credentials.
- **Login failed:** confirm the email/password and check that the employee is Active.
- **Location is unavailable:** use HTTPS and allow browser location permissions.
- **Upload failed:** verify write permissions for the relevant `uploads` folder.
