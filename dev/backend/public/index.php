<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use DI\Bridge\Slim\Bridge;
use DI\ContainerBuilder;
use Slim\Factory\ServerRequestCreatorFactory;

// 環境判定
$env = defined('BIDS_RTC_CONFIG_FILE') ? 'prod' : match (strtolower($_SERVER['APP_ENV'] ?? getenv('APP_ENV') ?: 'prod')) {
	'development', 'dev' => 'dev',
	'test' => 'test',
	default => 'prod',
};

if ($env === 'prod' && getenv('FIREBASE_AUTH_EMULATOR_HOST')) {
	http_response_code(503);
	exit;
}

// PHP-DI ContainerBuilderのインスタンス化
$builder = new ContainerBuilder();

$builder->addDefinitions([
	'dpop.public_base_url' => getenv('DPOP_PUBLIC_BASE_URL') ?: '',
	'sdp.encryption_key' => getenv('SDP_ENCRYPTION_KEY') ?: '',
]);

// 設定の読み込み
$builder->addDefinitions(__DIR__ . "/../config/{$env}/default.php");

$userConfig = defined('BIDS_RTC_CONFIG_FILE') ? BIDS_RTC_CONFIG_FILE : __DIR__ . "/../config/{$env}/config.php";
if (file_exists($userConfig)) {
	$builder->addDefinitions($userConfig);
}

// 依存関係の設定
$builder->addDefinitions(__DIR__ . '/../config/dependencies.php');

// コンテナのビルド
$container = $builder->build();

// Slimアプリケーションのインスタンス化
$app = Bridge::create($container);

// ミドルウェアの登録
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();

// エラーミドルウェア
$errorMiddleware = $app->addErrorMiddleware(
	$container->get('slim.displayErrorDetails'),
	$container->get('slim.logErrors'),
	$container->get('slim.logErrorDetails'),
);

$errorMiddleware->setDefaultErrorHandler(function ($request, $exception, $displayErrorDetails, $logErrors, $logErrorDetails) use ($container) {
	$logger = $container->get(\Psr\Log\LoggerInterface::class);
	$logger->error($exception->getMessage(), ['exception' => $exception]);

	$statusCode = $exception instanceof \Slim\Exception\HttpException ? $exception->getCode() : 500;
	if ($statusCode < 400 || $statusCode >= 600) {
		$statusCode = 500;
	}

	$payload = ['error' => $statusCode >= 500 ? 'Internal server error' : $exception->getMessage()];
	if ($displayErrorDetails) {
		$payload['trace'] = $exception->getTraceAsString();
	}

	$response = new \Slim\Psr7\Response($statusCode);
	$response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
	return $response->withHeader('Content-Type', 'application/json');
});

$app->add(new \BidsRtc\Backend\Middleware\CorsMiddleware($container->get('cors.settings')));

// Custom NotFound and NotAllowed handlers for CORS
$app->setBasePath(defined('BIDS_RTC_BASE_PATH') ? BIDS_RTC_BASE_PATH : '');

// ルートの登録
require __DIR__ . '/../config/routes.php';

// リクエストの処理
$serverRequestCreator = ServerRequestCreatorFactory::create();
$request = $serverRequestCreator->createServerRequestFromGlobals();
$response = $app->handle($request);

// レスポンスの送信
$responseEmitter = new \Slim\ResponseEmitter();
$responseEmitter->emit($response);
