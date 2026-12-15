<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\SaveEmailAddress\Data\AddressSaved;
use App\Application\SaveEmailAddress\Data\AddressToSave;
use App\Application\SaveEmailAddress\SaveEmailAddress;
use App\Application\SendTestNotification\Data\TestAsked;
use App\Application\SendTestNotification\SendTestNotification;
use App\Application\SetChannelOverride\Data\OverrideSet;
use App\Application\SetChannelOverride\Data\OverrideToSet;
use App\Application\SetChannelOverride\SetChannelOverride;
use App\Domain\Channels;
use App\Domain\EmailAddress;
use App\Domain\InvalidSettings;
use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Domain\Urgency;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test of the email settings in the admin API: the arguments made into the use cases'
 * commands (channel names from GraphQL's enum to the contract's), each answer in GraphQL's shape,
 * and the settings and history fields read from the stores.
 */
final class EmailSettingsEndpointTest extends TestCase
{
    public function testTheAddressIsTheCommandAndAProblemAUserError(): void
    {
        $save = StandIn::giving(new AddressSaved(EmailAddress::from('owner@example.org')));
        $answer = self::send(self::query(
            'mutation { setNotificationEmail(input: {address: "owner@example.org"}) { userErrors { code } } }',
        ), [SaveEmailAddress::class => $save]);

        self::assertEquals(new AddressToSave('owner@example.org'), $save->received());
        self::assertSame(['data' => ['setNotificationEmail' => ['userErrors' => []]]], Responses::json($answer));

        $refused = self::send(self::query(
            'mutation { setNotificationEmail(input: {address: "nope"}) '
            . '{ notificationSettings { emailAddress } userErrors { path code message } } }',
        ), [SaveEmailAddress::class => StandIn::giving(new InvalidSettings(['emailAddress' => 'One email address.']))]);
        self::assertSame(['data' => ['setNotificationEmail' => [
            'notificationSettings' => null,
            'userErrors' => [[
                'path' => ['input', 'emailAddress'],
                'code' => 'INVALID_SETTINGS',
                'message' => 'One email address.',
            ]],
        ]]], Responses::json($refused));
    }

    public function testChannelsAreSentInTheContractsNamesAndNullGoesBack(): void
    {
        $set = StandIn::giving(new OverrideSet('bills', Channels::PushThenEmail));
        self::send(self::query(
            'mutation { setNotificationChannels(input: {source: "bills", channels: PUSH_THEN_EMAIL}) '
            . '{ userErrors { code } } }',
        ), [SetChannelOverride::class => $set]);
        self::assertEquals(new OverrideToSet('bills', 'push-then-email'), $set->received());

        $back = StandIn::giving(new OverrideSet('bills', null));
        self::send(self::query(
            'mutation { setNotificationChannels(input: {source: "bills", channels: null}) { userErrors { code } } }',
        ), [SetChannelOverride::class => $back]);
        self::assertEquals(new OverrideToSet('bills', null), $back->received());
    }

    public function testATestByEmailIsTheCommand(): void
    {
        $test = StandIn::giving(new Notification(
            '01a27107-56df-7b9b-a174-24084c7e6578',
            'notifier',
            'test:1',
            'Test notification',
            null,
            null,
            Urgency::High,
            NotificationStatus::Queued,
            new DateTimeImmutable('2026-12-15T08:00:00Z'),
            new DateTimeImmutable('2026-12-15T08:10:00Z'),
            channels: Channels::Email,
        ));
        $answer = self::send(
            self::query('mutation { sendTestNotification(byEmail: true) { notification { channels } } }'),
            [SendTestNotification::class => $test],
        );

        self::assertEquals(new TestAsked(null, true), $test->received());
        self::assertSame(
            ['data' => ['sendTestNotification' => ['notification' => ['channels' => 'EMAIL']]]],
            Responses::json($answer),
        );
    }

    public function testTheSettingsShowTheAddressTheProblemTheOverridesAndTheSenders(): void
    {
        $container = TestContainer::create();
        $container->get(InMemoryNotifier::class)->saveEmailAddress(EmailAddress::from('owner@example.org'));
        $container->get(InMemoryNotifier::class)->saveChannelOverride('wornways', Channels::Both);

        $answer = $container->get(Pipelines::class)->run(AdminGraphQLEndpoint::class, self::query(
            '{ notificationSettings { emailAddress emailProblem channelOverrides { source channels } senders } }',
        ));

        self::assertSame(['data' => ['notificationSettings' => [
            'emailAddress' => 'owner@example.org',
            // the test container's email stand-in is not connected
            'emailProblem' => 'NOT_GRANTED',
            'channelOverrides' => [['source' => 'wornways', 'channels' => 'BOTH']],
            'senders' => [],
        ]]], Responses::json(self::answered($answer)));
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

        return self::answered($container->get(Pipelines::class)->run(AdminGraphQLEndpoint::class, $request));
    }

    private static function answered(mixed $answer): ResponseInterface
    {
        if (!$answer instanceof ResponseInterface) {
            throw new LogicException('The endpoint did not answer');
        }

        return $answer;
    }
}
