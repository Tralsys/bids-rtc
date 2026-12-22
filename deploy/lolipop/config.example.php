<?php

declare(strict_types=1);

// Copy to ~/bids-rtc/shared/config.php and fill these in on the server.
return [
	'sdp.encryption_key' => 'replace-with-base64-of-32-random-bytes',
	'pdo.dsn' => 'mysql:host=replace-with-db-host;dbname=replace-with-db-name;charset=utf8mb4',
	'pdo.username' => 'replace-with-db-user',
	'pdo.password' => 'replace-with-db-password',
	'firebase.project_id' => 'replace-with-firebase-project-id',
	'firebase.sa_file' => __DIR__ . '/firebase-sa.json',
	'firebase.api_token_cache_dir' => __DIR__ . '/cache/api-token',
	'firebase.auth.pubkey_cache_dir' => __DIR__ . '/cache/auth-pubkey',
	'my-auth.private_key' => __DIR__ . '/jwt-private.pem',
	'my-auth.public_key' => __DIR__ . '/jwt-public.pem',
	'logger.path' => __DIR__ . '/logs/app.log',
	'admin.logs_dir' => __DIR__ . '/logs',
];
