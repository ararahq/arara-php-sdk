<?php

declare(strict_types=1);

namespace Arara\Tests\Unit\Http;

use Arara\Tests\Support\RecordingClient;
use Arara\Resources\Messages;
use Arara\Exceptions\RateLimitException;
use Arara\Config;
use Arara\Http\RetryPolicy;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class RetryPolicyTest extends TestCase
{
    private Config $config;

    private Request $request;

    protected function setUp(): void
    {
        $this->config = new Config(apiKey: 'test-key', retryTimes: 3, retryDelayMs: 1);
        $this->request = new Request('GET', 'templates');
    }

    public function test_decider_retries_on_connection_error(): void
    {
        $decider = RetryPolicy::decider($this->config);

        $this->assertTrue($decider(0, $this->request, null, new ConnectException('timeout', $this->request)));
    }

    public function test_decider_retries_on_server_errors_and_rate_limit(): void
    {
        $decider = RetryPolicy::decider($this->config);

        $this->assertTrue($decider(0, $this->request, new Response(500)));
        $this->assertTrue($decider(0, $this->request, new Response(503)));
        $this->assertTrue($decider(0, $this->request, new Response(429)));
    }

    public function test_decider_does_not_retry_on_client_errors(): void
    {
        $decider = RetryPolicy::decider($this->config);

        $this->assertFalse($decider(0, $this->request, new Response(400)));
        $this->assertFalse($decider(0, $this->request, new Response(422)));
        $this->assertFalse($decider(0, $this->request, new Response(200)));
    }

    public function test_decider_never_retries_post_without_idempotency_key(): void
    {
        $decider = RetryPolicy::decider($this->config);
        $post = new Request('POST', 'messages');

        $this->assertFalse($decider(0, $post, new Response(503)));
        $this->assertFalse($decider(0, $post, null, new ConnectException('timeout', $post)));
        $this->assertFalse($decider(0, new Request('PATCH', 'contacts/1'), new Response(500)));
    }

    public function test_decider_retries_post_that_carries_idempotency_key(): void
    {
        $decider = RetryPolicy::decider($this->config);
        $post = new Request('POST', 'messages', ['Idempotency-Key' => 'abc']);

        $this->assertTrue($decider(0, $post, new Response(503)));
        $this->assertTrue($decider(0, $post, null, new ConnectException('timeout', $post)));
    }

    public function test_decider_still_retries_idempotent_methods_without_key(): void
    {
        $decider = RetryPolicy::decider($this->config);

        $this->assertTrue($decider(0, new Request('DELETE', 'templates/1'), new Response(502)));
        $this->assertTrue($decider(0, new Request('PUT', 'smart-links/whatsapp/1'), new Response(502)));
    }

    public function test_decider_stops_after_configured_retries(): void
    {
        $decider = RetryPolicy::decider($this->config);

        $this->assertFalse($decider(3, $this->request, new Response(500)));
    }

    public function test_delay_uses_exponential_backoff_from_config(): void
    {
        $delay = RetryPolicy::delay($this->config);

        $this->assertSame(1, $delay(1));
        $this->assertSame(2, $delay(2));
        $this->assertSame(4, $delay(3));
    }

    public function test_delay_honors_retry_after_header_in_seconds(): void
    {
        $delay = RetryPolicy::delay($this->config);

        $this->assertSame(2000, $delay(1, new Response(429, ['Retry-After' => '2'])));
    }

    public function test_client_with_retry_middleware_recovers_from_transient_errors(): void
    {
        $mock = new MockHandler([
            new Response(500),
            new Response(429, ['Retry-After' => '0']),
            new Response(200, [], '{"ok":true}'),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::retry(
            RetryPolicy::decider($this->config),
            RetryPolicy::delay($this->config),
        ));
        $client = new Client(['handler' => $stack]);

        $response = $client->get('templates');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, $mock->count());
    }

    public function test_does_not_retry_when_the_api_asks_to_wait_longer_than_the_limit(): void
    {
        $http = new RecordingClient([new Response(429, ['Retry-After' => '3600'], '{"error":{"code":"SEND_RATE_LIMITED"}}')]);

        try {
            (new Messages($http->client))->send('+5511987654321', 'welcome');
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(3600, $e->retryAfter);
            $this->assertSame(1, $http->count());
        }
    }

    public function test_does_not_retry_marketing_frequency_refusal(): void
    {
        $http = new RecordingClient([new Response(429, [], '{"error":{"code":"MARKETING_FREQUENCY_EXCEEDED","message":"x"}}')]);

        try {
            (new Messages($http->client))->send('+5511987654321', 'welcome');
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame('MARKETING_FREQUENCY_EXCEEDED', $e->errorCode);
            $this->assertSame('x', $e->getMessage());
            $this->assertSame(1, $http->count());
        }
    }
}
