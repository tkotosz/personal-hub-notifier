<?php

declare(strict_types=1);

use App\Tests\Application\DeleteNotificationsContext;
use App\Tests\Application\DeliverNotificationsContext;
use App\Tests\Application\EmailContext;
use App\Tests\Application\NotifierContext;
use App\Tests\Application\RegisterPushDeviceContext;
use App\Tests\Application\RequestNotificationContext;
use App\Tests\Application\SendTestNotificationContext;
use App\Tests\Application\UpdateNotificationSettingsContext;
use App\Tests\Application\WithdrawNotificationsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared one first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            NotifierContext::class,
            RequestNotificationContext::class,
            DeliverNotificationsContext::class,
            RegisterPushDeviceContext::class,
            SendTestNotificationContext::class,
            UpdateNotificationSettingsContext::class,
            EmailContext::class,
            DeleteNotificationsContext::class,
            WithdrawNotificationsContext::class,
        ),
    ),
);
