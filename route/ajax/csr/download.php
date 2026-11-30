<?php

/**
 * Download CSR PEM, certificate chain or decrypted private key for a CSR record.
 *
 * GET ?csr_id=<int>&type=csr|chain|pkey
 */

require('../../../functions/autoload.php');
$User->validate_session(false, false, false);

$csr_id = (int)($_GET['csr_id'] ?? 0);
$type   = in_array($_GET['type'] ?? '', ['chain', 'pkey'], true) ? $_GET['type'] : 'csr';

if ($csr_id <= 0) {
    http_response_code(400);
    print _("Invalid request.");
    exit;
}

if ($user->admin == "1") {
    $csr = $Database->getObjectQuery("SELECT * FROM csrs WHERE id = ?", [$csr_id]);
} else {
    $csr = $Database->getObjectQuery("SELECT * FROM csrs WHERE id = ? AND t_id = ?", [$csr_id, $user->t_id]);
}

if (!$csr) {
    http_response_code(404);
    print _("CSR not found.");
    exit;
}

$filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $csr->cn);

if ($type === 'csr') {
    header('Content-Type: application/pkcs10');
    header('Content-Disposition: attachment; filename="' . $filename . '.csr"');
    print $csr->csr_pem;
    exit;
}

if ($type === 'chain') {
    $cert = $csr->cert_id
        ? $Database->getObjectQuery(
            "SELECT c.certificate, c.chain, z.private_zone_uid FROM certificates c LEFT JOIN zones z ON c.z_id = z.id WHERE c.id = ?",
            [(int)$csr->cert_id])
        : null;
    // certificates in private zones are only available to the zone creator, never during impersonation
    if ($cert && !empty($cert->private_zone_uid)
        && ($cert->private_zone_uid != $user->id || isset($_SESSION['impersonate_original']))) {
        $cert = null;
    }
    $chain = $cert ? $Certificates->get_chain($cert->certificate, $cert->chain, (int)$csr->t_id) : [];
    if (empty($chain)) {
        http_response_code(404);
        print _("No chain available.");
        exit;
    }
    header('Content-Type: application/x-pem-file');
    header('Content-Disposition: attachment; filename="' . $filename . '-chain.pem"');
    header('Cache-Control: no-store');
    print implode("\n", $chain) . "\n";
    exit;
}

// Private key download — requires permission level 3+
if ($type === 'pkey') {
    $User->validate_user_permissions(3);
}

if (!$csr->pkey_id) {
    http_response_code(404);
    print _("Private key not available.");
    exit;
}

$pkey_row = $Database->getObjectQuery("SELECT * FROM pkey WHERE id = ?", [$csr->pkey_id]);
if (!$pkey_row || empty($pkey_row->private_key_enc)) {
    http_response_code(404);
    print _("Private key not available.");
    exit;
}

$key_pem = $Certificates->pkey_decrypt($pkey_row->private_key_enc, (int)$csr->t_id);
if ($key_pem === false || empty($key_pem)) {
    http_response_code(500);
    print _("Failed to decrypt private key.");
    exit;
}

header('Content-Type: application/x-pem-file');
header('Content-Disposition: attachment; filename="' . $filename . '.key"');
print $key_pem;
