# Multi-Tenancy

php-ssl is a multi-tenant application. Every piece of user data is scoped to a tenant, and tenants are isolated from one another.

---

## Tenant identification

Tenants are identified in URLs by their `href` slug (e.g. `/admins/`), not their numeric `id`. The slug is set when the tenant is created and used to construct all links within the application.

The `tenants` table is the top of the ownership hierarchy:

```
tenants → zones → hosts → certificates
```

All primary tables (`zones`, `hosts`, `certificates`, `users`, `agents`, `cas`, `csrs`, `testssl`) carry a `t_id` (tenant ID) column. All queries are scoped to `$user->t_id` unless the user is an admin.

---

## User roles

User permission levels are stored in `users.permission`. Each level includes the ones below it.

| Level | Name |
|---|---|
| 0 | No access |
| 1 | Read |
| 2 | Read / Write |
| 3 | Read / Write / Admin |

Users of a system admin tenant (`$user->admin == "1"`, set by the tenant's `admin` flag, separate from `permission`) are given level 4, *System Admin*, at runtime. They can see and manage all tenants.

### Required level per action

| Level | Actions |
|---|---|
| 1 | View zones, hosts, certificates, CAs, CSRs, logs and scan reports; download public certificates and chains |
| 2 | Add and import hosts; assign a port group or extra recipients; ignore or mute a host; refresh a host certificate; assign a certificate to a host; import a certificate (optionally with its key); request, retest, cancel and delete testSSL scans; test a remote agent |
| 3 | Create, edit, delete and truncate zones; delete hosts; refresh a whole zone; AXFR sync and test; nmap scans; delete certificates; view, export, download, upload and remove private keys; manage CAs; generate, import, sign, reject and delete CSRs and upload signed certificates; manage CSR templates; manage users, agents, port groups, ignored issuers, cron jobs and domains; view logged object changes |
| System admin | Manage tenants; roll back changes; truncate logs; apply database migrations and structure fixes; impersonate users |

For a domain with a stored AD bind password, only a system admin can change the domain controllers, port or SSL/TLS settings, because the password is sent to that destination.

---

## Access checks in endpoints

Every file under `route/ajax/` and `route/modals/` is reachable by URL, so each one has to protect itself. Disabling a button in the interface is not a check. An endpoint which reads or changes a record needs all of these:

1. **Session** — `$User->validate_session(...)`.
2. **Permission level** — `$User->validate_user_permissions($level, true)` for modals and submit handlers. JSON endpoints can test `$User->get_user_permissions($level)` and answer with HTTP 403.
3. **Tenant ownership of the record** — `$User->validate_tenant()` only verifies the tenant *named in the request*. It says nothing about the record addressed by id, so compare the record's `t_id` (for hosts: the `t_id` of the host's zone) with the user's tenant, or fetch it with `t_id` in the query. Also verify related ids, e.g. that a host belongs to the zone.
4. **Private zone** — `$Zones->has_zone_access($zone)` or `$Zones->has_zone_id_access($zone_id)` for anything in a zone (see below).

Select records by primary key. Values such as a certificate serial number are not unique across zones and tenants.

```php
$cert = $user->admin == "1"
    ? $Database->getObjectQuery("SELECT * FROM certificates WHERE id = ?", [$cert_id])
    : $Database->getObjectQuery("SELECT * FROM certificates WHERE id = ? AND t_id = ?", [$cert_id, $user->t_id]);

if (!$cert || !$Zones->has_zone_id_access($cert->z_id)) {
    // not found
}
```

---

## Private zones

A zone can be marked as private at creation time. The `zones.private_zone_uid` column controls visibility:

| Value | Meaning |
|---|---|
| `NULL` | Public zone — visible to all users in the tenant (and admins) |
| `user.id` | Private zone — visible only to the creating user |

**Key rules:**
- Admins **cannot** see private zones belonging to other users
- The zones list shows a note when hidden private zones exist in the tenant
- Cron scripts scan private zones but send notifications only to the zone creator — tenant-wide recipients are never BCC'd on private-zone changes
- If `$log_object = false` in `config/config.php`, private zone filtering in the logs page for deleted-zone records will not work correctly

**Helpers:**

| Method | Use |
|---|---|
| `Zones::has_zone_access($zone)` | Check a zone object; `false` if there is no zone |
| `Zones::has_zone_id_access($zone_id)` | Check a record referencing a zone (e.g. a certificate); `true` if the zone does not exist |
| `Log::private_zone_filter($user)` | SQL condition for queries on the `logs` table |

**Where private zones are enforced:**
- Lists: `Zones::get_all()`, `Zones::search_zone_hosts()`, `Certificates::get_expired()`, `route/ajax/zone-hosts.php`, `route/ajax/certificates.php`
- Logs: `route/ajax/logs.php` and `Log::get_log_by_id()`
- Pages: zone and certificate details
- Zone and host actions (modals under `route/modals/zones/`)
- Certificate assignment, import, removal, download, chain download and PEM view
- Private key export, download, upload and removal for certificates
- Importing a certificate into a zone through a CSR (upload, import, signing)

**Known limits:**
- CSRs and CAs belong to the tenant, not to a zone. A CSR's private key can be downloaded by level 3 users of the tenant even if its signed certificate is in a private zone.
- A certificate with the same serial in several zones of a tenant shares one stored key when the key is uploaded, so users can reach it through any copy they have access to.
- Log entries of a private zone which has since been deleted are no longer filtered.

---

## Admin impersonation

Admins can impersonate any user. When impersonating, `$_SESSION['impersonate_original']` is set to the admin's original username.

**Impersonation blocks all private zone access** — even the impersonated user's own private zones are hidden while the session is impersonated. This prevents admins from using impersonation to read private data.

Check the flag anywhere sensitive access control decisions are made:

```php
if (isset($_SESSION['impersonate_original'])) {
    // block private zone access
}
```

Stopping impersonation clears this key.

---

## Tenant configuration overrides

The `config` table stores per-tenant key/value overrides for settings defined in `config/config.php`. The `Config` class reads these and merges them over the global defaults at runtime, so `$expired_days`, mail settings, `scanMaxThreads`, and other values can differ per tenant.

The resolution order for user-facing expiry thresholds is:
1. User's personal setting (`users.days`)
2. Tenant config override (`config` table)
3. Global default (`config/config.php`)
