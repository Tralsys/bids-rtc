<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Service\Auth;

use BidsRtc\Backend\RetValueOrError;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use PDO;
use PDOException;
use Psr\Http\Message\ServerRequestInterface;

final class DpopProof
{
	private const int MAX_AGE = 60;
	private const int CLOCK_SKEW = 5;

	public function __construct(private readonly PDO $db, private readonly string $publicBaseUrl)
	{
	}

	public static function digest(string $value): string
	{
		return self::base64Url(hash('sha256', $value, true));
	}

	public function verify(
		ServerRequestInterface $request,
		?string $expectedThumbprint = null,
		?string $accessToken = null,
	): string {
		$error = new RetValueOrError(401, 'Invalid DPoP proof');
		if (!preg_match('~\Ahttps://[^/?#@\s]+(?:/[^?#\s]*)?\z~D', $this->publicBaseUrl)) {
			throw new RetValueOrError(503, 'DPoP is unavailable');
		}

		$headers = $request->getHeader('DPoP');
		$proof = $headers[0] ?? '';
		if (count($headers) !== 1 || strlen($proof) > 8192
			|| !preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $proof)) {
			throw $error;
		}

		try {
			[$encodedHeader] = explode('.', $proof, 2);
			$header = json_decode(JWT::urlsafeB64Decode($encodedHeader), true, 8, JSON_THROW_ON_ERROR);
			$jwk = $header['jwk'] ?? null;
			if (($header['typ'] ?? null) !== 'dpop+jwt' || ($header['alg'] ?? null) !== 'RS256'
				|| array_diff(array_keys($header), ['typ', 'alg', 'jwk'])
				|| !is_array($jwk) || ($jwk['kty'] ?? null) !== 'RSA'
				|| array_diff(array_keys($jwk), ['kty', 'n', 'e', 'alg', 'use', 'key_ops', 'kid'])
				|| ($jwk['e'] ?? null) !== 'AQAB' || !is_string($jwk['n'] ?? null)) {
				throw $error;
			}
			$modulus = JWT::urlsafeB64Decode($jwk['n']);
			if (strlen($modulus) < 256 || strlen($modulus) > 512 || ord($modulus[0]) < 128
				|| self::base64Url($modulus) !== $jwk['n']) {
				throw $error;
			}
			// RFC 7638 requires the public key members in lexicographic order.
			$public = ['e' => 'AQAB', 'kty' => 'RSA', 'n' => $jwk['n']];
			$thumbprint = self::digest(json_encode($public, JSON_THROW_ON_ERROR));
			$claims = JWT::decode($proof, JWK::parseKey($public, 'RS256'));
		} catch (\Exception | \TypeError) {
			throw $error;
		}

		$now = time();
		$target = rtrim($this->publicBaseUrl, '/') . $request->getUri()->getPath();
		if (($claims->htm ?? null) !== $request->getMethod() || ($claims->htu ?? null) !== $target
			|| !is_int($claims->iat ?? null) || $claims->iat < $now - self::MAX_AGE || $claims->iat > $now + self::CLOCK_SKEW
			|| !is_string($claims->jti ?? null) || !preg_match('/\A[\x21-\x7e]{1,128}\z/', $claims->jti)
			|| ($expectedThumbprint !== null && !hash_equals($expectedThumbprint, $thumbprint))
			|| ($accessToken !== null && (!is_string($claims->ath ?? null)
				|| !hash_equals(self::digest($accessToken), $claims->ath)))
			|| ($accessToken === null && property_exists($claims, 'ath'))) {
			throw $error;
		}

		$this->consume($thumbprint, $claims->jti, $now);
		return $thumbprint;
	}

	private static function base64Url(string $value): string
	{
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}

	private function consume(string $thumbprint, string $jti, int $now): void
	{
		// Keep records past the full acceptance window, including clock skew.
		try {
			$cleanup = $this->db->prepare('DELETE FROM dpop_replays WHERE expires_at < ? ORDER BY expires_at LIMIT 100');
			$cleanup->execute([$now]);
			$insert = $this->db->prepare('INSERT INTO dpop_replays (proof_id, expires_at) VALUES (?, ?)');
			$insert->execute([self::digest($thumbprint . ':' . $jti), $now + self::MAX_AGE + 2 * self::CLOCK_SKEW]);
		} catch (PDOException $e) {
			if (($e->errorInfo[1] ?? null) === 1062) {
				throw new RetValueOrError(401, 'Invalid DPoP proof');
			}
			throw new RetValueOrError(503, 'DPoP is unavailable');
		}
	}
}
