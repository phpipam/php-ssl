<?php

/**
 * AJAX: set the parent CA of a CA.
 * POST: ca_id, parent_ca_id (existing CA, empty to unset) or cert_pem (parent certificate to add), csrf_token
 */

ob_start();
require('../../../functions/autoload.php');
ob_clean();
header('Content-Type: application/json');

$User->validate_session(false, false, false);

$fail = function (string $message) {
    print json_encode(['status' => 'error', 'message' => $message]);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $fail(_("Invalid request."));
}
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
    $fail(_("Invalid or missing CSRF token."));
}
if ((int)$user->permission < 3 && $user->admin != "1") {
    $fail(_("Permission denied."));
}

$ca_id     = (int)($_POST['ca_id'] ?? 0);
$parent_id = (int)($_POST['parent_ca_id'] ?? 0);
$cert_pem  = trim($_POST['cert_pem'] ?? '');

// Fetch CA with tenant scope check
if ($user->admin == "1") {
    $ca = $Database->getObjectQuery("SELECT * FROM cas WHERE id = ?", [$ca_id]);
} else {
    $ca = $Database->getObjectQuery("SELECT * FROM cas WHERE id = ? AND t_id = ?", [$ca_id, (int)$user->t_id]);
}
if (!$ca || empty($ca->certificate)) {
    $fail(_("CA not found."));
}
$t_id = (int)$ca->t_id;

try {
    $parent = null;

    if ($cert_pem !== '') {
        // add parent certificate — only the first certificate of a bundle is used
        $parsed = false;
        if (preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $cert_pem, $m)
            && ($parsed = @openssl_x509_parse($m[0])) !== false) {
            openssl_x509_export($m[0], $parent_pem);
        }
        if ($parsed === false) {
            $fail(_("Cannot parse certificate. Provide a valid PEM-encoded certificate."));
        }
        if (strpos($parsed['extensions']['basicConstraints'] ?? '', 'CA:TRUE') === false) {
            $fail(_("The certificate is not a CA certificate (basicConstraints CA:TRUE missing)."));
        }
        if (!$Certificates->ca_is_signed_by($ca->certificate, $parent_pem)) {
            $fail(_("This certificate did not sign the selected CA."));
        }

        // reuse the CA if this certificate is already stored for the tenant
        $fingerprint = openssl_x509_fingerprint($parent_pem, 'sha256');
        foreach ($Database->getObjectsQuery("SELECT * FROM cas WHERE t_id = ?", [$t_id]) as $c) {
            if (!empty($c->certificate) && @openssl_x509_fingerprint($c->certificate, 'sha256') === $fingerprint) {
                $parent = $c;
                break;
            }
        }
    } elseif ($parent_id > 0) {
        $parent = $Database->getObjectQuery("SELECT * FROM cas WHERE id = ? AND t_id = ?", [$parent_id, $t_id]);
        if (!$parent) {
            $fail(_("CA not found."));
        }
        if (!$Certificates->ca_is_signed_by($ca->certificate, (string)$parent->certificate)) {
            $fail(_("This certificate did not sign the selected CA."));
        }
    }

    // the new parent must not be the CA itself or one of its descendants
    $walk    = $parent;
    $visited = [];
    while ($walk && !isset($visited[(int)$walk->id])) {
        if ((int)$walk->id === $ca_id) {
            $fail(_("This parent would create a circular CA chain."));
        }
        $visited[(int)$walk->id] = true;
        $walk = $walk->parent_ca_id ? $Database->getObjectQuery("SELECT id, parent_ca_id FROM cas WHERE id = ?", [(int)$walk->parent_ca_id]) : null;
    }

    $new_parent_id = $parent ? (int)$parent->id : null;

    // certificate not stored yet
    if (!$parent && $cert_pem !== '') {
        $name = implode(', ', (array)($parsed['subject']['CN'] ?? $parsed['subject']['O'] ?? _("Unknown")));
        $new_parent_id = (int)$Database->insertObject("cas", [
            "t_id"        => $t_id,
            "name"        => $name,
            "subject"     => $SSL->build_subject_string($parsed['subject'] ?? []),
            "ski"         => trim($parsed['extensions']['subjectKeyIdentifier'] ?? '') ?: null,
            "serial"      => strtolower($parsed['serialNumberHex'] ?? '') ?: null,
            "expires"     => date('Y-m-d H:i:s', $parsed['validTo_time_t']),
            "certificate" => $parent_pem,
            "source"      => "manual",
        ]);
        $Log->write("cas", $new_parent_id, $t_id, $user->id, "add", false, "CA imported: {$name}");
    }

    $Database->runQuery("UPDATE cas SET parent_ca_id = ? WHERE id = ?", [$new_parent_id, $ca_id]);
    $Log->write("cas", $ca_id, $t_id, $user->id, "edit", false, "CA parent changed: {$ca->name}");
} catch (Exception $e) {
    $fail($e->getMessage());
}

print json_encode(['status' => 'ok']);
