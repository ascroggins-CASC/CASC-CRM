# CoCampus

CoCampus is a self-hosted campus CRM. For a fresh install, clone the repository, configure Nginx and PHP-FPM, then finish setup in your browser.

## 1. Before you open the browser

Have a Linux server with Nginx and PHP-FPM running, an HTTPS hostname and certificate, and an **empty MariaDB database** dedicated to CoCampus. PHP 8.1 or newer needs PDO MySQL, mbstring, OpenSSL, and Argon2id support. The installer supports a database on the same server via local TCP or a Unix socket.

Have the database name and a dedicated CRM database account handy. The saved CRM account needs `SELECT`, `INSERT`, `UPDATE`, and `DELETE`. Creating the schema also needs `CREATE`, `ALTER`, and `CREATE VIEW` on that database. If the CRM account has only data permissions, supply a separate schema setup account in the wizard. Its credentials are used for setup only.

Clone the repository to the server using its Git URL.

~~~sh
git clone YOUR_REPOSITORY_URL /var/www/crm
~~~

Keep the checkout owned by the deployment account. Give the user running your existing PHP-FPM pool write access to the private storage directory only. Replace the user and group if your shared pool runs as something other than www-data.

~~~sh
sudo install -d -o www-data -g www-data -m 0700 /var/www/crm/storage
~~~

Use the existing HTTPS site and PHP-FPM socket. The [Nginx example](config/nginx.conf.example) shows the CRM routes. In the site's PHP location, after the existing FastCGI include, add:

~~~nginx
fastcgi_param CRM_STAFF_SITE 1;
fastcgi_param CRM_SETUP_INSTALLER_IP 192.0.2.10;
~~~

Replace the example IP with the exact address Nginx sees for the installer's browser. If you use a separate PHP location for setup, put the staff parameter in both locations and the installer IP only in the setup location. Do not substitute a forwarded header or a proxy's shared address for the installer IP. Keep the HTTPS parameter from the existing FastCGI include and leave the socket pointed at your current pool. Test and reload Nginx.

## 2. Finish in the browser

Open your CRM HTTPS URL. On a fresh installation it opens **Set up CoCampus**.

1. Enter the MariaDB database name and CRM account. Expand the optional settings for a Unix socket or separate schema credentials.
2. Enter your campus name and choose the first administrator’s username and password.
3. Select **Install CoCampus**. The wizard applies the database schema, creates your administrator account, and opens staff sign-in. The workspace starts without sample records or forms. It includes six delivered field groups and empty Countries, High schools, and Colleges lists. Add your own choices, import a CSV, or connect an API in Validation lists. Country and school fields use text entry until a matching list has visible choices.

If installation stops, correct the reported problem and retry from the wizard using the same checkout and database. The wizard recognizes migrations it completed. For an existing CRM installation with data, use an upgrade procedure instead of first-run setup.

To troubleshoot database access, sign in as Administrator and select **Migrations → Check database connection**. The check uses the saved connection settings and reads the migration journal without applying changes.

## 3. Configure optional features

Sign in and open **CRM Configuration** to set branding and modules or configure mail. Add staff users under **Users**, build your campus forms in **Form Editor**, and create or import choices in **Validation lists**.

Under **CRM Configuration → Site Management → Session timeouts**, set the staff inactivity limit, staff maximum session length, applicant session length, and how early to warn. Changes apply on the next sign-in.

On Linux or Windows, sign in as an Administrator over HTTPS. In **CRM Configuration → API connections**, add a connection with the actual U.S. Ethos **TEST** application key, save it, and select **Test connection**. In **Validation lists**, choose **API**, select the Colleague connection and resource, then map the code and display label and select **Save mapping & load choices**. The server needs outbound HTTPS access to the Ethos U.S. endpoint and PHP HTTPS streams (OpenSSL and allow_url_fopen). If a large directory import outlasts Nginx’s FastCGI timeout, increase that timeout before retrying. The connection key’s tenant is set by Ethos. For diagnostics from either operating system, run php scripts/ethos.php test, php scripts/ethos.php resources, or php scripts/ethos.php refresh. Add the saved connection ID after the command when using a named connection.

### Applicant portal on the shared PHP-FPM pool

To use the same HTTPS server block for staff and applicants, add `applicant` to its existing PHP allowlist and keep the FastCGI include, socket, and timeout settings. Put both flags **inside that location**, after the FastCGI include.

~~~nginx
location ~ ^/(?:index|login|logout|postal-lookup|setup|applicant)\.php$ {
    include snippets/fastcgi-php.conf;
    fastcgi_param CRM_STAFF_SITE 1;
    fastcgi_param CRM_APPLICANT_SITE 1;
    fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    fastcgi_read_timeout 120s;
}
~~~

This example includes `setup` for installations that already handle it in this allowlist. Keep a separate setup location if you have one, including its existing installer restrictions. Keep the include’s HTTPS setting and use the socket and timeout already configured for your site.

For a second hostname on this same block, add it to `server_name`, point its DNS record at the same server, and use a certificate that covers both names. If your configuration explicitly compares `$host` to `$server_name`, update the hostname check to accept both names. Both names will serve the same routes. For separate routes, use the [applicant server block example](config/nginx-applicant.conf.example) and add `fastcgi_param CRM_APPLICANT_SITE 1;` to the staff front controller’s PHP location as well so applicants appear in **People**.

Test and reload Nginx. Staff and applicant mode are enabled by Nginx, so `env[CRM_STAFF_FPM]` and `env[CRM_APPLICANT_FPM]` can be removed from the pool. Reload PHP-FPM if you removed either setting. The older pool flags are still accepted for existing deployments.

Choose [email verification](DEVELOPMENT.md#email-and-password-registration) or [Google sign-in](DEVELOPMENT.md#applicant-registration-and-google-sign-in) in the CRM. Save the full HTTPS address ending in `/applicant.php` under **CRM Configuration → Applicant sign-in → Applicant portal URL**. **Open portal** and verification emails use that address.

The current pilot supports named staff logins, shared configuration, event plans, and optional verified applicant accounts. Admissions and scholarship submissions, public recruitment intake, and password recovery are outside the pilot.

## Try the demo

Use the [local demo instructions](DEVELOPMENT.md#run-the-interface-preview) in a separate checkout. The demo includes fictional records and example forms and lists. It runs on the PHP preview server without MariaDB.

[Development and integration notes](DEVELOPMENT.md)
