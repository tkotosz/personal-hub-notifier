<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SendTestNotification\Data\TestAsked;
use App\Application\SendTestNotification\SendTestNotification;
use App\Domain\PushDevice;
use App\Infrastructure\InMemory\InMemoryNotifier;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;

/** The steps of the SendTestNotification use case (features/send_test_notification.feature). */
final class SendTestNotificationContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner sends a test notification')]
    public function theOwnerSendsATestNotification(): void
    {
        $this->lastResult->value = $this->pipelines->run(SendTestNotification::class, new TestAsked());
    }

    #[When('the owner sends a test notification to :name')]
    public function theOwnerSendsATestNotificationTo(string $name): void
    {
        $matching = array_values(array_filter(
            $this->notifier->all(),
            static fn (PushDevice $device): bool => $device->name === $name,
        ));
        $device = $matching[0] ?? throw new LogicException("No device \"$name\"");
        $this->lastResult->value = $this->pipelines->run(SendTestNotification::class, new TestAsked($device->id));
    }

    #[When('the owner sends a test notification to a device that isn\'t there')]
    public function theOwnerSendsATestNotificationToADeviceThatIsntThere(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            SendTestNotification::class,
            new TestAsked('01a28000-0000-7000-8000-000000000000'),
        );
    }
}
