# Post-Quantum (PQ) Detection

php-ssl checks two independent things, because post-quantum TLS needs both:

| What | Protects | Checked on | Quantum safe when |
|---|---|---|---|
| **Key exchange** | Confidentiality of the traffic. Recorded traffic can be decrypted later, so this matters today | Live TLS connection of a host | ML-KEM is used, e.g. `X25519MLKEM768` |
| **Certificate** (key and signature) | Identity of the server. Cannot be attacked retroactively | Certificate PEM | Key and signature are ML-DSA or SLH-DSA |

A host can have a quantum safe key exchange with a classical certificate (common today), or the other way round.

## Requirements

- **OpenSSL 3.5 or newer** (`openssl` binary in the `PATH`) on the php-ssl server, for hosts scanned by the local agent
- **Agent 0.8 or newer** with OpenSSL 3.5 or newer on the agent machine, for hosts scanned by a remote agent. Agent 0.9 also reports why a probe was not possible
- Migrations `0033_hosts_kex.sql` and `0034_agents_kex.sql`

Without them scanning works as before and the key exchange is shown as unknown. **Scanning → Agents** shows an orange *ML-KEM* warning, with the reason, for agents that cannot probe.

## Key exchange

After the certificate is fetched, `SSL::probe_pq_kex()` makes a TLS 1.3 handshake that offers only `X25519MLKEM768`. If the server refuses it, a second handshake with the default groups of OpenSSL finds the group that is really used. Remote agents run the same probe.

The result is saved on **every successful scan** (cron, refresh of one host, *Rescan all* of a zone), also when the certificate did not change:

| Column | Value |
|---|---|
| `hosts.kex_group` | Negotiated group, e.g. `X25519MLKEM768` or `X25519` |
| `hosts.kex_pq` | 1 = quantum safe, 0 = classical, NULL = unknown |
| `hosts.tls_version` | TLS version of the scan, e.g. `TLSv1.3` |

- If the scan fails, the values of the last successful scan are kept.
- If the certificate is fetched but the probe fails, or the agent does not support it, the key exchange is reset to unknown.

It is shown in:

- the hosts list of a zone, as a badge next to the TLS version, with a filter (quantum safe / not quantum safe / unknown)
- the host details page
- the hosts assigned to a certificate
- the fetch page (`/{tenant}/fetch/`), which probes live and does not save anything

## Certificates

`Certificates::classify_cert()` rates a certificate by its key and its signature, the worse one wins:

| Level | Meaning |
|-------|---------|
| Quantum safe | ML-DSA / SLH-DSA key and signature |
| Partially safe | post-quantum key, classical signature (a quantum computer can forge the signature) |
| Quantum vulnerable | RSA, ECDSA, EdDSA |
| Weak | broken today: RSA < 2048 bit, DSA, EC < 224 bit, MD5/SHA-1 signature |

Only the certificate itself is rated, not the CAs above it. The signature algorithm is set by the key of the CA that signed the certificate, so an ML-DSA CSR signed by an RSA CA is "Partially safe".

The tab **Quantum unsafe** (`/certificates/unsafe/`) lists everything that is not "Quantum safe". The selects above every certificate list filter on level, signature algorithm and key (type and size); their options and counts come from `route/ajax/certificates.php` with `facets=1`. Classification parses the stored PEM, so filtered requests load all rows of the list before paginating in PHP; nothing is stored in the database.

## Creating post-quantum certificates

CSRs and CAs can use ML-DSA keys — see [CA, CSR and Private Keys](ca-csr-keys.md#post-quantum-keys-ml-dsa).

## Troubleshooting

See [Handshake failure on servers with a post-quantum certificate](../operations/troubleshooting.md#handshake-failure-on-servers-with-a-post-quantum-certificate).
