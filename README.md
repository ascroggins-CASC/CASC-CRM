# CoCampus

CoCampus is a self-hosted campus CRM. For a fresh install, clone the repository, configure Nginx and PHP-FPM, then finish setup in your browser.

## 1. Before you open the browser

Have a Linux server with Nginx and PHP-FPM running, an HTTPS hostname and certificate, and an **empty MariaDB database** dedicated to CoCampus. PHP 8.1 or newer needs PDO MySQL, mbstring, OpenSSL, and Argon2id support. The installer supports a database on the same server via local TCP or a Unix socket.

Have the database name and a dedicated CRM database account handy. The saved CRM account needs `SELECT`, `INSERT`, `UPDATE`, and `DELETE`. Creating the schema also needs `CREATE`, `ALTER`, and `CREATE VIEW` on that database. If the CRM account has only data permissions, supply a separate schema setup account in the wizard. Its credentials are used for setup only.

Clone the repository to the server.

~~~sh
git clone https://github.com/ascroggins-CASC/CASC-CRM.git /var/www/crm
~~~

Keep the checkout owned by the deployment account. Give the PHP-FPM worker write access to `/var/www/crm/storage` only. If you use the sample pool, create or reuse a Linux user and group named `cocampus` first, then prepare its private directories.

~~~sh
sudo install -d -o cocampus -g cocampus -m 0700 /var/www/crm/storage /var/www/crm/storage/runtime-tmp
~~~

Configure the site using the [Nginx example](config/nginx.conf.example) and [PHP-FPM pool example](config/php-fpm.conf).

- Point Nginx at `/var/www/crm/public`. Set your hostname, certificate paths, allowed staff networks, and PHP-FPM socket.
- Use your running PHP-FPM service. Add the sample pool, or adapt an existing dedicated pool so it sets `env[CRM_STAFF_FPM] = 1` and uses a writable private temp directory. Match the socket in Nginx.
- In Nginx’s `location = /setup.php` block, allow the installer’s IP and set `CRM_SETUP_KEY` to a random 32–128 character key. Use letters, numbers, underscores, or hyphens. Keep the key handy for the browser prompt.
- Test the Nginx and PHP-FPM configurations and reload both services. This is the last server configuration step for the staff install.

## 2. Finish in the browser

Open your CRM HTTPS URL. On a fresh installation it opens **Set up CoCampus**.

1. Enter the setup key from Nginx.
2. Enter the MariaDB database name and CRM account. Expand the optional settings for a Unix socket or separate schema credentials.
3. Enter your campus name and choose the first administrator’s username and password.
4. Select **Install CoCampus**. The wizard applies the schema to the empty database, initializes shared forms and lists, disables fictional sample records, and creates the administrator. It then sends you to staff sign-in and closes the setup route.

If installation stops, correct the reported problem and retry from the wizard using the same checkout and database. The wizard recognizes migrations it completed. For an existing CRM installation with data, use an upgrade procedure instead of first-run setup.

## 3. Configure optional features

Sign in and open **CRM Configuration**. From there you can set branding and modules, add staff users under **Users**, and configure and test SMTP or IMAP. No mail credentials are required for staff setup.

For a verified applicant-account pilot, configure the separate [HTTPS applicant host](config/nginx-applicant.conf.example) during server configuration and enable `CRM_APPLICANT_FPM` in its PHP pool and the staff pool. Then choose [email verification](DEVELOPMENT.md#email-and-password-registration) or [Google sign-in](DEVELOPMENT.md#applicant-registration-and-google-sign-in) in the CRM. Keep the applicant test host restricted to your test networks. Use fictional records while testing.

The current pilot supports named staff logins, shared configuration, event plans, and optional verified applicant accounts. Admissions and scholarship submissions, public recruitment intake, and password recovery are outside the pilot.

[Development, local previews, and integration notes](DEVELOPMENT.md)
