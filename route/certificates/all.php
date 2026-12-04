<?php

if(!isset($from_search)) { ?>
<div class="page-header">
	<h2 class="page-title"><?php print $url_items['certificates']['icon']." "._("Certificates"); ?></h2>
	<hr>
</div>

<p class='text-secondary'><?php print _('List of all available certificates in system'); ?>.</p>


<!-- back -->
<div>
<a href="/zones/" onClick="history.go(-1); return false;" class="btn btn-sm btn-outline-secondary"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-chevron-left"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M15 6l-6 6l6 6" /></svg> <?php print _("Back"); ?></a>
</div>
<br><br>


<?php

# menu
print '<div class="card">';
print '<div class="card-header">';
print '<ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs" role="tablist">';
$current_app = isset($_params['app']) ? $_params['app'] : 'all';
foreach ($url_items["certificates"]["submenu"] as $k=>$m) {

	$active = $current_app==$k ? "active" : "";


	if($k=="expire_soon") 		{ $textcol = "orange"; }
	elseif($k=="expired") 		{ $textcol = "red"; }
	elseif($k=="orphaned") 		{ $textcol = "info"; }
	elseif($k=="imported") 		{ $textcol = "purple"; }
	elseif($k=="pkeys") 		{ $textcol = "green"; }
	elseif($k=="unsafe") 		{ $textcol = "orange"; }
	elseif($k=="ignored") 		{ $textcol = "default"; }
	else 						{ $textcol = "light"; }


	print '<li class="nav-item '.$active.'">';
	print '	<a class="nav-link '.$active.'" aria-current="page" href="/'.$user->href.'/certificates/'.$k.'/"><span class="text-'.$textcol.'">'.$url_items['certificates']['icon'].'</span> '._($m['title']).'</a>';
	print '</li>';
}
print "</ul>";
print '</div>';


print '<div class="card-body" style="padding-left:0px;padding-right:0px">';

}
else {
print '<div class="card-body" style="padding-left:0px;padding-right:0px">';
}
?>

<?php $filter = isset($_params['app']) ? $_params['app'] : 'all'; ?>

<div style="margin-bottom:10px">
	<a href="/route/modals/certificates/import.php?tenant=<?php print $user->href; ?>" class="btn btn-sm bg-info-lt text-azure" data-bs-toggle="modal" data-bs-target="#modal1"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-certificate"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 15a3 3 0 1 0 6 0a3 3 0 1 0 -6 0" /><path d="M13 17.5v4.5l2 -1.5l2 1.5v-4.5" /><path d="M10 19h-5a2 2 0 0 1 -2 -2v-10c0 -1.1 .9 -2 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -1 1.73" /><path d="M6 9l12 0" /><path d="M6 12l3 0" /><path d="M6 15l2 0" /></svg> <?php print _("Import certificate"); ?></a>
</div>

<!-- quantum safety filters -->
<div class="row g-2 mb-2 px-3" id="pq-filters">
	<div class="col-auto">
		<select id="pq-level" class="form-select form-select-sm" title="<?php print _("Quantum safety"); ?>">
			<option value=""><?php print _("Quantum safety"); ?>: <?php print _("All"); ?></option>
		</select>
	</div>
	<div class="col-auto">
		<select id="pq-sig" class="form-select form-select-sm" title="<?php print _("Signature algorithm"); ?>">
			<option value=""><?php print _("Signature algorithm"); ?>: <?php print _("All"); ?></option>
		</select>
	</div>
	<div class="col-auto">
		<select id="pq-key" class="form-select form-select-sm" title="<?php print _("Key"); ?>">
			<option value=""><?php print _("Key"); ?>: <?php print _("All"); ?></option>
		</select>
	</div>
</div>

<div class='table-responsive'>
<input type="hidden" id="filter_type" value="<?php print $filter; ?>">
<input type="hidden" id="user_href" value="<?php print $user->href; ?>">
<input type="hidden" id="search_term" value="<?php print isset($_params['search']) ? $_params['search'] : ''; ?>">
<table
	class="table table-hover align-top table-md"
	data-classes='table table-hover table-sm'
	id="table"
	data-toggle="table"
	data-sortable="true"
	data-page-size="50"
	data-page-list="[10, 25, 50, 100, 250, 500]"
	data-ajax="ajaxRequest"
	data-search="true"
	data-side-pagination="server"
	data-server-sort="true"
	data-pagination="true"
	data-loading-template="loadingMessage"
	data-remember-order="true"
	data-loading-font-size="14"
	data-sort-name="expires"
	data-sort-order="desc"
	data-filter-control="true"
>
<thead>
	<tr>
		<?php if($user->admin=="1") { ?>
		<th data-field="tid" data-sortable="true" class="d-none d-lg-table-cell"><?php print _("Tenant"); ?></th>
		<?php } ?>
		<th data-field="zone" data-sortable="true" class="d-none d-lg-table-cell"><?php print _("Zone"); ?></th>
		<th data-field="serial" data-sortable="true"><?php print _("Serial number"); ?></th>
		<th data-field="common_name" data-sortable="true"><?php print _("Common name"); ?></th>
		<th data-field="issued_by" data-sortable="true" class="d-none d-lg-table-cell"><?php print _("Issued by"); ?></th>
		<th data-field="key_info" class="d-none d-lg-table-cell"><?php print _("Key"); ?></th>
		<th data-field="sig_algo" class="d-none d-xl-table-cell"><?php print _("Signature algorithm"); ?></th>
		<th data-field="pq_safety"><?php print _("Quantum safety"); ?></th>
		<th data-field="status" data-sortable="true"><?php print _("Status"); ?></th>
		<th data-field="days_valid" data-sortable="true" class="d-none d-lg-table-cell"><?php print _("Days"); ?></th>
		<th data-field="expires" data-sortable="true"><?php print _("Expires"); ?></th>
	</tr>
</thead>
</table>
</div>

</div>
</div>

<script>
window.ajaxRequest = params => {
    var filter = $('#filter_type').val();
    var href = $('#user_href').val();
    var search_term = $('#search_term').val();
    var data = params.data;
    data.filter = filter;
    if(search_term) {
        data.search = search_term;
    }
    data.href = href;
    data.level = $('#pq-level').val();
    data.sig   = $('#pq-sig').val();
    data.key   = $('#pq-key').val();
    $.ajax({
        type: "POST",
        url: '/route/ajax/certificates.php',
        data: data,
        dataType: "json",
        success: function (data) {
            params.success({
                "rows": data.rows,
                "total": data.total
            })
        },
        error: function (er) {
        	console.log(er)
            params.error(er);
        }
    });
}

// fill the filter selects with the values that exist in the current list
(function () {
    var levels = {safe: <?php print json_encode(_("Quantum safe")); ?>, partial: <?php print json_encode(_("Partially safe")); ?>, vulnerable: <?php print json_encode(_("Quantum vulnerable")); ?>, weak: <?php print json_encode(_("Weak")); ?>};
    function fill($sel, counts, label) {
        Object.keys(counts).forEach(function (k) {
            $sel.append($('<option>').val(k).text((label ? label(k) : k) + ' (' + counts[k] + ')'));
        });
    }
    $.post('/route/ajax/certificates.php', {facets: 1, filter: $('#filter_type').val(), href: $('#user_href').val(), search: '', sort: '', order: '', offset: 0, limit: 0}, function (r) {
        if (!r.facets) return;
        fill($('#pq-level'), r.facets.level, function (k) { return levels[k] || k; });
        fill($('#pq-sig'),   r.facets.sig);
        fill($('#pq-key'),   r.facets.key);
    }, 'json');
    $('#pq-filters select').on('change', function () { $('#table').bootstrapTable('refresh'); });
})();

$('#table').on('post-body.bs.table', function () {
    tippy('[data-bs-toggle="tooltip"]', { duration: 0, arrow: false, followCursor: false, allowHTML: true, offset: [0, 10] });
});

function loadingMessage () {
  return '<span class="loading-wrap">' +
    '<span class="loading-text" style="font-size:14px;">Loading</span>' +
    '	<span class="animation-wrap"><span class="animation-dot"></span></span>' +
    '</span>'
}
</script>

<style type="text/css">
table tr td:nth-child(1) {
    white-space: nowrap;
}
</style>
