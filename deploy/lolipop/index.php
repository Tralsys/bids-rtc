<?php

declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
$stop = static function (int $status): never {
	http_response_code($status);
	exit;
};

// Only canonical path segments are routed. Query strings are passed through to the API.
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
if (!preg_match('~\A/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*/?)?\z~', $path)) {
	$stop(404);
}

$home = realpath(dirname(__DIR__, 2));
if ($home === false) {
	$stop(503);
}
$root = $home . '/bids-rtc';

// Require an exact canonical match, including every parent, so no link in the path can escape.
$regularFile = static fn(string $file): bool => realpath($file) === $file && is_file($file);

if (!$regularFile($root . '/shared/gateway.php') || !is_readable($root . '/shared/gateway.php')) {
	$stop(503);
}
$gateway = require $root . '/shared/gateway.php';
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
if (($_SERVER['HTTPS'] ?? '') !== 'on') {
	$stop(403);
}
$staging = $host === ($gateway['staging_host'] ?? null);
if (!$staging && $host !== ($gateway['production_host'] ?? null)) {
	$stop(404);
}
if ($staging) {
	$key = $gateway['staging_key'] ?? '';
	$provided = $_SERVER['HTTP_X_BIDS_STAGING_KEY'] ?? '';
	if (($gateway['staging_public'] ?? false) !== true
		&& !in_array($_SERVER['REMOTE_ADDR'] ?? '', $gateway['staging_ips'] ?? [], true)
		&& (strlen($key) < 32 || !hash_equals($key, $provided))) {
		$stop(403);
	}
	header('X-Robots-Tag: noindex');
}

$state = $regularFile($root . '/state') && is_readable($root . '/state') ? file($root . '/state', FILE_IGNORE_NEW_LINES) : [];
if (!is_array($state) || count($state) !== 4) {
	$stop(503);
}
[$production, $previous, $candidate] = $state;
$validId = static fn(string $id): bool => preg_match('/\A[0-9]+-[0-9]+\z/', $id) === 1;
$release = $production;
if ($staging) {
	if ($candidate !== '-') {
		$release = $candidate;
	} elseif ($previous !== '-') {
		$release = $previous;
	}
}
if (!$validId($release)) {
	$stop(503);
}
header('X-Bids-Release: ' . $release);
if ($path === '/health') {
	header('Content-Type: application/json');
	echo json_encode(['release' => $release]);
	exit;
}

$directory = $root . '/releases/' . $release;
if ($path === '/api' || str_starts_with($path, '/api/')) {
	$config = $root . ($staging ? '/shared/staging.php' : '/shared/config.php');
	$entrypoint = $directory . '/backend/public/index.php';
	if (!$regularFile($config) || !is_readable($config) || !$regularFile($entrypoint)) {
		$stop(503);
	}
	define('BIDS_RTC_CONFIG_FILE', $config);
	if ($staging) {
		define('BIDS_RTC_STAGING_USERS', ($gateway['staging_allow_production_users'] ?? false) === true
			? null
			: ($gateway['staging_users'] ?? []));
	}
	define('BIDS_RTC_BASE_PATH', '/api');
	define('BIDS_RTC_PUBLIC_ORIGIN', 'https://' . $host);
	require $entrypoint;
	exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
	$stop(405);
}
$types = [
	'html' => 'text/html; charset=UTF-8', 'js' => 'text/javascript; charset=UTF-8',
	'css' => 'text/css; charset=UTF-8', 'json' => 'application/json',
	'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon',
	'webp' => 'image/webp', 'woff2' => 'font/woff2',
];
$immutable = false;
if (preg_match(
	'~\A/static/([0-9]+-[0-9]+)/(assets/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:js|css|svg|png|ico|webp|woff2)|i18n/(?:en|ja)\.json)\z~',
	$path,
	$matches,
)) {
	[, $assetRelease, $name] = $matches;
	$allowed = $staging ? [$release] : [$production, $previous];
	if (!in_array($assetRelease, $allowed, true)) {
		$stop(404);
	}
	$file = $root . '/releases/' . $assetRelease . '/frontend/' . $name;
	$immutable = !$staging;
} elseif ($path === '/index.php' || (
	!in_array(explode('/', $path)[1] ?? '', ['static', 'health'], true)
	&& preg_match('~\A/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]*\z~', $path)
)) {
	$file = $directory . '/frontend/index.html';
} else {
	$stop(404);
}
$type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? null;
if ($type === null || !$regularFile($file)) {
	$stop(404);
}
if ($immutable) {
	header('Cache-Control: public, max-age=86400, immutable');
}
header('Content-Type: ' . $type);
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
	readfile($file);
}
