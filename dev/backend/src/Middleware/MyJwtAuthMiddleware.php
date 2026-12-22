<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Middleware;

use BidsRtc\Backend\Constants;
use BidsRtc\Backend\RetValueOrError;
use BidsRtc\Backend\Repository\ClientTableRepository;
use BidsRtc\Backend\Service\MyJwtUtil;
use BidsRtc\Backend\Service\Auth\DpopProof;
use BidsRtc\Backend\Service\Auth\MyJwtClaims;
use BidsRtc\Backend\Utils;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

class MyJwtAuthMiddleware implements MiddlewareInterface
{
	public function __construct(
		private readonly MyJwtUtil $jwtUtil,
		private readonly DpopProof $dpop,
		private readonly ClientTableRepository $clients,
		private readonly ResponseFactoryInterface $responseFactory,
	) {
	}

	public function process(
		ServerRequestInterface $request,
		RequestHandlerInterface $handler,
	): ResponseInterface {
		$authHeader = $request->getHeaderLine('Authorization');
		$unauthorized = Utils::withError($this->responseFactory->createResponse(), 401, 'Invalid authorization')
			->withHeader('WWW-Authenticate', ['Bearer', 'DPoP algs="RS256"']);
		if (strlen($authHeader) > 8192 || !preg_match('/\A(Bearer|DPoP) ([A-Za-z0-9_.-]+)\z/i', $authHeader, $matches)) {
			return $unauthorized;
		}
		$isDpop = strcasecmp($matches[1], 'DPoP') === 0;
		$rawToken = $matches[2];

		try {
			$claims = $this->jwtUtil->parseAndValidate($rawToken);
			if ($claims->keyType !== MyJwtClaims::KEY_TYPE_ACCESS
				|| $isDpop !== ($claims->dpopThumbprint !== null)
				|| $isDpop !== $request->hasHeader('DPoP')) {
				return $unauthorized;
			}
			$client = $this->clients->selectOne(Utils::getHashedUserId($claims->uid), $claims->clientId);
			if ($client === null || !$client->app_id->equals($claims->appId)) {
				return $unauthorized;
			}
			if ($isDpop) {
				$this->dpop->verify($request, $claims->dpopThumbprint, $rawToken);
			}
		} catch (RetValueOrError $e) {
			return $e->getCode() === 503
				? $e->getResponseWithJson($this->responseFactory->createResponse())
				: $unauthorized;
		}

		// Set request attributes from claims
		$request = $request
			->withAttribute(Constants::ATTR_NAME_UID, $claims->uid)
			->withAttribute(Constants::ATTR_NAME_CLIENT_ID_FROM_TOKEN, $claims->clientId->toString())
			->withAttribute('appId', $claims->appId->toString())
			->withAttribute('tokenType', $claims->keyType);

		return $handler->handle($request);
	}
}
