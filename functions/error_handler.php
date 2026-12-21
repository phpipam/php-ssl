<?php

/**
 * Global PHP error handler.
 *
 * Every PHP error, uncaught exception and fatal error is written to the
 * logs directory (default: <app>/logs, override with $error_log_dir in
 * config/config.php) as one JSON line in error-YYYY-MM-DD.log.
 *
 * Fatal errors and uncaught exceptions show the user a short message with
 * an error reference (e.g. E-20261221-3F9A12BC) that can be found in the
 * log file. Details (message, file, line) are shown to the user only when
 * $debugging is true. Warnings and notices are only logged.
 *
 * What is logged: error type, message, file, line, stack trace (function
 * names only, no arguments), request method, URL path and GET parameter
 * names, user id. Not logged: query string values, POST data, cookies,
 * session data or client IP, as they may contain secrets or personal data.
 *
 * Included at the top of functions/autoload.php, before anything else, so
 * that it also covers errors in config and class files.
 */
final class ErrorHandler
{
	/**
	 * Errors that stop execution
	 */
	private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

	/**
	 * At most this many non-fatal entries are written per request
	 */
	private const MAX_ENTRIES = 50;

	/**
	 * Non-fatal errors already logged in this request: key => count
	 * @var array
	 */
	private static array $seen = [];

	/**
	 * Number of entries written in this request
	 * @var int
	 */
	private static int $written = 0;

	/**
	 * Set once a fatal error was handled, so it is not reported twice
	 * @var bool
	 */
	private static bool $fatal_handled = false;

	/**
	 * Register the handlers
	 */
	public static function register(): void
	{
		set_error_handler([self::class, 'handle_error']);
		set_exception_handler([self::class, 'handle_exception']);
		register_shutdown_function([self::class, 'handle_shutdown']);
	}

	/**
	 * PHP errors, warnings, notices, deprecations
	 */
	public static function handle_error(int $errno, string $errstr, string $errfile = "", int $errline = 0): bool
	{
		// respect error_reporting() and the @ operator
		if (!(error_reporting() & $errno)) {
			return false;
		}

		// fatal user errors stop the request like an exception would
		if ($errno & self::FATAL) {
			self::fatal(self::type_name($errno), $errstr, $errfile, $errline, self::trace(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 1));
		}

		// same error in a loop: log it once per request
		$key = $errno . "|" . $errfile . "|" . $errline . "|" . $errstr;
		if (isset(self::$seen[$key])) {
			self::$seen[$key]++;
			return true;
		}
		self::$seen[$key] = 1;

		if (self::$written < self::MAX_ENTRIES) {
			self::write(self::reference(), self::type_name($errno), $errstr, $errfile, $errline, null);
		}

		// handled: do not run PHP's own handler as well
		return true;
	}

	/**
	 * Uncaught exceptions and errors (TypeError, ...)
	 */
	public static function handle_exception(Throwable $e): void
	{
		$message = get_class($e) . ": " . $e->getMessage();
		// keep the chain of previous exceptions
		for ($p = $e->getPrevious(); $p !== null; $p = $p->getPrevious()) {
			$message .= " | previous " . get_class($p) . ": " . $p->getMessage() . " (" . $p->getFile() . ":" . $p->getLine() . ")";
		}
		self::fatal("Uncaught exception", $message, $e->getFile(), $e->getLine(), self::trace($e->getTrace()));
	}

	/**
	 * Fatal errors that do not reach the error handler (E_ERROR, E_PARSE,
	 * out of memory, max execution time, ...)
	 */
	public static function handle_shutdown(): void
	{
		if (self::$fatal_handled) {
			return;
		}
		$e = error_get_last();
		if ($e !== null && ($e['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
			self::fatal(self::type_name($e['type']), $e['message'], $e['file'], $e['line'], null);
		}
	}

	/**
	 * Log a fatal error, show the reference and stop
	 */
	private static function fatal(string $type, string $message, string $file, int $line, ?array $trace): void
	{
		self::$fatal_handled = true;
		$ref = self::reference();
		self::write($ref, $type, $message, $file, $line, $trace);
		self::display($ref, $type . ": " . $message . " in " . $file . ":" . $line);
		exit(255);
	}

	/**
	 * Show the error reference to the user, in the format the caller expects
	 *
	 * @param string $ref     error reference
	 * @param string $details shown only when $debugging is true
	 */
	private static function display(string $ref, string $details): void
	{
		$debug = !empty($GLOBALS['debugging']);

		// CLI (cron)
		if (PHP_SAPI === "cli") {
			fwrite(STDERR, "Error [" . $ref . "]: " . $details . PHP_EOL);
			return;
		}

		// output already sent (part of the page) is kept; drop what is still buffered
		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		$text = self::t("An unexpected error occurred. Please report the error reference to your administrator.");

		// JSON endpoints
		if (self::wants_json()) {
			if (!headers_sent()) {
				http_response_code(500);
				header("Content-Type: application/json; charset=utf-8");
			}
			$out = ["success" => false, "error" => $text . " " . self::t("Error reference") . ": " . $ref, "reference" => $ref];
			if ($debug) {
				$out['details'] = $details;
			}
			print json_encode($out);
			return;
		}

		// HTML (pages and modals)
		if (!headers_sent()) {
			http_response_code(500);
			header("Content-Type: text/html; charset=utf-8");
		}
		$html  = "<div class='alert alert-danger php-error' data-error-ref='" . htmlspecialchars($ref, ENT_QUOTES) . "' style='margin:10px;'>";
		$html .= "<h4 class='alert-title'>" . htmlspecialchars(self::t("Error")) . "</h4>";
		$html .= "<div>" . htmlspecialchars($text) . "</div>";
		$html .= "<div style='margin-top:5px;'>" . htmlspecialchars(self::t("Error reference")) . ": <code class='user-select-all'>" . htmlspecialchars($ref) . "</code></div>";
		if ($debug) {
			$html .= "<pre style='margin-top:10px;white-space:pre-wrap;'>" . htmlspecialchars($details) . "</pre>";
		}
		$html .= "</div>";
		print $html;
	}

	/**
	 * JSON response expected? AJAX endpoints and explicit JSON requests
	 */
	private static function wants_json(): bool
	{
		$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? "", PHP_URL_PATH);
		if (str_starts_with($path, "/route/ajax/")) {
			return true;
		}
		return str_contains($_SERVER['HTTP_ACCEPT'] ?? "", "application/json");
	}

	/**
	 * Write one JSON line to the log file; falls back to PHP's error_log()
	 */
	private static function write(string $ref, string $type, string $message, string $file, int $line, ?array $trace): void
	{
		self::$written++;

		$entry = [
			"time"      => date("c"),
			"reference" => $ref,
			"type"      => $type,
			"message"   => $message,
			"file"      => $file,
			"line"      => $line,
		];
		if (PHP_SAPI === "cli") {
			$entry['script'] = implode(" ", array_map("basename", array_slice($_SERVER['argv'] ?? [], 0, 1))) . " " . implode(" ", array_slice($_SERVER['argv'] ?? [], 1));
		}
		else {
			$entry['method'] = $_SERVER['REQUEST_METHOD'] ?? "";
			$entry['path']   = (string) parse_url($_SERVER['REQUEST_URI'] ?? "", PHP_URL_PATH);
			// parameter names only, values may contain secrets (e.g. TSIG keys)
			if (!empty($_GET)) {
				$entry['get_params'] = array_keys($_GET);
			}
		}
		$user_id = self::user_id();
		if ($user_id !== null) {
			$entry['user_id'] = $user_id;
		}
		if ($trace) {
			$entry['trace'] = $trace;
		}

		$json = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

		$dir = self::log_dir();
		if ($dir !== null) {
			$log_file = $dir . "/error-" . date("Y-m-d") . ".log";
			$new = !file_exists($log_file);
			if (@file_put_contents($log_file, $json . PHP_EOL, FILE_APPEND | LOCK_EX) !== false) {
				// web server and cron may run as different users (same group)
				if ($new) {
					@chmod($log_file, 0660);
				}
				return;
			}
		}
		// logs directory missing or not writable
		error_log("php-ssl " . $json);
	}

	/**
	 * Writable logs directory, created if missing; null if not usable
	 */
	private static function log_dir(): ?string
	{
		$dir = !empty($GLOBALS['error_log_dir']) ? rtrim($GLOBALS['error_log_dir'], "/") : dirname(__DIR__) . "/logs";
		if (!is_dir($dir)) {
			@mkdir($dir, 02770, true);
		}
		return is_dir($dir) && is_writable($dir) ? $dir : null;
	}

	/**
	 * Logged-in user id, if known
	 */
	private static function user_id(): ?int
	{
		$user = $GLOBALS['user'] ?? null;
		if (is_object($user) && isset($user->id) && is_numeric($user->id)) {
			return (int) $user->id;
		}
		return null;
	}

	/**
	 * Unique error reference: E-YYYYMMDD-XXXXXXXX
	 */
	private static function reference(): string
	{
		try {
			$rand = bin2hex(random_bytes(4));
		} catch (Throwable $e) {
			$rand = substr(md5(uniqid("", true)), 0, 8);
		}
		return "E-" . date("Ymd") . "-" . strtoupper($rand);
	}

	/**
	 * Stack trace without arguments (they may contain secrets)
	 */
	private static function trace(array $frames, int $skip = 0): array
	{
		$out = [];
		foreach (array_slice($frames, $skip, 30) as $f) {
			$out[] = ($f['file'] ?? "[internal]") . ":" . ($f['line'] ?? 0) . " " . ($f['class'] ?? "") . ($f['type'] ?? "") . ($f['function'] ?? "") . "()";
		}
		return $out;
	}

	/**
	 * Readable error type
	 */
	private static function type_name(int $errno): string
	{
		return match ($errno) {
			E_ERROR             => "Fatal error",
			E_WARNING           => "Warning",
			E_PARSE             => "Parse error",
			E_NOTICE            => "Notice",
			E_CORE_ERROR        => "Core error",
			E_CORE_WARNING      => "Core warning",
			E_COMPILE_ERROR     => "Compile error",
			E_COMPILE_WARNING   => "Compile warning",
			E_USER_ERROR        => "User error",
			E_USER_WARNING      => "User warning",
			E_USER_NOTICE       => "User notice",
			E_RECOVERABLE_ERROR => "Recoverable error",
			E_DEPRECATED        => "Deprecated",
			E_USER_DEPRECATED   => "User deprecated",
			default             => "Error " . $errno,
		};
	}

	/**
	 * Translate if gettext is available
	 */
	private static function t(string $s): string
	{
		return function_exists("_") ? _($s) : $s;
	}
}

ErrorHandler::register();
