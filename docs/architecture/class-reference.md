# Class Reference

All classes live in `functions/classes/`. They are instantiated in `functions/autoload.php` and available as globals in every route file.

## Inheritance

```
Validate
└── Common
    ├── SSL
    ├── User
    ├── URL
    ├── Config
    └── Zones
```

`Common` provides shared utilities (permalink generation, error handling, input validation wrappers). `Validate` provides low-level input sanitisation. All domain classes inherit both.

---

## Database_PDO (`class.PDO.php`)

All database access in the application goes through this class. Never use raw PDO directly.

**Key methods:**

| Method | Description |
|---|---|
| `getObjectQuery($sql, $params)` | Returns a single row as `stdClass`, or `null` |
| `getObjectsQuery($sql, $params)` | Returns an array of `stdClass` rows |
| `getValueQuery($sql, $params)` | Returns a single scalar value |
| `runQuery($sql, $params)` | Executes a non-SELECT query |
| `insertObject($table, $data)` | Inserts a row and returns the new ID |
| `updateObject($table, $data)` | Updates a row (must include `id` in `$data`) |
| `getObject($table, $id)` | Fetches a row by primary key |
| `lastInsertId()` | Returns the last auto-increment ID |

---

## SSL (`class.SSL.php`)

Core SSL scanner. Connects to hosts over TCP/TLS, extracts certificates, and updates the database.

**Key methods:**

| Method | Description |
|---|---|
| `fetch_website_certificate($host, $time, $tenant_id)` | Scan one host; returns cert array or `false` |
| `update_db_certificate($cert, $tenant_id, $zone_id, $time)` | Upsert cert into DB; returns cert ID |
| `assign_host_certificate($host, $ip, $port, $cert, $tls, $time, $user_id)` | Link cert to host, write log |
| `update_host_tls($host_id, $cert)` | Save TLS version and key exchange of a scan |
| `probe_pq_kex($host, $port)` | Probe the key exchange for ML-KEM with the `openssl` binary; returns `pq`, `group`, `tls`, `cipher` or `false` |
| `pq_probe_supported()` | Whether the `openssl` binary is 3.5 or newer |
| `upsert_chain_cas($chain_pem, $tenant_id)` | Extract and store CA certs from a chain PEM |
| `process_certificate_chain($chain)` | Parse and validate a chain; returns structured array |
| `get_all_port_groups()` | Load all port groups (used to prime the port cache) |
| `resolve_ip($hostname)` | DNS-resolve a hostname to an IP |

**Scanning flow:**
1. Validate hostname and port group
2. For local agent: iterate ports, attempt `stream_socket_client` SSL connection
3. For remote agent: send to `Agent` class via HTTP API
4. `update_host_last_check()` is always called (success or failure)
5. On success: `update_db_certificate()` → `upsert_chain_cas()` → `update_host_tls()` → `assign_host_certificate()` (if cert changed)

---

## Certificates (`class.Certificates.php`)

Certificate CRUD and status logic.

**Key methods:**

| Method | Description |
|---|---|
| `parse_cert($pem)` | Parse PEM with `openssl_x509_parse`, add `custom_validDays`, `custom_validTo`, `custom_purposes` |
| `get_status($parsed, $text, $validate_domain, $domain)` | Returns `['code' => int, 'text' => string]` |
| `get_status_int($parsed, $validate_domain, $domain)` | Status code: 0=unknown, 1=expired, 2=expiring, 3=valid, 10=domain mismatch, 11=self-signed |
| `get_status_color($code)` | Tabler colour class name for a status code |
| `get_certificate_hosts($cert_id)` | All hosts assigned to a certificate |
| `get_expired($days, $after_days)` | Certificates expiring soon or recently expired |
| `is_issuer_ignored($aki, $tenant_id, $type)` | Whether a certificate's issuer is on the ignored list |
| `get_chain($cert_pem, $stored_chain, $tenant_id)` | Verified chain of a certificate: the stored chain if its signatures match, else built from the tenant's CAs; empty if only the leaf is known |
| `ca_is_signed_by($cert_pem, $parent_pem)` | Whether the certificate's signature was made by the parent |
| `classify_cert($pem)` | Key type, signature algorithm and quantum safety level (`safe`, `partial`, `vulnerable`, `weak`) |
| `pkey_has_password($stored, $tenant_id)` | Whether a stored private key is password protected; `null` if it cannot be decrypted |

**Status code meanings:**

| Code | Meaning | Colour |
|---|---|---|
| 0 | Unknown (no cert / unparseable) | Grey |
| 1 | Expired | Red |
| 2 | Expiring soon (within threshold) | Orange |
| 3 | Valid | Green |
| 10 | Domain mismatch | Red |
| 11 | Self-signed | Orange |

---

## Zones (`class.Zones.php`)

Zone and host management.

**Key methods:**

| Method | Description |
|---|---|
| `get_all($tenant_href)` | All zones for a tenant (respects private zone rules) |
| `get_zone($tenant_href, $zone_name)` | Single zone by tenant+name |
| `get_zone_hosts($zone_id)` | All non-ignored hosts in a zone |
| `get_tenant_agents($tenant_id)` | All agents available to a tenant |
| `has_zone_access($zone)` | Whether the user may access this zone (private zone rules; tenant is not checked) |
| `has_zone_id_access($zone_id)` | Same for a zone id; `true` if the zone does not exist |
| `is_host_inside_domain($hostname, $zone)` | Validates that a hostname belongs to the zone domain |

---

## User (`class.User.php`)

Session-based authentication, role checking, and permission validation.

**Key methods:**

| Method | Description |
|---|---|
| `validate_session($require_admin, $is_popup, $is_popup_result)` | Require a valid session (optionally a system admin); redirect or show an error if not |
| `validate_user_permissions($level, $popup)` | Require a minimum permission level; shows an error and exits otherwise |
| `get_user_permissions($level)` | Whether the user has at least this level |
| `validate_tenant($modal, $modal2)` | Verify the requested tenant matches the user's tenant (or admin). Does not check who owns a record |
| `get_current_user()` | Returns the current `$user` object |
| `create_csrf_token()` | Generate a CSRF token for a form |
| `validate_csrf_token()` | Validate a submitted CSRF token; die on failure |
| `strip_input_tags($array)` | Strip HTML tags from all values in `$_GET` / `$_POST` |

---

## Tenants (`class.Tenants.php`)

Tenant CRUD.

**Key methods:** `get_all()`, `get_tenant_by_href($href)`, `get_tenant_by_id($id)`

---

## Log (`class.Log.php`)

Audit logging. All changes to zones, hosts, certificates, users, and CAs are written here.

**Key method:**

```php
$Log->write($object, $object_id, $tenant_id, $user_id, $action, $public, $text, $old_json, $new_json);
```

The `$old_json` / `$new_json` parameters are only stored when `$log_object = true` in `config/config.php`.

**Reading:** `get_log_by_id($id, $user)` returns a log entry only if it belongs to the user's tenant (admins: any) and is not hidden by private zone rules. Use `private_zone_filter($user)` in other queries on the `logs` table.

---

## Config (`class.Config.php`)

Reads per-tenant overrides from the `config` DB table and merges them over the global `config/config.php` defaults.

**Key method:** `get_config($tenant_id)` — returns an associative array of all config values for the tenant.

---

## Cron (`class.Cron.php`)

Reads the `cron` DB table and decides which scripts to execute on a given run.

**Key method:** `execute_cronjobs($tenant_id)` — checks schedules, runs due scripts (and always runs `testssl_scan` regardless of schedule), updates `last_executed`.

---

## Mail (`class.Mail.php`)

Thin wrapper around PHPMailer. Used by the cron scripts to send certificate change and expiry notifications.

---

## Modal (`class.Modal.php`)

Renders Bootstrap modal HTML (header, body, footer, action button JavaScript).

**Key method:** `modal_print($title, $content, $btn_text, $submit_url, $close, $header_class)`

---

## Result (`class.Result.php`)

Formats AJAX JSON responses and HTML alert banners.

**Key methods:**

| Method | Description |
|---|---|
| `show($type, $message, $die, $return, $inline, $br)` | Render a Bootstrap alert div |
| `result_json($status, $message, $data)` | Output a JSON response and exit |

---

## AXFR (`class.AXFR.php`)

DNS zone transfer client. Uses the Net_DNS2 library (composer package `mikepultz/netdns2`) to perform AXFR requests and extract hostnames.

---

## Agent (`class.Agent.php`)

HTTP client for remote scanning agents. Sends hostname+ports to a remote agent's API and returns the result.

---

## Thread / ScanThread (`class.Thread.php`)

`pcntl_fork`-based threading for parallel certificate scanning. Used exclusively by the `update_certificates` cron script.

---

## TestSSL (`class.testssl.php`)

testssl.sh integration. **Not a global** — instantiate per-request: `new TestSSL($Database)`.

**Key methods:** `run_pending()`, `parse_result($json)`, `send_completion_email($scan)`, `get_latest_by_hostnames($hostnames, $tenant_id, $admin)`

---

## Migration (`class.Migration.php`)

Tracks and applies incremental DB migrations from `db/migrations/`.

**Key methods:** `get_pending()`, `apply_all()`, `get_current_version()`, `get_latest_version()`

---

## WebAuthn (`class.WebAuthn.php`)

WebAuthn/Passkey credential verification. Implements ES256 and RS256.

---

## ADsync (`class.ADsync.php`)

Active Directory LDAP user synchronisation.

---

## Common (`class.Common.php`)

Base class for `SSL`, `User`, `URL`, `Config`, and `Zones`. Provides:
- `validate_hostname()`, `validate_ip()`, `validate_mail()`, `validate_int()`
- `print_breadcrumbs()`
- `save_error()`, `result_die()`
- `scan_host()` — the forked-process worker function used by `update_certificates`

---

## Validate (`class.Validate.php`)

Base class for `Common`. Low-level input sanitisation and type checking.
