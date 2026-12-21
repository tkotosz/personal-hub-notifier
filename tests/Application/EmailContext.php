<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReadModel\NotificationHistory;
use App\Application\SaveEmailAddress\Data\AddressSaved;
use App\Application\SaveEmailAddress\Data\AddressToSave;
use App\Application\SaveEmailAddress\SaveEmailAddress;
use App\Application\SendTestNotification\Data\TestAsked;
use App\Application\SendTestNotification\SendTestNotification;
use App\Application\SetChannelOverride\Data\OverrideSet;
use App\Application\SetChannelOverride\Data\OverrideToSet;
use App\Application\SetChannelOverride\SetChannelOverride;
use App\Domain\Channel;
use App\Domain\Channels;
use App\Domain\Notification;
use App\Infrastructure\InMemory\InMemoryNotifier;
use App\Tests\Support\FakeEmail;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps about email (features/deliver_by_email.feature): the address, the connection, the owner's choices, what was emailed. */
final class EmailContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly FakeEmail $email,
        private readonly InMemoryNotifier $notifier,
    ) {
    }

    #[Given("the owner's email address is :address")]
    public function theOwnersEmailAddressIs(string $address): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(SaveEmailAddress::class, new AddressToSave($address)),
            AddressSaved::class,
        );
    }

    #[Given('the owner has no email address')]
    public function theOwnerHasNoEmailAddress(): void
    {
        $this->pipelines->run(SaveEmailAddress::class, new AddressToSave(null));
    }

    #[Given('Gmail is connected for notifications')]
    public function gmailIsConnected(): void
    {
        $this->email->unavailable = null;
    }

    #[Given('Gmail is not granted to the notifier')]
    public function gmailIsNotGranted(): void
    {
        $this->email->unavailable = 'not_granted';
    }

    #[Given('Gmail refuses emails with :error')]
    public function gmailRefuses(string $error): void
    {
        $this->email->refusing = $error;
    }

    #[Given('the owner chose :channels for :service')]
    public function theOwnerChose(string $channels, string $service): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(SetChannelOverride::class, new OverrideToSet($service, $channels)),
            OverrideSet::class,
        );
    }

    #[Given('the owner went back to what :service asks')]
    public function theOwnerWentBack(string $service): void
    {
        $this->pipelines->run(SetChannelOverride::class, new OverrideToSet($service, null));
    }

    #[When('the owner sends a test notification by email')]
    public function theOwnerSendsATestByEmail(): void
    {
        Assert::isInstanceOf(
            $this->pipelines->run(SendTestNotification::class, new TestAsked(null, true)),
            Notification::class,
        );
    }

    #[Then(':title was emailed to :address')]
    public function wasEmailedTo(string $title, string $address): void
    {
        Assert::same(
            array_map(static fn (array $sent): array => [$sent['subject'], $sent['to']], $this->email->sent),
            [[$title, $address]],
        );
    }

    #[Then(':title was emailed with the text :text and the link :link')]
    public function wasEmailedWith(string $title, string $text, string $link): void
    {
        Assert::count($this->email->sent, 1);
        Assert::same($this->email->sent[0]['subject'], $title);
        Assert::same($this->email->sent[0]['body'], "$text\n\n$link\n\n— personal hub, from matters\n");
    }

    #[Then(':title was emailed saying:')]
    public function wasEmailedSaying(string $title, PyStringNode $body): void
    {
        Assert::count($this->email->sent, 1);
        Assert::same($this->email->sent[0]['subject'], $title);
        Assert::same($this->email->sent[0]['body'], $body->getRaw() . "\n");
    }

    #[Then('nothing was emailed')]
    public function nothingWasEmailed(): void
    {
        Assert::same($this->email->sent, []);
    }

    #[Then('email was tried :count time(s)')]
    public function emailWasTried(int $count): void
    {
        Assert::same($this->email->tries, $count);
    }

    #[Then('the notification :title goes by :channels')]
    public function theNotificationGoesBy(string $title, string $channels): void
    {
        Assert::same($this->titled($title)->channels, Channels::from($channels));
    }

    #[Then('the history of :title shows the email as :error')]
    public function theHistoryShowsTheEmailAs(string $title, string $error): void
    {
        $id = $this->titled($title)->id;
        $emails = array_values(array_filter(
            $this->notifier->deliveries([$id])[$id],
            static fn ($delivery): bool => $delivery->channel === Channel::Email,
        ));
        Assert::count($emails, 1);
        Assert::same($emails[0]->error, $error);
    }

    private function titled(string $title): Notification
    {
        foreach ($this->notifier->kept() as $notification) {
            if ($notification->title === $title) {
                return $notification;
            }
        }

        throw new LogicException("No notification $title");
    }
}
