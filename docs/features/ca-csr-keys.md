# CA, CSR and private keys

Managing certificate authorities, certificate signing requests and private keys. For who may do what, see [Multi-Tenancy](../architecture/multi-tenancy.md#required-level-per-action).

---

## Parent CA

CAs form a hierarchy through `cas.parent_ca_id`. Scans set it when the server sends the issuing certificate. To set or change it by hand, open the CA's edit window and use **Parent CA** (level 3, not shown for self-signed roots):

- select a CA of the same tenant which signed this CA, or
- paste or upload the parent certificate (PEM). An already known certificate is reused, otherwise it is added as a manual CA without a key.

The parent must be a CA certificate, its signature must match, and it must not create a loop. Saving an empty selection removes the parent.

---

## Certificate chains of CSRs

For a CSR with a signed certificate, the chain can be downloaded (**Download → Chain**, `<cn>-chain.pem`) and viewed under **Show PEM**, which has a tab each for the certificate, chain, CSR and private key.

The chain stored with the certificate is used only if every certificate in it is signed by the next one. Otherwise it is built from the tenant's CAs. If no issuer is known, no chain is offered; add the missing parent CA.

The chain view and download on the certificate details page show the chain as stored by the scan.

---

## Private keys

### Storage

Keys are stored only if `$private_key_encryption_key[<tenant id>]` is set in `config/config.php`; they are encrypted with AES-256-GCM. Changing or removing that value makes the tenant's stored keys unreadable. Without it, a newly generated key is shown once and not stored.

### Key password

When generating a CSR you can set a **key password**:

- with a password, the key PEM is encrypted with it (AES-256-CBC) before it is stored. The password is not saved and cannot be recovered.
- without a password, the PEM is unprotected (it is still encrypted in the database).

The **Key** column of the CSR list shows a green lock for a password protected key and an orange warning for a key without a password. Neither is shown if the key cannot be decrypted.

Downloading the `.key` file of a protected key returns the encrypted PEM.

### Export from a certificate

**Download key** on the certificate details page exports PEM or PKCS#12. For a protected key, the **current key password** is required to create a `.p12` file or to set a new password. A PEM export without a new password keeps the current one.

### Access

Viewing, exporting, downloading, uploading and removing private keys requires permission level 3. Keys of certificates in [private zones](../architecture/multi-tenancy.md#private-zones) are only available to the zone creator. Importing a new certificate together with its key requires level 2.

## Post-quantum keys (ML-DSA)

CSRs can use an ML-DSA key (FIPS 204) in addition to RSA and EC: `key_algo = 'ML-DSA'`, `key_size` holds the parameter set (44, 65 or 87). Migration `0032_key_algo_ml_dsa.sql` extends the enum on `csrs` and `csr_templates`.

- PHP cannot create or sign with these keys, so `Certificates::pqc_generate()`, `cli_sign_csr()`, `csr_pqc_size()` and `key_matches_csr_cli()` call the `openssl` binary (OpenSSL 3.5 or later) with an argument array, no shell. Key passwords are passed through an environment variable, never on the command line.
- CAs can use an ML-DSA key too (`route/ajax/ca/create.php`, root or intermediate, below or above RSA/EC CAs). Importing an ML-DSA CA also works.
- PHP can load and verify ML-DSA keys but not sign with them, so `route/ajax/csr/sign.php` and `ca/create.php` use `Certificates::cli_sign_csr()` when the CSR or the CA key is ML-DSA (`Certificates::php_can_sign_with()`).
- The signature algorithm of a certificate is set by the key of the signing CA, not by the CSR: an ML-DSA CSR signed by an RSA CA has an RSA signature ("Partially safe").
- Imported CSRs are detected as ML-DSA and matched with their private key through the CLI.
- Public CAs do not issue post-quantum certificates yet, so these are meant for internal CAs.

How certificates and TLS connections are rated is described in [Post-Quantum Detection](post-quantum.md).
