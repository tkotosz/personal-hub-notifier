<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\DeliverNotifications\Data\Delivered;
use App\Application\DeliverNotifications\Data\DeliveryRound;
use App\Application\DeliverNotifications\DeliverNotifications;
use App\Tests\Support\FakePush;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

use function Safe\json_decode;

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

    #[Then('the message of :title to :device carries:')]
    public function theMessageCarries(string $title, string $device, TableNode $fields): void
    {
        $message = $this->message($title, $device);
        foreach ($fields->getRowsHash() as $field => $json) {
            Assert::same(
                $message[$field] ?? null,
                json_decode(is_string($json) ? $json : '', true),
                "The message's $field",
            );
        }
    }

    #[Then('the message of :title to :device carries no :field')]
    public function theMessageCarriesNo(string $title, string $device, string $field): void
    {
        Assert::keyNotExists($this->message($title, $device), $field);
    }

    #[Then('nothing went to any device')]
    public function nothingWent(): void
    {
        Assert::same($this->push->sent, []);
    }

    /** @return array<array-key, mixed> */
    private function message(string $title, string $device): array
    {
        foreach ($this->push->sent as $sent) {
            if ($sent['device'] === $device && ($sent['payload']['title'] ?? null) === $title) {
                return $sent['payload'];
            }
        }

        throw new LogicException("No message \"$title\" went to $device");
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
