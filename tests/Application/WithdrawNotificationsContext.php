<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\WithdrawNotifications\Data\GroupWithdrawn;
use App\Application\WithdrawNotifications\WithdrawNotifications;
use App\Domain\Notification;
use App\Domain\NotificationKind;
use App\Domain\NotificationStatus;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\FakePush;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RequestData;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the WithdrawNotifications use case (features/withdraw_notifications.feature). */
final class WithdrawNotificationsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly FakePush $push,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given(':service withdrew the group :group with key :key and the title :title')]
    public function serviceWithdrew(string $service, string $group, string $key, string $title): void
    {
        $this->withdraw($service, ['dedupeKey' => $key, 'group' => $group, 'title' => $title]);
    }

    #[When(':service withdraws the group :group with key :key and the title :title')]
    public function serviceWithdraws(string $service, string $group, string $key, string $title): void
    {
        $this->withdraw($service, ['dedupeKey' => $key, 'group' => $group, 'title' => $title]);
    }

    #[When(':service withdraws the group :group with key :key, the title :title and the text :text')]
    public function serviceWithdrawsWithText(
        string $service,
        string $group,
        string $key,
        string $title,
        string $text,
    ): void {
        $this->withdraw($service, ['dedupeKey' => $key, 'group' => $group, 'title' => $title, 'text' => $text]);
    }

    #[When(':service withdraws with:')]
    public function serviceWithdrawsWith(string $service, TableNode $data): void
    {
        $this->withdraw($service, RequestData::from($data));
    }

    #[Then('the withdrawal :title is :status')]
    public function theWithdrawalIs(string $title, string $status): void
    {
        Assert::same($this->withdrawal($title)->status, NotificationStatus::from(strtoupper($status)));
    }

    #[Then('the withdrawal :title is sent with no delivery')]
    public function theWithdrawalIsSentWithNoDelivery(string $title): void
    {
        $withdrawal = $this->withdrawal($title);
        Assert::same($withdrawal->status, NotificationStatus::Sent);
        Assert::same($this->notifier->deliveries([$withdrawal->id]), [$withdrawal->id => []]);
    }

    #[Then('the withdrawal is kept as a duplicate')]
    public function theWithdrawalIsADuplicate(): void
    {
        Assert::same($this->result()->status, NotificationStatus::Duplicate);
    }

    #[Then('the withdrawal is rejected because :reason')]
    public function theWithdrawalIsRejected(string $reason): void
    {
        Assert::same($this->result()->kind, NotificationKind::Withdrawal);
        Assert::same($this->result()->status, NotificationStatus::Rejected);
        Assert::same($this->result()->reason, $reason);
    }

    #[Then('the withdraw message lives :seconds seconds')]
    public function theWithdrawMessageLives(int $seconds): void
    {
        $withdraws = array_filter(
            $this->push->sent,
            static fn (array $sent): bool => ($sent['payload']['kind'] ?? null) === 'withdraw',
        );
        Assert::notEmpty($withdraws);
        foreach ($withdraws as $sent) {
            Assert::same($sent['ttl'], $seconds);
        }
    }

    #[Then('no event is announced about the notification :title')]
    public function noEventAboutTheNotification(string $title): void
    {
        $this->assertNoEventAbout($this->notification($title));
    }

    #[Then('no event is announced about the withdrawal :title')]
    public function noEventAboutTheWithdrawal(string $title): void
    {
        $this->assertNoEventAbout($this->withdrawal($title));
    }

    #[Then('no event is announced about the withdrawal')]
    public function noEventAboutTheLastWithdrawal(): void
    {
        $this->assertNoEventAbout($this->result());
    }

    /** @param array<array-key, mixed> $data */
    private function withdraw(string $service, array $data): void
    {
        $this->lastResult->value = $this->pipelines->run(
            WithdrawNotifications::class,
            new GroupWithdrawn($service, $data, $this->clock->now()),
        );
    }

    private function assertNoEventAbout(Notification $notification): void
    {
        foreach ($this->notifier->announced as $announced) {
            Assert::false(str_ends_with($announced, " $notification->id"), "$announced was announced");
        }
    }

    private function result(): Notification
    {
        Assert::isInstanceOf($this->lastResult->value, Notification::class);

        return $this->lastResult->value;
    }

    private function notification(string $title): Notification
    {
        return $this->kept($title, NotificationKind::Notification);
    }

    private function withdrawal(string $title): Notification
    {
        return $this->kept($title, NotificationKind::Withdrawal);
    }

    private function kept(string $title, NotificationKind $kind): Notification
    {
        $matching = array_values(array_filter(
            $this->notifier->kept(),
            static fn (Notification $kept): bool => $kept->title === $title && $kept->kind === $kind,
        ));

        return $matching[count($matching) - 1] ?? throw new LogicException("No $kind->value \"$title\"");
    }
}
