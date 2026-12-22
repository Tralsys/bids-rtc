<?php

declare(strict_types=1);

namespace BidsRtc\Backend\Tests\Unit\Controller;

use BidsRtc\Backend\Constants;
use BidsRtc\Backend\Controller\AdminController;
use DI\ContainerBuilder;
use Monolog\Level;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

final class AdminControllerTest extends TestCase
{
    public function testListsAndReadsCurrentAndExistingRotatedLogs(): void
    {
        $logDir = sys_get_temp_dir() . '/bids-rtc-logs-' . bin2hex(random_bytes(8));
        mkdir($logDir, 0700);

        try {
            $builder = new ContainerBuilder();
            $builder->addDefinitions(dirname(__DIR__, 3) . '/config/dependencies.php');
            $builder->addDefinitions([
                'logger.name' => 'test',
                'logger.path' => $logDir . '/app.log',
                'logger.level' => Level::Info,
            ]);
            $logger = $builder->build()->get(LoggerInterface::class);
            $logger->info('Current log entry');
            $currentLog = basename(glob($logDir . '/*')[0]);
            self::assertMatchesRegularExpression('/\Aapp\.\d{4}-\d{2}-\d{2}\.log\z/', $currentLog);

            file_put_contents($logDir . '/app.2000-01-01.log.log', "Previous log entry\n");
            file_put_contents($logDir . '/access.log.2000-01-01', "Access log entry\n");
            file_put_contents($logDir . '/private.2000-01-01.log', "Unrelated file\n");

            $controller = new AdminController($logger, ['admin.logs_dir' => $logDir]);
            $request = (new ServerRequestFactory())->createServerRequest('GET', '/admin/logs')
                ->withAttribute(Constants::ATTR_NAME_USER_ROLE, Constants::ROLE_ADMIN);
            $response = $controller->getLogsList($request, new Response());
            self::assertSame(200, $response->getStatusCode());
            $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            self::assertEqualsCanonicalizing(
                [$currentLog, 'app.2000-01-01.log.log', 'access.log.2000-01-01'],
                array_column($body['logs'], 'name'),
            );

            foreach ([
                $currentLog => 'Current log entry',
                'app.2000-01-01.log.log' => 'Previous log entry',
                'access.log.2000-01-01' => 'Access log entry',
            ] as $filename => $entry) {
                $response = $controller->getLogContent($request, new Response(), ['filename' => $filename]);
                self::assertSame(200, $response->getStatusCode());
                $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
                self::assertStringContainsString($entry, $body['content']);
            }
        } finally {
            foreach (glob($logDir . '/*') as $file) {
                unlink($file);
            }
            rmdir($logDir);
        }
    }
}
