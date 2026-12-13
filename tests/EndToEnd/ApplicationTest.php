<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Application\DeliverNotifications\DeliverNotifications;
use App\Tests\Support\FakePush;
use App\Tests\Support\Subscriptions;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a device
 * registered, a test notification asked for, delivered by the worker's use case and read back in
 * the history through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(['status' => 'ok', 'checks' => ['database' => 'ok']], Responses::json($health));
        self::assertStringContainsString("notifier_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertStringContainsString("notifier_notifications{status=\"SENT\"} 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "notifier_send_test"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testATestNotificationReachesARegisteredDevice(): void
    {
        $kernel = TestContainer::kernel();
        $graphql = static fn (string $query, array $variables = []): mixed => Responses::json(
            $kernel->handle(Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables])),
        );

        $register = 'mutation($i: RegisterPushDeviceInput!) { registerPushDevice(input: $i) { pushDevice { id } } }';
        $graphql($register, ['i' => [
            'endpoint' => Subscriptions::endpoint('Phone'),
            'p256dh' => Subscriptions::p256dh(),
            'auth' => Subscriptions::auth(),
            'name' => 'Phone',
        ]]);
        $graphql('mutation { sendTestNotification { notification { id } } }');
        $kernel->container()->get(Pipelines::class)->run(DeliverNotifications::class, new DeliveryRound());
        $history = $graphql(
            '{ notifications { nodes { title status deliveries { device { name } status } } totalCount } }',
        );

        self::assertSame(['data' => ['notifications' => [
            'nodes' => [[
                'title' => 'Test notification',
                'status' => 'SENT',
                'deliveries' => [['device' => ['name' => 'Phone'], 'status' => 'SENT']],
            ]],
            'totalCount' => 1,
        ]]], $history);
        self::assertSame(['Phone'], $kernel->container()->get(FakePush::class)->devices());
    }
}
