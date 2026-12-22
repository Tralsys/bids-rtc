<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Controller;

use BidsRtc\Backend\Constants;
use BidsRtc\Backend\Service\SDPExchangeService;
use BidsRtc\Backend\Utils;
use Kreait\Firebase\Contract\Auth;
use PDO;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class AdminOverviewController
{
	public function __construct(private readonly ContainerInterface $container)
	{
	}

	public function getStatus(Request $request, Response $response): Response
	{
		try {
			$databaseAvailable = (int) $this->container->get(PDO::class)->query('SELECT 1')->fetchColumn() === 1;
		} catch (\Exception) {
			$databaseAvailable = false;
		}

		return Utils::withJson($response, [
			'apiVersion' => $this->container->get('app.version'),
			'databaseAvailable' => $databaseAvailable,
			'checkedAt' => Utils::getUtcNow()->format(DATE_ATOM),
		]);
	}

	public function getStatistics(Request $request, Response $response): Response
	{
		$now = Utils::getUtcNow();
		$registrationSince = (clone $now)->modify('-24 hours')->format('Y-m-d H:i:s');
		$offerWindowMinutes = SDPExchangeService::OFFER_CHECK_WITHIN_MINUTE;
		$offerSince = (clone $now)->modify("-{$offerWindowMinutes} minutes")->format('Y-m-d H:i:s.u');

		try {
			$pdo = $this->container->get(PDO::class);
			$registrations = $pdo->prepare(<<<SQL
				SELECT
					(SELECT COUNT(*) FROM applications WHERE deleted_at IS NULL) AS applications,
					(SELECT COUNT(*) FROM applications WHERE deleted_at IS NULL AND created_at >= :app_since) AS new_applications,
					(SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL) AS clients,
					(SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL AND created_at >= :client_since) AS new_clients
				SQL);
			$registrations->execute(['app_since' => $registrationSince, 'client_since' => $registrationSince]);
			$counts = $registrations->fetch(PDO::FETCH_ASSOC);

			$signaling = $pdo->prepare(<<<SQL
				SELECT
					COUNT(*) AS offers,
					COUNT(answer) AS answered,
					COUNT(CASE WHEN answer IS NULL AND deleted_at IS NULL THEN 1 END) AS pending,
					MIN(CASE WHEN answer IS NULL AND deleted_at IS NULL THEN created_at END) AS oldest_pending_at
				FROM sdp
				WHERE created_at >= :offer_since
				SQL);
			$signaling->execute(['offer_since' => $offerSince]);
			$offers = $signaling->fetch(PDO::FETCH_ASSOC);
		} catch (\Exception) {
			return Utils::withError($response, 503, 'Statistics unavailable');
		}

		$oldestPendingAt = $offers['oldest_pending_at'];
		$oldestPendingSeconds = $oldestPendingAt === null ? null : max(0, $now->getTimestamp()
			- (new \DateTimeImmutable($oldestPendingAt, new \DateTimeZone('UTC')))->getTimestamp());

		return Utils::withJson($response, [
			'checkedAt' => $now->format(DATE_ATOM),
			'signaling' => [
				'windowMinutes' => $offerWindowMinutes,
				'offers' => (int) $offers['offers'],
				'answered' => (int) $offers['answered'],
				'pending' => (int) $offers['pending'],
				'oldestPendingSeconds' => $oldestPendingSeconds,
			],
			'registrations' => [
				'applications' => (int) $counts['applications'],
				'newApplications' => (int) $counts['new_applications'],
				'clients' => (int) $counts['clients'],
				'newClients' => (int) $counts['new_clients'],
			],
		]);
	}

	public function getAdministrators(Request $request, Response $response): Response
	{
		$administrators = [];

		try {
			foreach ($this->container->get(Auth::class)->listUsers(maxResults: PHP_INT_MAX) as $user) {
				if (($user->customClaims['role'] ?? null) === Constants::ROLE_ADMIN) {
					$administrators[] = [
						'uid' => $user->uid,
						'email' => $user->email,
						'displayName' => $user->displayName,
						'disabled' => $user->disabled,
					];
				}
			}
		} catch (\Exception) {
			return Utils::withError($response, 503, 'Administrator list unavailable');
		}

		return Utils::withJson($response, ['administrators' => $administrators]);
	}
}
