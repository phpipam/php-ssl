<?php

// make sure it is object
$fetched_cert = (object) $fetched_cert;

print "<div style='padding:15px'>";
print "<table class='table table-cert-details table-borderless table-auto table-details table-md' style='width:auto'>";
print "<tr>";
print "	<td class='text-secondary'>"._("Agent")."</th>";
print "	<td>".$agent->name."</td>";
print "</tr>";		print "<tr>";
print "	<td class='text-secondary'>"._("IP address")."</th>";
print "	<td>".$fetched_cert->ip."</td>";
print "</tr>";
print "<tr>";
print "	<td class='text-secondary'>"._("Port")."</th>";
print "	<td>tcp/".$fetched_cert->port."</td>";
print "</tr>";
print "	<td class='text-secondary'>"._("TLS version")."</th>";
print "	<td>".$fetched_cert->tls_proto."</td>";
print "</tr>";
// post-quantum key exchange (set by route/fetch/result.php; false = handshake failed, null = not probed)
if (isset($fetch_kex) && $fetch_kex !== null) {
	print "<tr>";
	print "	<td class='text-secondary'>"._("Key exchange")."</td>";
	if ($fetch_kex === false) {
		$kex_err = !empty($fetch_kex_error) ? " <span class='text-muted small'>".htmlspecialchars($fetch_kex_error, ENT_QUOTES, 'UTF-8')."</span>" : "";
		print "	<td><span class='badge bg-secondary-lt'>"._("Not available")."</span>".$kex_err."</td>";
	} else {
		$kex_badge = $fetch_kex['pq']
			? "<span class='badge bg-green-lt'>"._("Quantum safe")."</span>"
			: "<span class='badge bg-orange-lt'>"._("Not quantum safe")."</span>";
		print "	<td>".htmlspecialchars($fetch_kex['group'] ?: '-', ENT_QUOTES, 'UTF-8')." ".$kex_badge."</td>";
	}
	print "</tr>";
}
print "</table>";
print "</div>";