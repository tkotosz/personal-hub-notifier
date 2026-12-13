<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\FixedClock;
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
        $this->ask($service, $data->getRowsHash());
    }

    #[When(':service asks to notify the owner with a title of :length characters')]
    public function serviceAsksWithALongTitle(string $service, int $length): void
    {
        $this->ask($service, ['dedupeKey' => 'long', 'title' => str_repeat('a', $length)]);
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
