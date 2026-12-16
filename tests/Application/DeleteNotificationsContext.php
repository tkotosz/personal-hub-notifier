<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ClearNotificationHistory\ClearNotificationHistory;
use App\Application\ClearNotificationHistory\Data\Cleared;
use App\Application\ClearNotificationHistory\Data\HistoryToClear;
use App\Application\DeleteNotification\Data\NotificationToDelete;
use App\Application\DeleteNotification\DeleteNotification;
use App\Domain\Notification;
use App\Domain\NotificationStillWaiting;
use App\Domain\UnknownNotification;
use App\Infrastructure\InMemory\InMemoryNotifier;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the DeleteNotification and ClearNotificationHistory use cases (features/delete_notifications.feature). */
final class DeleteNotificationsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner deletes the notification :title')]
    public function theOwnerDeletesTheNotification(string $title): void
    {
        $matching = array_values(array_filter(
            $this->notifier->kept(),
            static fn (Notification $kept): bool => $kept->title === $title,
        ));
        $notification = $matching[0] ?? throw new LogicException("No notification \"$title\"");
        $this->lastResult->value = $this->pipelines->run(
            DeleteNotification::class,
            new NotificationToDelete($notification->id),
        );
    }

    #[When('the owner deletes a notification that isn\'t there')]
    public function theOwnerDeletesANotificationThatIsntThere(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            DeleteNotification::class,
            new NotificationToDelete('01a28000-0000-7000-8000-000000000000'),
        );
    }

    #[When('the owner clears the history')]
    public function theOwnerClearsTheHistory(): void
    {
        $this->lastResult->value = $this->pipelines->run(ClearNotificationHistory::class, new HistoryToClear());
    }

    #[Then('the notification is refused because it has not gone yet')]
    public function theNotificationIsRefusedBecauseItHasNotGoneYet(): void
    {
        Assert::isInstanceOf($this->lastResult->value, NotificationStillWaiting::class);
    }

    #[Then('the notification is unknown')]
    public function theNotificationIsUnknown(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnknownNotification::class);
    }

    #[Then(':count notification(s) was/were deleted')]
    public function notificationsWereDeleted(int $count): void
    {
        Assert::isInstanceOf($this->lastResult->value, Cleared::class);
        Assert::same($this->lastResult->value->count, $count);
    }

    #[Then('the history is empty')]
    public function theHistoryIsEmpty(): void
    {
        Assert::same($this->notifier->kept(), []);
    }

    #[Then('the history holds :titles')]
    public function theHistoryHolds(string $titles): void
    {
        Assert::same(
            array_map(static fn (Notification $kept): string => $kept->title, $this->notifier->kept()),
            explode(', ', $titles),
        );
    }
}
