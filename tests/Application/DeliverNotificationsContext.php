<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Application\DeliverNotifications\DeliverNotifications;
use App\Tests\Support\FakePush;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps of the DeliverNotifications use case (features/deliver_notifications.feature, and the
 * other features' deliveries).
 */
final class DeliverNotificationsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly FakePush $push,
        private readonly FixedClock $clock,
    ) {
    }

    #[When('the notifications are delivered')]
    public function theNotificationsAreDelivered(): void
    {
        Assert::isInstanceOf($this->pipelines->run(DeliverNotifications::class, new DeliveryRound()), Delivered::class);
    }

    #[When(':seconds seconds pass and the notifications are delivered')]
    public function secondsPassAndTheNotificationsAreDelivered(int $seconds): void
    {
        $this->clock->forward($seconds);
        $this->theNotificationsAreDelivered();
    }

    #[Then(':title went to :device')]
    public function wentTo(string $title, string $device): void
    {
        Assert::same($this->devices($title), [$device]);
    }

    #[Then(':title went to :first and :second')]
    public function wentToBoth(string $title, string $first, string $second): void
    {
        Assert::same($this->devices($title), [$first, $second]);
    }

    #[Then(':title went to :device :count time(s)')]
    public function wentToTimes(string $title, string $device, int $count): void
    {
        Assert::count(array_filter($this->devices($title), static fn (string $to): bool => $to === $device), $count);
    }

    #[Then('nothing went to any device')]
    public function nothingWent(): void
    {
        Assert::same($this->push->sent, []);
    }

    /** @return list<string> */
    private function devices(string $title): array
    {
        $devices = [];
        foreach ($this->push->sent as $sent) {
            if (($sent['payload']['title'] ?? null) === $title) {
                $devices[] = $sent['device'];
            }
        }

        return $devices;
    }
}
