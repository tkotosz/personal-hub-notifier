<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestNotification\Data\NotificationRequested;
use App\Application\RequestNotification\RequestNotification;
use App\Domain\NewPushDevice;
use App\Domain\Notification;
use App\Domain\NotificationStatus;
use App\Domain\PushResult;
use App\Domain\UnknownDevice;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\FakePush;
use App\Tests\Support\FixedClock;
use App\Tests\Support\RequestData;
use App\Tests\Support\Subscriptions;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DateTimeZone;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * The steps every feature shares: the owner's devices, the time, what services asked for, how the
 * push services answer, and the checks on the notifications kept and the events announced.
 */
final class NotifierContext implements Context
{
    private ?Notification $mentioned = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly FakePush $push,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the owner\'s device :name')]
    #[Given('the owner registered :name')]
    public function theOwnersDevice(string $name): void
    {
        $device = NewPushDevice::from(
            Subscriptions::endpoint($name),
            Subscriptions::p256dh(),
            Subscriptions::auth(),
            $name,
        );
        Assert::isInstanceOf($device, NewPushDevice::class);
        $this->notifier->register($device, $this->clock->now());
    }

    #[Given('the owner\'s devices :first and :second')]
    public function theOwnersDevices(string $first, string $second): void
    {
        $this->theOwnersDevice($first);
        $this->clock->forward(1);
        $this->theOwnersDevice($second);
    }

    #[Given('the time is :time in Budapest')]
    public function theTimeIs(string $time): void
    {
        $local = new DateTimeImmutable($time, new DateTimeZone('Europe/Budapest'));
        $this->clock->set($local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'));
    }

    #[When(':seconds seconds pass')]
    public function secondsPass(int $seconds): void
    {
        $this->clock->forward($seconds);
    }

    #[Given(':service asked to notify the owner :title with key :key')]
    public function serviceAsked(string $service, string $title, string $key): void
    {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title]);
    }

    #[Given(':service asked to notify the owner with:')]
    public function serviceAskedWith(string $service, TableNode $data): void
    {
        $this->ask($service, RequestData::from($data));
    }

    #[Given(':service asked to notify the owner :title with key :key by :channels')]
    public function serviceAskedBy(string $service, string $title, string $key, string $channels): void
    {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title, 'channels' => $channels]);
    }

    #[Given(':service asked to notify the owner :title with key :key, the text :text and the link :link')]
    public function serviceAskedWithTextAndLink(
        string $service,
        string $title,
        string $key,
        string $text,
        string $link,
    ): void {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title, 'text' => $text, 'link' => $link]);
    }

    #[Given(':service asked to notify the owner :title with key :key and urgency :urgency')]
    public function serviceAskedWithUrgency(string $service, string $title, string $key, string $urgency): void
    {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title, 'urgency' => $urgency]);
    }

    #[Given(':service asked to notify the owner :title with key :key, expiring at :expiresAt')]
    public function serviceAskedExpiring(string $service, string $title, string $key, string $expiresAt): void
    {
        $this->ask($service, ['dedupeKey' => $key, 'title' => $title, 'expiresAt' => $expiresAt]);
    }

    #[Given('the push service of :device refuses with :error')]
    public function thePushServiceRefuses(string $device, string $error): void
    {
        $this->push->answer($device, PushResult::failed($error));
    }

    #[Given('the subscription of :device is gone')]
    public function theSubscriptionIsGone(string $device): void
    {
        $this->push->answer($device, PushResult::gone('410 Gone'));
    }

    #[Then('the notification :title is :status')]
    public function theNotificationIs(string $title, string $status): void
    {
        $this->mentioned = $this->notification($title);
        Assert::same($this->mentioned->status, NotificationStatus::from(strtoupper(str_replace(' ', '_', $status))));
    }

    #[Then('the notification :title is :status because :reason')]
    public function theNotificationIsBecause(string $title, string $status, string $reason): void
    {
        $this->theNotificationIs($title, $status);
        Assert::same($this->notification($title)->reason, $reason);
    }

    #[Then('the notification :title ended with no device because :reason')]
    public function theNotificationEndedWithNoDevice(string $title, string $reason): void
    {
        $this->theNotificationIsBecause($title, 'no device', $reason);
    }

    #[Then('it is announced as :kind')]
    public function itIsAnnouncedAs(string $kind): void
    {
        $id = ($this->mentioned ?? throw new LogicException('No notification was checked before'))->id;
        Assert::inArray("notifier.notification.$kind $id", $this->notifier->announced);
    }

    #[Then(':count notification(s) is/are queued')]
    public function notificationsAreQueued(int $count): void
    {
        Assert::count(array_filter(
            $this->notifier->kept(),
            static fn (Notification $kept): bool => $kept->status === NotificationStatus::Queued,
        ), $count);
    }

    #[Then('the owner\'s devices are :names')]
    public function theOwnersDevicesAre(string $names): void
    {
        $kept = array_map(static fn ($device): string => $device->name, $this->notifier->all());
        Assert::same($kept, explode(', ', $names));
    }

    #[Then('the owner has no device')]
    public function theOwnerHasNoDevice(): void
    {
        Assert::same($this->notifier->all(), []);
    }

    #[Then('the device is unknown')]
    public function theDeviceIsUnknown(): void
    {
        Assert::isInstanceOf($this->lastResult->value, UnknownDevice::class);
    }

    /** @param array<array-key, mixed> $data */
    private function ask(string $service, array $data): void
    {
        $this->pipelines->run(
            RequestNotification::class,
            new NotificationRequested($service, $data, $this->clock->now()),
        );
    }

    private function notification(string $title): Notification
    {
        $matching = array_values(array_filter(
            $this->notifier->kept(),
            static fn (Notification $kept): bool => $kept->title === $title,
        ));

        return $matching[count($matching) - 1] ?? throw new LogicException("No notification \"$title\"");
    }
}
