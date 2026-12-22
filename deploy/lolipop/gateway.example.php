<?php

declare(strict_types=1);

return [
	'production_host' => 'rtc.example.com',
	'staging_host' => 'stg.rtc.example.com',
	'staging_public' => false, // true allows anonymous access to the staging site.
	'staging_allow_production_users' => false, // true allows any valid Firebase user to sign in.
	'staging_ips' => [], // Fixed public IP addresses of approved testers.
	'staging_users' => [], // Firebase UIDs reserved for tests. Empty denies all logins.
	'staging_key' => '', // Set a random 32+ character key before running Actions.
];
