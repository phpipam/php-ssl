# Troubleshooting

## Installation

### "Config file missing" on first load

`config/config.php` does not exist. Copy `config/config.dist.php` to `config/config.php` and fill in your database credentials before loading the app.

### Installer redirects to itself repeatedly

The installer checks the DB connection. Verify:
- The DB host, user, password, and database name in `config/config.php` are correct
- The MySQL/MariaDB server is running and reachable from the web server
- The DB user has `ALL` privileges on the database

### Blank page or HTTP 500 after install

Enable debugging temporarily to see the error:

```php
$debugging = true;
```

Remember to set it back to `false` afterwards.

### "An unexpected error occurred" with an error reference

All PHP errors, warnings and uncaught exceptions are logged by `functions/error_handler.php` to `logs/error-YYYY-MM-DD.log` (one JSON line per error; directory configurable with `$error_log_dir` in `config/config.php`). Fatal errors show the user an error reference such as `E-20261221-3F9A12BC`; find the details with:

```bash
grep E-20261221-3F9A12BC logs/error-*.log
```

The log contains the error type, message, file, line, stack trace (no arguments), request method, URL path, GET parameter names (not values) and user id. Repeated identical warnings are logged once per request. With `$debugging = true` the error details are also shown on screen.

The directory must be writable by the web server and the cron user (e.g. `chgrp nginx logs && chmod 2770 logs`); if it is not, entries go to PHP's own `error_log`. Log files are not rotated or deleted automatically.

---

## Missing dependencies

The **System Health** banner (visible to all logged-in users) shows a "Missing dependencies" warning if any of the following are missing:

| Check | Dependency |
|---|---|
| class `NetDNS2\Client` (composer autoloader) | Net_DNS2 |
| class `PHPMailer\PHPMailer\PHPMailer` (composer autoloader) | PHPMailer |
| `assets/testssl/testssl.sh/testssl.sh` | testssl.sh |
| `functions/assets/GoogleAuthenticator/GoogleAuthenticator.php` | GoogleAuthenticator (bundled in the repository) |

Fix with (from the application root):

```bash
composer install --no-dev
```

---

## Scanning

### "Threading is required for scanning certificates"

The `pcntl` PHP extension is missing or disabled. Install it:

```bash
# Debian/Ubuntu
apt install php8.3-pcntl

# RHEL/CentOS
yum install php-process
```

Verify it is loaded:

```bash
php -m | grep pcntl
```

### Hosts show "Unresolved" IP

The web server user cannot resolve DNS for the hostname. Check:
- `/etc/resolv.conf` is correctly configured
- The hostname is reachable from the server
- If the host is internal, consider using a [remote scanning agent](../features/agents.md)

### Certificate fetch fails with SSL error

Common causes:
- The server is only reachable on a non-standard port — check the port group assignment for the zone
- A firewall blocks outbound connections on port 443 from the web server
- The remote server requires SNI and the PHP `openssl` extension version is old

### Handshake failure on servers with a post-quantum certificate

`ssl/tls alert handshake failure` for a server with an ML-DSA certificate means that the client did not offer ML-DSA signatures. This needs OpenSSL 3.5 or newer and, on RHEL and derivatives, a system crypto policy that enables it. Check with:

```bash
update-crypto-policies --show    # e.g. DEFAULT:PQ
openssl s_client -connect <host>:443 -servername <host> </dev/null | grep -E "signature type|Negotiated|Temp Key"
```

If this works on the command line but not in the web interface, PHP-FPM still runs with the old policy. OpenSSL settings are read when the PHP-FPM master process starts, so restart it after every policy change or OpenSSL update:

```bash
systemctl restart php-fpm
```

### Key exchange is "Not available" or unknown

The certificate was fetched, but the key exchange could not be probed. Check the requirements in [Post-Quantum Detection](../features/post-quantum.md#requirements), then rescan the host.

### Cron doesn't run

1. Confirm the system crontab entry exists: `crontab -l`
2. Check the cron log: `grep CRON /var/log/syslog`
3. Run manually to see output: `php /var/www/html/php-ssl/cron/cron.php`
4. Confirm the in-app schedule exists under **Scanning → Cron** for your tenant

---

## Database migrations

### Warning banner: "There are unapplied database migrations"

Apply pending migrations:

```bash
php db/migrate.php
```

Or apply them individually through the admin UI.

### Migration fails with a foreign key error

This usually means the schema is in a state inconsistent with the migration, often from a partial previous run. Check the error message for the table and column involved, then inspect the current schema:

```bash
mysql -u phpssladmin -p php-ssl -e "DESCRIBE <table>;"
```

---

## testssl.sh

### Scans stay in "Requested" state

- Confirm `assets/testssl/testssl.sh/testssl.sh` exists (`composer install --no-dev`)
- Confirm `cron/cron.php` is running — testssl scans are picked up on every cron run
- Check for errors in the scan record via the testssl detail page

### testssl.sh fails on FreeBSD

Mount `fdescfs`:

```
fdescfs   /dev/fd   fdescfs   rw   0   0
```

Add to `/etc/fstab` and run `mount /dev/fd`.

---

## Email notifications

### No emails sent after certificate change

1. Verify SMTP settings in `config/config.php` (or the tenant's config overrides)
2. Check that the tenant has at least one recipient configured under **Tenants → Edit**
3. Run `update_certificates` manually and check for mail-related PHP errors: `php cron/cron.php 1 update_certificates`
4. Confirm the host is not muted (mute icon in the zone host list)

---

## PHP version

A runtime warning is shown to all users if PHP < 8.0 is detected. The server requires PHP 8.0+; PHP 8.3 is the recommended version. Check your active version:

```bash
php --version
```

If multiple PHP versions are installed, ensure the CLI version matches the web server version.
