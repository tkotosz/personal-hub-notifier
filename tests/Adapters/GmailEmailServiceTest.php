<?php

declare(strict_types=1);

namespace App\Tests\Adapters;

use App\Domain\EmailAddress;
use App\Domain\EmailResult;
use App\Infrastructure\Gmail\GmailEmailService;
use App\Tests\Support\FixedClock;
use LogicException;
use PersonalHub\Sdk\Connections\Connections;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

use function Safe\base64_decode;
use function Safe\json_decode;
use function Safe\json_encode;

/** The Gmail email adapter against Gmail's and connections' documented answers. */
final class GmailEmailServiceTest extends TestCase
{
    /** @var list<array{string, string, mixed}> method, URL, body of each call to Gmail */
    private array $calls = [];

    public function testAnEmailIsSentFromTheAddressToItselfAsMime(): void
    {
        $result = $this->email([200, ['id' => 's1', 'labelIds' => ['SENT']]])->send(
            self::address(),
            'Bill imported',
            "Due on Friday\n\nhttps://admin.example.org/matters/m1\n",
        );

        self::assertEquals(EmailResult::sent(), $result);
        self::assertSame('POST', $this->calls[0][0]);
        self::assertSame('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', $this->calls[0][1]);
        $sent = $this->calls[0][2];
        self::assertIsString($sent);
        $body = json_decode($sent, true);
        self::assertIsArray($body);
        self::assertIsString($body['raw'] ?? null);
        $mime = base64_decode(strtr($body['raw'], '-_', '+/'), true);
        self::assertStringContainsString('From: owner@example.org', $mime);
        self::assertStringContainsString('To: owner@example.org', $mime);
        self::assertStringContainsString('Subject: Bill imported', $mime);
        self::assertStringContainsString('https://admin.example.org/matters/m1', $mime);
    }

    public function testWithoutAGrantEmailIsUnavailableAndGmailIsNotAsked(): void
    {
        $email = $this->email([200, []], connections: [409, ['error' => 'not_granted']]);

        self::assertEquals(EmailResult::unavailable('not_granted'), $email->send(self::address(), 'T', 'B'));
        self::assertSame('not_granted', $email->problem());
        self::assertSame([], $this->calls);
    }

    public function testAMissingScopeIsUnavailableAndOtherErrorsAreTriedAgain(): void
    {
        $scope = $this->email([403, ['error' => ['errors' => [['reason' => 'insufficientPermissions']]]]]);
        self::assertEquals(EmailResult::unavailable('missing_scope'), $scope->send(self::address(), 'T', 'B'));

        self::assertEquals(
            EmailResult::failed('Gmail answered 500'),
            $this->email([500, ['error' => ['code' => 500]]])->send(self::address(), 'T', 'B'),
        );
        self::assertEquals(
            EmailResult::failed('Gmail refused the access token'),
            $this->email([401, []])->send(self::address(), 'T', 'B'),
        );
        self::assertEquals(
            EmailResult::failed('connections did not answer'),
            $this->email([200, []], connections: [503, ['error' => 'provider_unavailable']])
                ->send(self::address(), 'T', 'B'),
        );
    }

    public function testWithAGrantThereIsNoProblem(): void
    {
        self::assertNull($this->email([200, []])->problem());
        self::assertSame(
            'unavailable',
            $this->email([200, []], connections: [503, ['error' => 'provider_unavailable']])->problem(),
            'connections not answering is a code too',
        );
    }

    private static function address(): EmailAddress
    {
        return EmailAddress::from('owner@example.org') ?? throw new LogicException();
    }

    /**
     * @param array{int, array<array-key, mixed>} $gmail Gmail's answer
     * @param array{int, array<array-key, mixed>} $connections connections' answer for the token
     */
    private function email(array $gmail, array $connections = [200, [
        'kind' => 'oauth2',
        'accessToken' => 'token-1',
        'expiresAt' => '2099-01-01T00:00:00.000Z',
        'scopes' => [],
    ]]): GmailEmailService
    {
        $answer = function (string $method, string $url, array $options) use ($gmail, $connections): MockResponse {
            if (str_starts_with($url, 'http://connections:8080/')) {
                return new MockResponse(json_encode($connections[1]), ['http_code' => $connections[0]]);
            }
            $this->calls[] = [$method, $url, $options['body'] ?? null];

            return new MockResponse(json_encode($gmail[1]), ['http_code' => $gmail[0]]);
        };
        $http = new MockHttpClient($answer);

        return new GmailEmailService($http, new Connections($http, 'notifier.token', new FixedClock()));
    }
}
