<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Service;

use BidsRtc\Backend\RetValueOrError;

class SDPEncryptAndDecrypt
{
	private const string METHOD = 'aes-256-gcm';
	private const string VERSION = "\x01";
	private const int NONCE_LENGTH = 12;
	private const int TAG_LENGTH = 16;

	private readonly string $key;

	public function __construct(string $encodedKey)
	{
		$key = base64_decode($encodedKey, true);
		if ($key === false || strlen($key) !== 32) {
			throw new RetValueOrError(503, 'SDP encryption is unavailable');
		}
		$this->key = $key;
	}

	public function encrypt(string $rawUserId, string $plain): string
	{
		$nonce = random_bytes(self::NONCE_LENGTH);
		$encrypted = openssl_encrypt(
			$plain, self::METHOD, $this->key, OPENSSL_RAW_DATA, $nonce, $tag,
			'bids-rtc:sdp:v1:' . $rawUserId, self::TAG_LENGTH,
		);
		if ($encrypted === false) {
			throw new RetValueOrError(503, 'SDP encryption is unavailable');
		}
		return self::VERSION . $nonce . $tag . $encrypted;
	}

	public function decrypt(string $rawUserId, string $protected): ?string
	{
		$tagOffset = 1 + self::NONCE_LENGTH;
		$dataOffset = $tagOffset + self::TAG_LENGTH;
		if (strlen($protected) < $dataOffset || $protected[0] !== self::VERSION) {
			return null;
		}
		$plain = openssl_decrypt(
			substr($protected, $dataOffset), self::METHOD, $this->key, OPENSSL_RAW_DATA,
			substr($protected, 1, self::NONCE_LENGTH), substr($protected, $tagOffset, self::TAG_LENGTH),
			'bids-rtc:sdp:v1:' . $rawUserId,
		);
		return $plain === false ? null : $plain;
	}
}
