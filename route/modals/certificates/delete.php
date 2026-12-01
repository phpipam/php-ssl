<?php

#
# Delete certificate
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

# fetch certificate by id - the same serial can exist in several zones and tenants
$tenant      = $Tenants->get_tenant_by_href ($_GET['tenant']);
$certificate = $Common->validate_int(@$_GET['cert_id']) ? $Database->getObject("certificates", $_GET['cert_id']) : null;

# validate cert - non-admins can only remove certificates of their own tenant
if(is_null($certificate) || ($user->admin != "1" && $certificate->t_id != $user->t_id) || !$Zones->has_zone_id_access($certificate->z_id)) {
	$Result->show("danger", _("Invalid certificate").".", true, true, false, false);
}

# validate tenant
if(is_null($tenant)) {
	$Result->show("danger", _("Invalid tenant").".", true, true, false, false);
}

# ok, validations passed, remove
try {
	$Database->deleteObject("certificates", $certificate->id);
	// Write log :: object, object_id, tenant_id, user_id, action, public, text
	$Log->write ("certificates", $certificate->id, $certificate->t_id, $user->id, "delete", true, "Certificate serial ".$certificate->serial." deleted", json_encode(["certificates"=>["0"=>$certificate]]), NULL, true);

} catch (Exception $e) {
	$Result->show("danger", $e->getMessage(), true, true, false, false);
}

# ok
$Result->show("success", _("Certificate removed").".", false, true, false, true);