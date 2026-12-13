<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\UpdateNotificationSettings\Data\SettingsToSave;
use App\Application\UpdateNotificationSettings\UpdateNotificationSettings;
use App\Domain\InvalidSettings;
use App\Infrastructure\InMemory\InMemoryNotifier;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the UpdateNotificationSettings use case (features/update_notification_settings.feature). */
final class UpdateNotificationSettingsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner sets the quiet hours from :start to :end in :timeZone')]
    public function theOwnerSetsTheQuietHours(string $start, string $end, string $timeZone): void
    {
        $this->lastResult->value = $this->pipelines->run(
            UpdateNotificationSettings::class,
            new SettingsToSave($start === '' ? null : $start, $end === '' ? null : $end, $timeZone),
        );
    }

    #[When('the owner turns the quiet hours off')]
    public function theOwnerTurnsTheQuietHoursOff(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            UpdateNotificationSettings::class,
            new SettingsToSave(null, null, 'Europe/Budapest'),
        );
    }

    #[Then('the quiet hours are from :start to :end in :timeZone')]
    public function theQuietHoursAre(string $start, string $end, string $timeZone): void
    {
        $quietHours = $this->notifier->quietHours();
        Assert::same([$quietHours->start, $quietHours->end, $quietHours->timeZone], [$start, $end, $timeZone]);
    }

    #[Then('there are no quiet hours')]
    public function thereAreNoQuietHours(): void
    {
        Assert::same([$this->notifier->quietHours()->start, $this->notifier->quietHours()->end], [null, null]);
    }

    #[Then('the settings are refused because of :field')]
    public function theSettingsAreRefused(string $field): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidSettings::class);
        Assert::keyExists($this->lastResult->value->problems, $field);
    }
}
