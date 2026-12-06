<?php

/**
 *
 * Fetch website certificate and display it.
 *
 */

// get agent
$agent = $Database->getObjectQuery("select * from agents where id = ?", [$_POST['agent_id']]);

// verify
if (is_null($agent)) {
		print "<div class='container-fluid main'>";
		print "<div class='alert alert-danger alert-block'>"._("Failed to obtain certificate");
		print "<hr>";
		print "Errors:";
		print "<ul><li class='text-muted'>"._("Invalid agent")."</ul>";
		print "</div>";
		print "</div>";
}
else {
	// fetch local
	if ($agent->atype=="local") {
		$fetched_cert = $SSL->fetch_website_certificate_single ($_POST['website']);
	}
	// fetch via agent
	else {
		// init agent
		$Agent = new Agent ($agent);
		// url to hostname / port
		$url_parsed = $Agent->url_to_hostname_port ($_POST['website']);
		// add host/port to agent
		$Agent->add_host_port ($url_parsed['host'], [$url_parsed['port']]);
		// execute
		$scan_res = $Agent->scan();

		// get cert
		$fetched_cert = $Agent->get_result ();
	}



	// check result - local
	if($fetched_cert===false && $agent->atype=="local") {
		print "<div class='main' style='margin-top:30px'>";
		print "<div class='alert alert-danger alert-block' style='display:block'>"._("Failed to obtain certificate")." :: ".end($SSL->errors);
		print "<hr>";
		print "Errors:";
		print "<ul><li class='text-muted'>".implode("</li><li class='text-muted'>",$SSL->errors)."</ul>";
		print "</div>";
		print "</div>";
	}
	// check result - agent
	elseif ($fetched_cert->success===false || is_null($fetched_cert)) {
		print "<div class='main' style='margin-top:30px'>";
		print "<div class='alert alert-danger alert-block' style='display:block'>"._("Failed to obtain certificate");
		print "<hr>";
		print "Errors:";
		print "<ul><li class='text-muted'>".implode("</li><li class='text-muted'>",$Agent->errors)."</ul>";
		print "</div>";
		print "</div>";
	}
	else {
		// set flag fetched already
		$is_from_fetch = true;
		// ok. save cert to fake object for later display
		$certificate = (object) $fetched_cert;

		// br
		print "<br><br>";

		// post-quantum key exchange probe (local agent only, needs openssl 3.5+)
		$fetch_kex = null;
		if ($agent->atype!="local") {
			// agent reports the key exchange of the port it scanned (agent >= 0.8, openssl 3.5+); no group = not available
			if (!empty($fetched_cert->kex_group)) {
				$fetch_kex = ['pq' => (bool) $fetched_cert->kex_pq, 'group' => $fetched_cert->kex_group];
			}
			elseif (property_exists($fetched_cert, 'kex_group')) {
				// agent >= 0.8 could not probe: keep its reason (agent >= 0.9)
				$fetch_kex = false;
				$fetch_kex_error = (string) ($fetched_cert->kex_error ?? "");
			}
		}
		else {
			$u = parse_url($_POST['website']);
			$fetch_kex = $SSL->probe_pq_kex($u['host'] ?? '', $u['port'] ?? ($u['scheme']=="http" ? 80 : 443));
		}

		// show parsed cert
		include(dirname(__FILE__)."/../certificates/certificate.php");

	}
}