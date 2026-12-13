<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RegisterPushDevice\Data\DeviceToRegister;
use App\Application\RegisterPushDevice\RegisterPushDevice;
use App\Application\UnregisterPushDevice\Data\DeviceToRemove;
use App\Application\UnregisterPushDevice\UnregisterPushDevice;
use App\Domain\InvalidDevice;
use App\Domain\PushDevice;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\Subscriptions;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RegisterPushDevice and UnregisterPushDevice use cases (features/register_push_device.feature). */
final class RegisterPushDeviceContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryNotifier $notifier,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the owner registers :name')]
    public function theOwnerRegisters(string $name): void
    {
        $this->register(Subscriptions::endpoint($name), $name);
    }

    #[When('the owner registers the same subscription as :name')]
    public function theOwnerRegistersTheSameSubscriptionAs(string $name): void
    {
        $device = $this->notifier->all()[0] ?? throw new LogicException('No device registered before');
        $this->register($device->endpoint, $name);
    }

    #[When('the owner registers :name with the endpoint :endpoint')]
    public function theOwnerRegistersWithTheEndpoint(string $name, string $endpoint): void
    {
        $this->register($endpoint, $name);
    }

    #[When('the owner removes :name')]
    public function theOwnerRemoves(string $name): void
    {
        $matching = array_values(array_filter(
            $this->notifier->all(),
            static fn (PushDevice $device): bool => $device->name === $name,
        ));
        $device = $matching[0] ?? throw new LogicException("No device \"$name\"");
        $this->lastResult->value = $this->pipelines->run(UnregisterPushDevice::class, new DeviceToRemove($device->id));
    }

    #[When('the owner removes a device that isn\'t there')]
    public function theOwnerRemovesADeviceThatIsntThere(): void
    {
        $this->lastResult->value = $this->pipelines->run(
            UnregisterPushDevice::class,
            new DeviceToRemove('01a28000-0000-7000-8000-000000000000'),
        );
    }

    #[Then('the device is refused because of its :field')]
    public function theDeviceIsRefused(string $field): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidDevice::class);
        Assert::keyExists($this->lastResult->value->problems, $field);
    }

    private function register(string $endpoint, string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(
            RegisterPushDevice::class,
            new DeviceToRegister($endpoint, Subscriptions::p256dh(), Subscriptions::auth(), $name),
        );
    }
}
