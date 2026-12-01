<?php

#
# Edit zone - truncate
#



# functions
require('../../../functions/autoload.php');
# validate user session
$User->validate_session (false, true, false);
# validate permissions
$User->validate_user_permissions (3, true);

# validate tenant
$_params['tenant'] = $_GET['tenant'];
$User->validate_tenant (false, true);

# strip tags
$_GET = $User->strip_input_tags ($_GET);

# fetch zone
$zone = $Zones->get_zone ($_GET['tenant'], $_GET['zone_id']);
# validate zone - get_zone only returns zones of this tenant
if(!$Zones->has_zone_access($zone))
$Result->show("danger", _("Invalid zone").".", true, true, false, false);


# title
$title = _("Zone hosts removal");

# ok, validations passed, insert
try {
	// get old hosts
	$old_hosts = $Database->getObjectsQuery("select * from hosts where z_id = ?", $zone->id);

	// do we have some ?
	if(sizeof($old_hosts)==0) {
		// no hosts
		$content[] = $Result->show("info", _("Zone has no hosts").".", false, false, true, true);
		// header
		$header_class = "info";
	}
	else {
		// delete
		$Database->runQuery("delete from hosts where z_id = ?", $zone->id);
		// ok
		$content[] = $Result->show("success", _("All hosts in zone removed").".", false, false, true, true);
		// header
		$header_class = "success";
		// Write log :: object, object_id, tenant_id, user_id, action, public, text
		$Log->write ("zones", $zone->id, $user->t_id, $user->id, "truncate", true, "Zone truncated", json_encode(["hosts"=>$old_hosts]), NULL, true);

		// revert ?
		$content[] = "<a class='btn btn-sm btn-outline-info float-right pull-right' href='/".$user->href."/logs/".$Log->last_id."/'>"._("Rollback")."</a>";
	}
} catch (Exception $e) {
	// error
	$content[] = $Result->show("danger", $e->getMessage().".", false, false, true, true);
	// header
	$header_class = "danger";
}

// modal
$Modal->modal_print ($title, implode("\n", $content), "", "", true, $header_class);