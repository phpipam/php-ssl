<?php

#
# Ignore host
#



# functions
require('../../../functions/autoload.php');
# validate user session
$User->validate_session (false, true, false);
# validate permissions
$User->validate_user_permissions (2, true);

# strip tags
$_GET = $User->strip_input_tags ($_GET);

# validate tenant
$_params['tenant'] = $_GET['tenant'];
$User->validate_tenant (false, true);

# get tenant
$tenant = $Tenants->get_tenant_by_href ($_GET['tenant']);
# get host
$host = $Zones->get_host ($_GET['host_id']);
$zone = is_null($host) ? null : $Zones->get_zone_raw ($host->z_id);

// title
$title = $_GET['type']=="ignore" ? _("Ignore host check") : _("Mute host");
// content
$content = [];

# try to fetch certificate
try {
	// validate - the host must belong to the tenant
	if(!$Zones->has_zone_access($zone) || is_null($tenant) || $zone->t_id != $tenant->id) {
		throw new exception ('Invalid host');
	}
    // update
    if($_GET['type']=='ignore') {
		$Database->runQuery("update hosts set `ignore` = IF(`ignore`=1, 0, 1) where id = ?", [$_GET['host_id']]);
		// Write log :: object, object_id, tenant_id, user_id, action, public, text
		$Log->write ("hosts", $_GET['host_id'], $tenant->id, $user->id, "edit", true, "Host ".$host->hostname." SSL check changed");
	}
	else {
		$Database->runQuery("update hosts set `mute` = IF(`mute`=1, 0, 1) where id = ?", [$_GET['host_id']]);
		// Write log :: object, object_id, tenant_id, user_id, action, public, text
		$Log->write ("hosts", $_GET['host_id'], $tenant->id, $user->id, "edit", true, "Host ".$host->hostname." mute changed");
	}
	// ok
	$content[] = $Result->show("success", _("Updated").".", false, false, true, false);
	$header_class = "success";



} catch (Exception $e) {
    // print error
	$content[] = $Result->show("danger", $e->getMessage(), false, false, true, false);
	$header_class = "danger";
}
# print modal
$Modal->modal_print ($title, implode("\n", $content), "", "", true, $header_class);