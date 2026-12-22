<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

final class CorsMiddleware implements MiddlewareInterface
{
	public function __construct(private readonly array $settings)
	{
	}

	public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
	{
		$preflight = $request->getMethod() === 'OPTIONS';
		$response = $preflight ? new Response(204) : $handler->handle($request);
		$response = $response->withAddedHeader('Vary', 'Origin');
		$origin = $request->getHeaderLine('Origin');
		$origins = (array) ($this->settings['Access-Control-Allow-Origin'] ?? []);
		if ($origin === '' || (!in_array($origin, $origins, true) && !in_array('*', $origins, true))) {
			return $response;
		}

		$response = $response
			->withHeader('Access-Control-Allow-Origin', in_array('*', $origins, true) ? '*' : $origin)
			->withHeader('Access-Control-Expose-Headers', 'WWW-Authenticate');
		if (!$preflight) {
			return $response;
		}

		return $response
			->withHeader('Access-Control-Allow-Methods', implode(', ', $this->settings['Access-Control-Allow-Methods']))
			->withHeader('Access-Control-Allow-Headers', implode(', ', $this->settings['Access-Control-Allow-Headers']))
			->withHeader('Access-Control-Max-Age', (string) $this->settings['Access-Control-Max-Age']);
	}
}
