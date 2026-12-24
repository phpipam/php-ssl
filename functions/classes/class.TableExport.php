<?php

/**
 * Exports table rows as a CSV or Excel (XLSX) file.
 *
 * Tables with server-side pagination have data-export-url (their endpoint in route/ajax/): when
 * the request carries export=csv|xlsx, the endpoint sends a file with all matching rows instead
 * of one page of JSON. The button repeats the last request of the table, which its ajax function
 * stores with $(table).data('last-request', data), so filters, search and sorting are the same
 * as on screen. All other tables are read in the browser and converted by route/ajax/table-export.php.
 * JS part: .table-export in magic.js.
 *
 * Cell values: DateTimeInterface = date, int/float = number, everything else = text.
 */
class TableExport
{
	/** Excel limit is 32767 characters per cell */
	private const MAX_CELL = 32000;

	/**
	 * Requested export format, null for a normal table request.
	 */
	public static function requested_format(): ?string
	{
		$format = $_POST['export'] ?? null;
		return in_array($format, self::formats(), true) ? $format : null;
	}

	/**
	 * Available formats; XLSX needs the zip extension.
	 */
	public static function formats(): array
	{
		return class_exists('ZipArchive') ? ['csv', 'xlsx'] : ['csv'];
	}

	/**
	 * Export dropdown for a bootstrap table, placed next to the other buttons of a page.
	 * Tables without one get it in their toolbar, copied from the template in public/index.php.
	 *
	 * @param string $table_id  id of the table element; empty = the table the button is placed in
	 */
	public static function button(string $table_id = ""): string
	{
		$labels = ['csv' => _("CSV"), 'xlsx' => _("Excel (XLSX)")];
		$table  = $table_id === "" ? "" : ' data-table="#' . htmlspecialchars($table_id, ENT_QUOTES) . '"';
		$html  = '<div class="dropdown d-inline-block">';
		$html .= '<a href="#" class="btn btn-sm bg-info-lt text-azure dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-download"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2" /><path d="M7 11l5 5l5 -5" /><path d="M12 4l0 12" /></svg> ' . _("Export") . '</a>';
		$html .= '<div class="dropdown-menu">';
		foreach (self::formats() as $f) {
			$html .= '<a href="#" class="dropdown-item table-export"' . $table . ' data-format="' . $f . '" data-tenant="' . htmlspecialchars(_("Tenant"), ENT_QUOTES) . '" data-error="' . htmlspecialchars(_("Export failed"), ENT_QUOTES) . '">' . $labels[$f] . '</a>';
		}
		return $html . '</div></div>';
	}

	/**
	 * Numbers and dates that arrive as text. Long digit strings (serial numbers) and numbers
	 * with leading zeros stay text, Excel would change them.
	 */
	public static function typed_value(string $v)
	{
		if (preg_match('/^(0|-?[1-9]\d{0,14})$/', $v)) return (int) $v;
		if (preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d(:\d\d)?$/', $v)) {
			$date = date_create_immutable($v);
			if ($date !== false) return $date;
		}
		return $v;
	}

	/**
	 * Sends the file and ends the request.
	 *
	 * @param string   $format   csv or xlsx
	 * @param string   $name     file name without date and extension
	 * @param array    $columns  column titles
	 * @param iterable $rows     arrays with the values in the order of $columns
	 */
	public static function send(string $format, string $name, array $columns, iterable $rows): void
	{
		$file = tempnam(sys_get_temp_dir(), 'phpssl_ex_');
		try {
			// the file is complete before anything is sent, so errors can still be reported
			if ($format === 'xlsx') self::write_xlsx($file, $columns, $rows);
			else                    self::write_csv($file, $columns, $rows);

			$name = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $name), '_') . '_' . date('Y-m-d') . '.' . $format;
			while (ob_get_level() > 0) ob_end_clean();
			header('Content-Type: ' . ($format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8'));
			header('Content-Disposition: attachment; filename="' . $name . '"');
			header('Content-Length: ' . filesize($file));
			header('Cache-Control: no-store');
			readfile($file);
		}
		finally {
			@unlink($file);
		}
		exit;
	}

	public static function write_csv(string $file, array $columns, iterable $rows): void
	{
		$out = fopen($file, 'w');
		// BOM, otherwise Excel does not read the file as UTF-8
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, $columns, ',', '"', '');
		foreach ($rows as $row) {
			fputcsv($out, array_map([self::class, 'csv_value'], $row), ',', '"', '');
		}
		fclose($out);
	}

	/**
	 * Hostnames and certificate fields come from remote servers: a text that starts like a formula
	 * would be executed when the file is opened in a spreadsheet, so it is prefixed with '.
	 */
	private static function csv_value($v)
	{
		if ($v instanceof DateTimeInterface) return $v->format('Y-m-d H:i:s');
		if (is_int($v) || is_float($v))      return $v;
		$v = (string) $v;
		return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
	}

	public static function write_xlsx(string $file, array $columns, iterable $rows): void
	{
		$sheet = tempnam(sys_get_temp_dir(), 'phpssl_ex_');
		try {
			// rows go to a temp file, column widths are only known at the end
			$out    = fopen($sheet, 'w+');
			$body   = tmpfile();
			$widths = array_map(fn($c) => self::length($c) + 4, $columns);
			fwrite($body, self::xlsx_row(1, $columns, 2));
			$n = 1;
			foreach ($rows as $row) {
				$row = array_values($row);
				fwrite($body, self::xlsx_row(++$n, $row));
				foreach ($row as $i => $v) {
					$widths[$i] = max($widths[$i], $v instanceof DateTimeInterface ? 18 : self::length((string) $v) + 2);
				}
			}
			$last = self::column_name(count($columns) - 1);
			fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
				. '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>');
			foreach (array_values($widths) as $i => $w) {
				fwrite($out, '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . min($w, 60) . '" customWidth="1"/>');
			}
			fwrite($out, '</cols><sheetData>');
			rewind($body);
			stream_copy_to_stream($body, $out);
			fclose($body);
			fwrite($out, '</sheetData><autoFilter ref="A1:' . $last . $n . '"/></worksheet>');
			fclose($out);

			$ns  = 'http://schemas.openxmlformats.org';
			$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
			$zip = new ZipArchive();
			if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
				throw new Exception(_("Export failed"));
			}
			$zip->addFromString('[Content_Types].xml', $xml . '<Types xmlns="' . $ns . '/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
			$zip->addFromString('_rels/.rels', $xml . '<Relationships xmlns="' . $ns . '/package/2006/relationships"><Relationship Id="rId1" Type="' . $ns . '/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
			$zip->addFromString('xl/workbook.xml', $xml . '<workbook xmlns="' . $ns . '/spreadsheetml/2006/main" xmlns:r="' . $ns . '/officeDocument/2006/relationships"><sheets><sheet name="php-ssl" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'php-ssl\'!$A$1:$' . $last . '$' . $n . '</definedName></definedNames></workbook>');
			$zip->addFromString('xl/_rels/workbook.xml.rels', $xml . '<Relationships xmlns="' . $ns . '/package/2006/relationships"><Relationship Id="rId1" Type="' . $ns . '/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="' . $ns . '/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
			// cell styles: 0 = default, 1 = date, 2 = header
			$zip->addFromString('xl/styles.xml', $xml . '<styleSheet xmlns="' . $ns . '/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy\-mm\-dd\ hh:mm"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');
			$zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
			if (!$zip->close()) {
				throw new Exception(_("Export failed"));
			}
		}
		finally {
			@unlink($sheet);
		}
	}

	private static function xlsx_row(int $n, array $values, int $style = 0): string
	{
		$xml = '<row r="' . $n . '">';
		foreach (array_values($values) as $i => $v) {
			if ($v === null || $v === '') continue;
			$ref = self::column_name($i) . $n;
			if ($v instanceof DateTimeInterface) {
				// days since 1899-12-30, local time
				$xml .= '<c r="' . $ref . '" s="1"><v>' . round(($v->getTimestamp() + $v->getOffset()) / 86400 + 25569, 6) . '</v></c>';
			}
			elseif (is_int($v) || is_float($v)) {
				$xml .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
			}
			else {
				$v = (string) $v;
				// characters that are not allowed in XML
				$v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v);
				if (strlen($v) > self::MAX_CELL) $v = substr($v, 0, self::MAX_CELL);
				$xml .= '<c r="' . $ref . '" t="inlineStr"' . ($style ? ' s="' . $style . '"' : '') . '><is><t xml:space="preserve">' . htmlspecialchars($v, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</t></is></c>';
			}
		}
		return $xml . '</row>';
	}

	/** 0 => A, 25 => Z, 26 => AA */
	private static function column_name(int $i): string
	{
		for ($name = '', $i++; $i > 0; $i = intdiv($i - 1, 26)) {
			$name = chr(65 + ($i - 1) % 26) . $name;
		}
		return $name;
	}

	private static function length(string $s): int
	{
		return (int) preg_match_all('/./us', $s);
	}
}
