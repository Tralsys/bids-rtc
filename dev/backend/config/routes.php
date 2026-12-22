<?php

declare(strict_types=1);

use BidsRtc\Backend\Controller;
use BidsRtc\Backend\Utils;
use Psr\Container\ContainerInterface;
use Slim\App;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response as SlimResponse;

/**
 * ルート定義
 *
 * @var App $app
 * @var ContainerInterface $container
 */

// このファイルはindex.phpからrequireされ、$appと$containerが利用可能

/** @var ContainerInterface $container */
$container = $app->getContainer();

// API情報取得 — 認証なし
$app->get('/', function (Request $request, Response $response) use ($container) {
	$controller = new Controller\ApiInfoController(
		serverName: $container->get('app.name'),
		appVersion: $container->get('app.version'),
	);
	return $controller->getApiInfo($request, $response);
});

// クライアントアクセストークン取得 — 認証なし (raw refresh token を body で受ける)
$app->put('/client_token', function (Request $request, Response $response) use ($container) {
	$controller = new Controller\ClientManagementController(
		service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
		logger: $container->get(\Psr\Log\LoggerInterface::class),
	);
	return $controller->getClientAccessToken($request, $response);
});

// リフレッシュトークンローテーション — 認証なし (raw refresh token を body で受ける)
$app->post('/client_token/rotate', function (Request $request, Response $response) use ($container) {
	$controller = new Controller\ClientManagementController(
		service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
		logger: $container->get(\Psr\Log\LoggerInterface::class),
	);
	return $controller->rotateClientToken($request, $response);
});

// アプリケーション管理 — Firebase 認証必須
$app->group('/apps', function ($group) use ($container) {
	// アプリケーション作成
	$group->post('', function (Request $request, Response $response) use ($container) {
		$controller = new Controller\ApplicationManagementController(
			service: $container->get(\BidsRtc\Backend\Service\AppManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->postApplicationInfo($request, $response);
	});

	// アプリケーション情報取得
	$group->get('/{appId}', function (Request $request, Response $response, string $appId) use ($container) {
		$controller = new Controller\ApplicationManagementController(
			service: $container->get(\BidsRtc\Backend\Service\AppManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->getApplicationInfo($request, $response, ['appId' => $appId]);
	});
})->add($container->get(\BidsRtc\Backend\Middleware\AuthMiddleware::class));

// クライアント管理 — Firebase 認証必須
$app->group('/clients', function ($group) use ($container) {
	// クライアント一覧取得
	$group->get('', function (Request $request, Response $response) use ($container) {
		$controller = new Controller\ClientManagementController(
			service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->getClientInfoList($request, $response);
	});

	// クライアント登録
	$group->post('', function (Request $request, Response $response) use ($container) {
		$controller = new Controller\ClientManagementController(
			service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->registerClientInfo($request, $response);
	});

	// クライアント情報取得
	$group->get('/{clientId}', function (Request $request, Response $response, string $clientId) use ($container) {
		$controller = new Controller\ClientManagementController(
			service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->getClientInfo($request, $response, ['clientId' => $clientId]);
	});

	// クライアント削除
	$group->delete('/{clientId}', function (Request $request, Response $response, string $clientId) use ($container) {
		$controller = new Controller\ClientManagementController(
			service: $container->get(\BidsRtc\Backend\Service\ClientManagementService::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class),
		);
		return $controller->deleteClientInfo($request, $response, ['clientId' => $clientId]);
	});
})->add($container->get(\BidsRtc\Backend\Middleware\AuthMiddleware::class));

// SDP交換 — MyJwt 認証必須
$app->post('/offer', function (Request $request, Response $response) use ($container) {
	$controller = $container->get(\BidsRtc\Backend\Controller\SDPExchangeController::class);
	return $controller->registerOffer($request, $response);
})->add($container->get(\BidsRtc\Backend\Middleware\MyJwtAuthMiddleware::class));

$app->post('/answer', function (Request $request, Response $response) use ($container) {
	$controller = $container->get(\BidsRtc\Backend\Controller\SDPExchangeController::class);
	return $controller->registerAnswer($request, $response);
})->add($container->get(\BidsRtc\Backend\Middleware\MyJwtAuthMiddleware::class));

$app->get('/answer/{sdpId}', function (Request $request, Response $response, string $sdpId) use ($container) {
	$controller = $container->get(\BidsRtc\Backend\Controller\SDPExchangeController::class);
	return $controller->getAnswer($request, $response, ['sdpId' => $sdpId]);
})->add($container->get(\BidsRtc\Backend\Middleware\MyJwtAuthMiddleware::class));

$app->delete('/exchange/{sdpId}', function (Request $request, Response $response, string $sdpId) use ($container) {
	$controller = $container->get(\BidsRtc\Backend\Controller\SDPExchangeController::class);
	return $controller->deleteSDPExchange($request, $response, ['sdpId' => $sdpId]);
})->add($container->get(\BidsRtc\Backend\Middleware\MyJwtAuthMiddleware::class));

// 管理者API — Firebase 認証必須
$app->group('/admin', function ($group) use ($container) {
	$overview = new Controller\AdminOverviewController($container);
	$group->get('/status', [$overview, 'getStatus']);
	$group->get('/statistics', [$overview, 'getStatistics']);
	$group->get('/administrators', [$overview, 'getAdministrators']);

	// ログファイル一覧取得
	$group->get('/logs', function (Request $request, Response $response) use ($container) {
		$controller = new Controller\AdminController(
			logger: $container->get(\Psr\Log\LoggerInterface::class),
			config: [
				'admin.logs_dir' => $container->get('admin.logs_dir'),
			],
		);
		return $controller->getLogsList($request, $response);
	});

	// ログファイル内容取得
	$group->get('/logs/{filename}', function (Request $request, Response $response, string $filename) use ($container) {
		$controller = new Controller\AdminController(
			logger: $container->get(\Psr\Log\LoggerInterface::class),
			config: [
				'admin.logs_dir' => $container->get('admin.logs_dir'),
			],
		);
		return $controller->getLogContent($request, $response, ['filename' => $filename]);
	});
})->add(function (Request $request, RequestHandlerInterface $handler): Response {
	if (!Utils::getIsAdminRole($request)) {
		return Utils::withError(new SlimResponse(), 403, 'Forbidden: Admin role required')
			->withHeader('Cache-Control', 'no-store');
	}

	return $handler->handle($request)->withHeader('Cache-Control', 'no-store');
})->add($container->get(\BidsRtc\Backend\Middleware\AuthMiddleware::class));
