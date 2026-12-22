<?php

declare(strict_types=1);

/**
 * デフォルト設定（本番環境）
 */
return [
  'mode' => 'prod',

  // Slim設定
  'slim.displayErrorDetails' => false,
  'slim.logErrors' => true,
  'slim.logErrorDetails' => false,

  // アプリケーション情報
  'app.name' => 'bids-rtc',
  'app.version' => '1.0.0',

  // ログ設定
  'logger.name' => 'bids-rtc',
  'logger.path' => __DIR__ . '/../../logs/app.log',
  'logger.level' => \Monolog\Level::Info,
  'logger.options' => [],

  // データベース設定
  'pdo.dsn' => getenv('DB_DSN') ?: 'mysql:host=mysql;dbname=signaling;charset=utf8mb4',
  'pdo.username' => getenv('DB_USERNAME') ?: 'signaling',
  'pdo.password' => getenv('DB_PASSWORD') ?: '',
  'pdo.options' => [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ],

  // Firebase設定
  'firebase.project_id' => getenv('FIREBASE_PROJECT_ID') ?: '',
  'firebase.sa_file' => __DIR__ . '/../../config/prod/firebase-sa.json',
  'firebase.api_token_cache_dir' => __DIR__ . '/../../cache/firebase/api_token',
  'firebase.auth.pubkey_cache_dir' => __DIR__ . '/../../cache/firebase/auth_pubkey',

  // JWT設定
  'my-auth.private_key' => __DIR__ . '/../../config/prod/jwt-private.pem',
  'my-auth.public_key' => __DIR__ . '/../../config/prod/jwt-public.pem',
  'my-auth.issuer' => 'bids-rtc',

  // CORS設定
  'cors.settings' => [
    \Neomerx\Cors\Contracts\Constants\CorsResponseHeaders::ALLOW_ORIGIN => array_values(array_filter(array_map('trim', explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: '')))),
    \Neomerx\Cors\Contracts\Constants\CorsResponseHeaders::ALLOW_METHODS => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],
    \Neomerx\Cors\Contracts\Constants\CorsResponseHeaders::ALLOW_HEADERS => ['Content-Type', 'Authorization', 'DPoP', 'X-Client-Id'],
    \Neomerx\Cors\Contracts\Constants\CorsResponseHeaders::MAX_AGE => 3600,
  ],

  // 管理者ログディレクトリ
  'admin.logs_dir' => __DIR__ . '/../../logs',
];
