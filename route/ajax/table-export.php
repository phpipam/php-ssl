<?php

/**
 * Converts a table that is already complete in the browser (no server-side pagination)
 * to a CSV or Excel file. The rows come from the request, nothing is read from the database.
 * Called by .table-export in magic.js.
 *
 * JSON body: {"export": "csv|xlsx", "name": "zones", "columns": ["Name", …], "rows": [["…", …], …]}
 */

# functions
require('../../functions/autoload.php');
# validate user session
$User->validate_session (false, true, false);

try {
	// a JSON body cannot be sent by a form on another site
	if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? "", "application/json")) {
		throw new Exception (_("Invalid request"));
	}
	$data = json_decode((string) file_get_contents('php://input'), true);

	if (!is_array($data) || !in_array($data['export'] ?? null, TableExport::formats(), true)
		|| !is_array($data['columns'] ?? null) || !is_array($data['rows'] ?? null)
		|| count($data['columns']) == 0 || count($data['columns']) > 100) {
		throw new Exception (_("Invalid request"));
	}

	$text    = fn($v) => is_scalar($v) ? (string) $v : "";
	$columns = array_map($text, array_values($data['columns']));
	$rows    = [];
	foreach ($data['rows'] as $row) {
		if (!is_array($row) || count($row) != count($columns)) {
			throw new Exception (_("Invalid request"));
		}
		$rows[] = array_map(fn($v) => TableExport::typed_value($text($v)), array_values($row));
	}
	TableExport::send ($data['export'], $text($data['name'] ?? "") ?: "table", $columns, $rows);
}
catch (Exception $e) {
	header('HTTP/1.1 400 Bad Request');
	header('Content-Type: application/json');
	print json_encode(["error" => $e->getMessage()]);
}
