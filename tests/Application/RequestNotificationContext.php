<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
use App\Domain\Notification;
use App\Domain\NotificationAction;
use App\Domain\NotificationStatus;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RequestData;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RequestNotification use case (features/request_notification.feature). */
final class RequestNotificationContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When(':service asks to notify the owner :title with key :key')]
    public function serviceAsks(string $service, string $title, string $key): void
    {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title]);
    }

    #[When(':service asks to notify the owner with:')]
    public function serviceAsksWith(string $service, TableNode $data): void
    {
        $this->ask($service, RequestData::from($data));
    }

    #[When(':service asks to notify the owner with a title of :length characters')]
    public function serviceAsksWithALongTitle(string $service, int $length): void
    {
        $this->ask($service, ['dedupeKey' => 'long', 'title' => str_repeat('a', $length)]);
    }

    #[Then('the queued notification has the group :group, is sticky and silent, and has the actions :titles')]
    public function theQueuedNotificationCarries(string $group, string $titles): void
    {
        $request = $this->request();
        Assert::same($request->status, NotificationStatus::Queued);
        Assert::same($request->group, $group);
        Assert::true($request->sticky);
        Assert::true($request->silent);
        $actions = array_map(static fn (NotificationAction $action): string => $action->title, $request->actions);
        Assert::same(implode(', ', $actions), $titles);
    }

    #[Then('the queued notification has no group, is not sticky or silent, and has no actions')]
    public function theQueuedNotificationCarriesNothing(): void
    {
        $request = $this->request();
        Assert::same($request->status, NotificationStatus::Queued);
        Assert::null($request->group);
        Assert::false($request->sticky);
        Assert::false($request->silent);
        Assert::same($request->actions, []);
    }

    #[Then('the request is kept as a duplicate')]
    public function theRequestIsADuplicate(): void
    {
        Assert::same($this->request()->status, NotificationStatus::Duplicate);
    }

    #[Then('the request is rejected because :reason')]
    public function theRequestIsRejected(string $reason): void
    {
        Assert::same($this->request()->status, NotificationStatus::Rejected);
        Assert::same($this->request()->reason, $reason);
    }

    #[Then('the failure is announced')]
    public function theFailureIsAnnounced(): void
    {
        Assert::inArray('notifier.notification.failed ' . $this->request()->id, $this->notifier->announced);
    }

    #[Then('the queued title is :length characters long and ends with :end')]
    public function theQueuedTitleIs(int $length, string $end): void
    {
        Assert::same($this->request()->status, NotificationStatus::Queued);
        Assert::same(mb_strlen($this->request()->title), $length);
        Assert::endsWith($this->request()->title, $end);
    }

    /** @param array<array-key, mixed> $data */
    private function ask(string $service, array $data): void
    {
        $this->lastResult->value = $this->pipelines->run(
            RequestNotification::class,
            new NotificationRequested($service, $data, $this->clock->now()),
        );
    }

    private function request(): Notification
    {
        Assert::isInstanceOf($this->lastResult->value, Notification::class);

        return $this->lastResult->value;
    }
}
