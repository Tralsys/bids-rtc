<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Tests\Unit\Middleware;

use BidsRtc\Backend\Middleware\AuthMiddleware;
use BidsRtc\Backend\Utils;
use Kreait\Firebase\Contract\Auth;
use Lcobucci\JWT\Token\DataSet;
use Lcobucci\JWT\UnencryptedToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\NullLogger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class AuthMiddlewareTest extends TestCase
{
    public static function stagingRoles(): array
    {
        return [
            'admin with public sign-in' => [null, 'admin', 200],
            'admin on staging allowlist' => [['test-user'], 'admin', 200],
            'admin missing from staging allowlist' => [['other-user'], 'admin', 401],
            'user without admin claim' => [null, null, 403],
        ];
    }

    #[DataProvider('stagingRoles')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStagingUsesVerifiedFirebaseRoles(?array $allowlist, ?string $role, int $expectedStatus): void
    {
        define('BIDS_RTC_STAGING_USERS', $allowlist);
        putenv('FIREBASE_AUTH_EMULATOR_HOST');

        $claims = $role === null ? ['sub' => 'test-user'] : ['sub' => 'test-user', 'role' => $role];
        $verifiedToken = $this->createConfiguredMock(UnencryptedToken::class, ['claims' => new DataSet($claims, '')]);
        $auth = $this->createMock(Auth::class);
        $auth->expects(self::once())->method('verifyIdToken')->with('id-token', true)->willReturn($verifiedToken);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($expectedStatus === 401 ? self::never() : self::once())->method('handle')
            ->willReturnCallback(static fn($request) => new Response(Utils::getIsAdminRole($request) ? 200 : 403));

        $request = (new ServerRequestFactory())->createServerRequest('GET', '/admin/status')
            ->withHeader('Authorization', 'Bearer id-token');
        $response = (new AuthMiddleware($auth, new NullLogger()))->process($request, $handler);

        self::assertSame($expectedStatus, $response->getStatusCode());
    }
}
