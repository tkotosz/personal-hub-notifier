<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\ClearNotificationHistory\ClearNotificationHistory;
use App\Application\ClearNotificationHistory\Data\Cleared;
use App\Application\ClearNotificationHistory\Data\HistoryToClear;
use App\Application\DeleteNotification\Data\Deleted;
use App\Application\DeleteNotification\Data\NotificationToDelete;
use App\Application\DeleteNotification\DeleteNotification;
use App\Application\RegisterPushDevice\Data\DeviceToRegister;
use App\Application\RegisterPushDevice\RegisterPushDevice;
use App\Application\SendTestNotification\Data\TestAsked;
use App\Application\SendTestNotification\SendTestNotification;
use App\Application\UpdateNotificationSettings\UpdateNotificationSettings;
use App\Domain\InvalidDevice;
use App\Domain\InvalidSettings;
use App\Domain\Notification;
use App\Domain\NotificationKind;
use App\Domain\NotificationStatus;
use App\Domain\NotificationStillWaiting;
use App\Domain\PushDevice;
use App\Domain\UnknownDevice;
use App\Domain\UnknownNotification;
use App\Domain\Urgency;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the GraphQL request read, the arguments made into the use cases'
 * commands, and each result and error answered in GraphQL's shape (user errors, GraphQL errors),
 * a device's endpoint never in an answer.
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testARegisteredDeviceIsAnsweredWithoutItsEndpoint(): void
    {
        $register = StandIn::giving(new PushDevice(
            '01a28000-0000-7000-8000-000000000001',
            'Phone',
            'https://push.example/secret',
            'p',
            'a',
            new DateTimeImmutable('2026-12-14T09:00:00.123Z'),
        ));

        $answer = self::send(self::query(
            'mutation($i: RegisterPushDeviceInput!) { registerPushDevice(input: $i) '
            . '{ pushDevice { id name registeredAt lastSentAt } userErrors { code } } }',
            ['i' => ['endpoint' => 'https://push.example/secret', 'p256dh' => 'p', 'auth' => 'a', 'name' => 'Phone']],
        ), [RegisterPushDevice::class => $register]);

        self::assertEquals(
            new DeviceToRegister('https://push.example/secret', 'p', 'a', 'Phone'),
            $register->received(),
        );
        self::assertSame(['data' => ['registerPushDevice' => [
            'pushDevice' => [
                'id' => '01a28000-0000-7000-8000-000000000001',
                'name' => 'Phone',
                'registeredAt' => '2026-12-14T09:00:00.123Z',
                'lastSentAt' => null,
            ],
            'userErrors' => [],
        ]]], Responses::json($answer));
        self::assertStringNotContainsString('secret', (string) $answer->getBody());
    }

    public function testAWrongDeviceIsAUserErrorPerField(): void
    {
        $answer = self::send(self::query(
            'mutation { registerPushDevice(input: {endpoint: "x", p256dh: "p", auth: "a", name: ""}) '
            . '{ pushDevice { id } userErrors { path code } } }',
        ), [RegisterPushDevice::class => StandIn::giving(new InvalidDevice(['endpoint' => 'e', 'name' => 'n']))]);

        self::assertSame(['data' => ['registerPushDevice' => ['pushDevice' => null, 'userErrors' => [
            ['path' => ['input', 'endpoint'], 'code' => 'INVALID_DEVICE'],
            ['path' => ['input', 'name'], 'code' => 'INVALID_DEVICE'],
        ]]]], Responses::json($answer));
    }

    public function testATestToAnUnknownDeviceIsNotFound(): void
    {
        $test = StandIn::giving(new UnknownDevice('01a28000-0000-7000-8000-000000000009'));

        $answer = self::send(self::query(
            'mutation { sendTestNotification(deviceId: "01a28000-0000-7000-8000-000000000009") '
            . '{ notification { id } userErrors { path code } } }',
        ), [SendTestNotification::class => $test]);

        self::assertEquals(new TestAsked('01a28000-0000-7000-8000-000000000009'), $test->received());
        self::assertSame(['data' => ['sendTestNotification' => ['notification' => null, 'userErrors' => [
            ['path' => ['deviceId'], 'code' => 'NOT_FOUND'],
        ]]]], Responses::json($answer));
    }

    public function testANotificationIsAnsweredWithItsGroupAndStickiness(): void
    {
        $test = StandIn::giving(new Notification(
            '01a28000-0000-7000-8000-000000000001',
            'automations',
            'k',
            'Lunch',
            null,
            null,
            Urgency::Normal,
            NotificationStatus::Queued,
            new DateTimeImmutable('2026-12-22T11:00:00Z'),
            new DateTimeImmutable('2026-12-23T11:00:00Z'),
            group: 'reminder:1',
            sticky: true,
        ));

        $answer = self::send(
            self::query('mutation { sendTestNotification { notification { group sticky } } }'),
            [SendTestNotification::class => $test],
        );

        self::assertSame(
            ['data' => ['sendTestNotification' => ['notification' => ['group' => 'reminder:1', 'sticky' => true]]]],
            Responses::json($answer),
        );
    }

    public function testAWithdrawalIsAnsweredAsOneWithItsStatus(): void
    {
        $test = StandIn::giving(new Notification(
            '01a28000-0000-7000-8000-000000000001',
            'automations',
            'w1',
            'Done: Lunch',
            null,
            null,
            Urgency::High,
            NotificationStatus::Sent,
            new DateTimeImmutable('2026-12-22T11:00:00Z'),
            new DateTimeImmutable('2026-12-23T11:00:00Z'),
            group: 'reminder:1',
            kind: NotificationKind::Withdrawal,
        ));

        $answer = self::send(
            self::query('mutation { sendTestNotification { notification { kind status } } }'),
            [SendTestNotification::class => $test],
        );

        self::assertSame(
            ['data' => ['sendTestNotification' => ['notification' => ['kind' => 'WITHDRAWAL', 'status' => 'SENT']]]],
            Responses::json($answer),
        );
    }

    public function testADeletedNotificationIsAnsweredWithItsId(): void
    {
        $delete = StandIn::giving(new Deleted('01a28000-0000-7000-8000-000000000001'));

        $answer = self::send(self::query(
            'mutation { deleteNotification(id: "01a28000-0000-7000-8000-000000000001") '
            . '{ deletedId userErrors { path code } } }',
        ), [DeleteNotification::class => $delete]);

        self::assertEquals(new NotificationToDelete('01a28000-0000-7000-8000-000000000001'), $delete->received());
        self::assertSame(['data' => ['deleteNotification' => [
            'deletedId' => '01a28000-0000-7000-8000-000000000001',
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, string}> */
    public static function notDeleted(): iterable
    {
        yield 'unknown' => [new UnknownNotification('01a28000-0000-7000-8000-000000000001'), 'NOT_FOUND'];
        yield 'still waiting' => [new NotificationStillWaiting(new Notification(
            '01a28000-0000-7000-8000-000000000001',
            'matters',
            'key',
            'Title',
            null,
            null,
            Urgency::Normal,
            NotificationStatus::Queued,
            new DateTimeImmutable('2026-12-16T09:00:00Z'),
            new DateTimeImmutable('2026-12-17T09:00:00Z'),
        )), 'NOT_FINISHED'];
    }

    #[DataProvider('notDeleted')]
    public function testANotificationNotDeletedIsAUserError(object $result, string $code): void
    {
        $answer = self::send(self::query(
            'mutation { deleteNotification(id: "01a28000-0000-7000-8000-000000000001") '
            . '{ deletedId userErrors { path code } } }',
        ), [DeleteNotification::class => StandIn::giving($result)]);

        self::assertSame(['data' => ['deleteNotification' => ['deletedId' => null, 'userErrors' => [
            ['path' => ['id'], 'code' => $code],
        ]]]], Responses::json($answer));
    }

    public function testClearingTheHistoryAnswersHowManyWereRemoved(): void
    {
        $clear = StandIn::giving(new Cleared(143));

        $answer = self::send(
            self::query('mutation { clearNotificationHistory { removed userErrors { code } } }'),
            [ClearNotificationHistory::class => $clear],
        );

        self::assertEquals(new HistoryToClear(), $clear->received());
        self::assertSame(
            ['data' => ['clearNotificationHistory' => ['removed' => 143, 'userErrors' => []]]],
            Responses::json($answer),
        );
    }

    public function testWrongSettingsAreUserErrors(): void
    {
        $answer = self::send(self::query(
            'mutation { updateNotificationSettings(input: {quietHoursStart: "25:00", timeZone: "x"}) '
            . '{ notificationSettings { timeZone } userErrors { path code } } }',
        ), [UpdateNotificationSettings::class => StandIn::giving(new InvalidSettings(['timeZone' => 'z']))]);

        self::assertSame(['data' => ['updateNotificationSettings' => ['notificationSettings' => null, 'userErrors' => [
            ['path' => ['input', 'timeZone'], 'code' => 'INVALID_SETTINGS'],
        ]]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $broke = StandIn::giving(new BrokenPipe(new RuntimeException('database down'), 'KeepDevice'));

        $answer = self::send(self::query(
            'mutation { registerPushDevice(input: {endpoint: "x", p256dh: "p", auth: "a", name: "n"}) '
            . '{ pushDevice { id } } }',
        ), [RegisterPushDevice::class => $broke]);

        $json = Responses::json($answer);
        self::assertSame(200, $answer->getStatusCode());
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testThePublicKeyAndTheDefaultSettingsAreRead(): void
    {
        $answer = self::send(
            self::query('{ pushPublicKey notificationSettings { quietHoursStart quietHoursEnd timeZone } }'),
        );

        self::assertSame(['data' => [
            'pushPublicKey' => TestContainer::PUBLIC_KEY,
            'notificationSettings' => [
                'quietHoursStart' => '22:00',
                'quietHoursEnd' => '07:00',
                'timeZone' => 'Europe/Budapest',
            ],
        ]], Responses::json($answer));
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $useCases */
    private static function send(ServerRequestInterface $request, array $useCases = []): ResponseInterface
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($useCases),
        ]);
        $answer = $container->get(Pipelines::class)->run(AdminGraphQLEndpoint::class, $request);
        if ($answer instanceof NotAccepted || $answer instanceof BrokenPipe) {
            throw new LogicException('The endpoint did not answer');
        }

        return $answer;
    }
}
