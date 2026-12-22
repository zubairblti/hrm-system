# cPanel Deployment

## Upload

1. Open cPanel File Manager.
2. Go to `public_html` or the subdomain folder where the HRM should run.
3. Upload `hrm-cpanel-build.zip`.
4. Extract the zip in that folder.

## Database

1. In cPanel, open MySQL Databases.
2. Create a database, database user, and assign the user to the database with all privileges.
3. Open phpMyAdmin.
4. Select the new database.
5. Import `database/schema.sql`.
6. Copy `config.local.example.php` to `config.local.php` and update:

```php
const DB_HOST = 'localhost';
const DB_NAME = 'hrm_system';
const DB_USER = 'your_cpanel_database_user';
const DB_PASS = 'your_cpanel_database_password';
```

On localhost use `root` with an empty password, or use a dedicated MySQL user. On cPanel/live domain use the database user and password created in cPanel.

Do this before opening `login.php`. Wrong database credentials or a missing imported schema can cause an HTTP 500 error.

## PHP Version

Set the domain PHP version in cPanel to PHP 7.4 or newer. PHP 8.1 or 8.2 is recommended.

## Permissions

Set these folders writable if document or bill uploads fail:

```text
uploads
uploads/bills
uploads/policies
```

## Login

Admin login:

```text
Email: admin@example.com
Password: Admin@12345
```

Change the admin password after first login.

## Attendance Location

For browser GPS attendance, the site should run on HTTPS. Most browsers block precise location on normal HTTP domains.

## Email Notifications

Email notifications and salary slips use Gmail SMTP over STARTTLS. Update the SMTP constants in `config.local.php` with the Gmail address and an app password. Do not use the normal Gmail account password.
