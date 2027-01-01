<?php

declare(strict_types=1);

namespace Arara\Tests\Unit;

use Arara\Arara;
use Arara\Config;
use Arara\Exceptions\InternalServerException;
use Arara\Exceptions\ValidationException;
use Arara\Resources\Messages;
use Arara\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessagesTest extends TestCase
{
    private const UUID_V4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /**
     * @return array<string, array{string}>
     */
    public static function receiverFormats(): array
    {
        return [
            'whatsapp prefix' => ['whatsapp:+5511987654321'],
            'plus sign' => ['+5511987654321'],
            'digits only' => ['5511987654321'],
        ];
    }

    #[DataProvider('receiverFormats')]
    public function test_should_accept_every_receiver_format_the_api_accepts(string $receiver): void
    {
        $http = new RecordingClient([new Response(202, [], '{"id":"m1"}')]);

        (new Arara(new Config(apiKey: 'k'), $http->client))->messages->send($receiver, 'welcome', ['Ana']);

        $payload = json_decode((string) $http->request(0)->getBody(), true);
        $this->assertSame($receiver, $payload['receiver']);
        $this->assertSame(['Ana'], $payload['variables']);
        $this->assertSame('/v1/messages', $http->request(0)->getUri()->getPath());
    }

    public function test_should_generate_uuid_idempotency_key_when_caller_does_not_pass_one(): void
    {
        $http = new RecordingClient([new Response(202, [], '{}')]);

        (new Messages($http->client))->send('+5511987654321', body: 'oi');

        $this->assertMatchesRegularExpression(self::UUID_V4, $http->request(0)->getHeaderLine('Idempotency-Key'));
    }

    public function test_should_reuse_the_same_idempotency_key_when_retrying_after_5xx(): void
    {
        $http = new RecordingClient([new Response(503), new Response(502), new Response(202, [], '{"id":"m1"}')]);

        $result = (new Messages($http->client))->send('+5511987654321', 'welcome');

        $this->assertSame(['id' => 'm1'], $result);
        $this->assertSame(3, $http->count());
        $key = $http->request(0)->getHeaderLine('Idempotency-Key');
        $this->assertNotSame('', $key);
        $this->assertSame($key, $http->request(1)->getHeaderLine('Idempotency-Key'));
        $this->assertSame($key, $http->request(2)->getHeaderLine('Idempotency-Key'));
    }

    public function test_should_use_the_idempotency_key_given_by_the_caller(): void
    {
        $http = new RecordingClient([new Response(500), new Response(202, [], '{}')]);

        (new Messages($http->client))->send('+5511987654321', 'welcome', idempotencyKey: 'pedido-42');

        $this->assertSame('pedido-42', $http->request(0)->getHeaderLine('Idempotency-Key'));
        $this->assertSame('pedido-42', $http->request(1)->getHeaderLine('Idempotency-Key'));
    }

    public function test_should_throw_server_exception_after_exhausting_retries(): void
    {
        $http = new RecordingClient([new Response(500), new Response(500), new Response(500), new Response(503)]);

        try {
            (new Messages($http->client))->send('+5511987654321', 'welcome');
            $this->fail('Expected InternalServerException');
        } catch (InternalServerException $e) {
            $this->assertSame(503, $e->statusCode);
            $this->assertSame(4, $http->count());
        }
    }

    public function test_should_merge_extra_fields_and_send_media_url(): void
    {
        $http = new RecordingClient([new Response(202, [], '{}')]);

        (new Messages($http->client))->send(
            '+5511987654321',
            'invoice',
            mediaUrl: 'https://x.test/a.pdf',
            extra: ['sender' => '+5511900000000', 'scheduledAt' => '2026-10-01T12:00:00Z'],
        );

        $payload = json_decode((string) $http->request(0)->getBody(), true);
        $this->assertSame('+5511900000000', $payload['sender']);
        $this->assertSame('2026-10-01T12:00:00Z', $payload['scheduledAt']);
        $this->assertSame('https://x.test/a.pdf', $payload['mediaUrl']);
        $this->assertArrayNotHasKey('body', $payload);
    }

    /**
     * @return array<string, array{?string, ?string, array<string, mixed>}>
     */
    public static function invalidContentCombinations(): array
    {
        return [
            'template and body' => ['welcome', 'oi', []],
            'body and interactive' => [null, 'oi', ['interactive' => ['type' => 'button']]],
            'template and location' => ['welcome', null, ['location' => ['latitude' => 1]]],
            'nothing' => [null, null, []],
            'blank body only' => [null, '', ['sender' => '+5511900000000']],
        ];
    }

    /**
     * @param array<string, mixed> $extra
     */
    #[DataProvider('invalidContentCombinations')]
    public function test_should_reject_anything_but_exactly_one_content_type_before_posting(?string $template, ?string $body, array $extra): void
    {
        $http = new RecordingClient([]);

        try {
            (new Messages($http->client))->send('+5511987654321', $template, body: $body, extra: $extra);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('exactly one content type', $e->getMessage());
            $this->assertSame(0, $http->count());
        }
    }

    public function test_should_send_interactive_given_through_extra(): void
    {
        $http = new RecordingClient([new Response(202, [], '{}')]);

        (new Messages($http->client))->send('+5511987654321', extra: ['interactive' => ['type' => 'button']]);

        $payload = json_decode((string) $http->request(0)->getBody(), true);
        $this->assertSame(['type' => 'button'], $payload['interactive']);
    }

    public function test_should_reject_reserved_fields_inside_extra(): void
    {
        $http = new RecordingClient([]);

        try {
            (new Messages($http->client))->send('+5511987654321', 'welcome', extra: ['body' => 'oi', 'receiver' => '1']);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('body, receiver', $e->getMessage());
            $this->assertSame(0, $http->count());
        }
    }

    public function test_should_reject_blank_receiver_locally(): void
    {
        $this->expectException(ValidationException::class);

        (new Messages((new RecordingClient([]))->client))->send('  ', 'welcome');
    }

    public function test_should_reject_blank_template_name_locally(): void
    {
        $this->expectException(ValidationException::class);

        (new Messages((new RecordingClient([]))->client))->send('+5511987654321', ' ');
    }

    public function test_send_batch_posts_items_with_idempotency_key(): void
    {
        $http = new RecordingClient([new Response(202, [], '{"batchId":"b1"}')]);

        $result = (new Messages($http->client))->sendBatch('welcome', [['receiver' => '+5511987654321', 'variables' => ['Ana']]]);

        $this->assertSame(['batchId' => 'b1'], $result);
        $this->assertSame('/v1/messages/batch', $http->request(0)->getUri()->getPath());
        $this->assertMatchesRegularExpression(self::UUID_V4, $http->request(0)->getHeaderLine('Idempotency-Key'));
        $payload = json_decode((string) $http->request(0)->getBody(), true);
        $this->assertSame('welcome', $payload['templateName']);
        $this->assertCount(1, $payload['messages']);
    }

    public function test_send_batch_rejects_more_than_the_api_limit(): void
    {
        $this->expectException(ValidationException::class);

        $items = array_fill(0, Messages::MAX_BATCH_SIZE + 1, ['receiver' => '+5511987654321']);
        (new Messages((new RecordingClient([]))->client))->sendBatch('welcome', $items);
    }

    public function test_send_batch_rejects_empty_list_and_blank_template(): void
    {
        $messages = new Messages((new RecordingClient([]))->client);

        foreach ([['', [['receiver' => '1']]], ['welcome', []]] as [$template, $items]) {
            try {
                $messages->sendBatch($template, $items);
                $this->fail('Expected ValidationException');
            } catch (ValidationException $e) {
                $this->assertSame(422, $e->statusCode);
            }
        }
    }

    public function test_get_fetches_message_by_id(): void
    {
        $http = new RecordingClient([new Response(200, [], '{"id":"abc","status":"DELIVERED"}')]);

        $result = (new Messages($http->client))->get('abc');

        $this->assertSame('DELIVERED', $result['status']);
        $this->assertSame('GET', $http->request(0)->getMethod());
        $this->assertSame('/v1/messages/abc', $http->request(0)->getUri()->getPath());
    }

    public function test_should_send_html_only_email(): void
    {
        $http = new RecordingClient([new Response(202, [], '{}')]);

        (new Messages($http->client))->send('ana@example.com', extra: ['channel' => 'email', 'subject' => 'Oi', 'html' => '<p>oi</p>']);

        $this->assertSame(1, $http->count());
        $this->assertSame('<p>oi</p>', json_decode((string) $http->request(0)->getBody(), true)['html']);
    }

    public function test_send_batch_accepts_a_sender(): void
    {
        $http = new RecordingClient([new Response(202, [], '{}'), new Response(202, [], '{}')]);
        $messages = new Messages($http->client);

        $messages->sendBatch('welcome', [['receiver' => '+5511987654321']], sender: '+5511900000000');
        $messages->sendBatch('welcome', [['receiver' => '+5511987654321']]);

        $this->assertSame('+5511900000000', json_decode((string) $http->request(0)->getBody(), true)['sender']);
        $this->assertArrayNotHasKey('sender', json_decode((string) $http->request(1)->getBody(), true));
    }

    public function test_list_by_batch_queries_the_batch_id(): void
    {
        $http = new RecordingClient([new Response(200, [], '[{"id":"ara_msg_1","status":"WAITING_LIMIT"}]')]);

        $result = (new Messages($http->client))->listByBatch('b1');

        $this->assertSame('WAITING_LIMIT', $result[0]['status']);
        $this->assertSame('/v1/messages', $http->request(0)->getUri()->getPath());
        $this->assertSame('batchId=b1', $http->request(0)->getUri()->getQuery());
    }

    public function test_send_with_key_template_posts_to_the_key_webhook_route_and_retries_with_one_key(): void
    {
        $http = new RecordingClient([new Response(503), new Response(202, [], '{"status":"PENDING"}')]);

        $result = (new Messages($http->client))->sendWithKeyTemplate(['phone' => '+5511987654321', 'variables' => ['Ana']]);

        $this->assertSame('PENDING', $result['status']);
        $this->assertSame('/v1/messages/webhook', $http->request(0)->getUri()->getPath());
        $this->assertSame('{"phone":"+5511987654321","variables":["Ana"]}', (string) $http->request(0)->getBody());
        $key = $http->request(0)->getHeaderLine('Idempotency-Key');
        $this->assertMatchesRegularExpression(self::UUID_V4, $key);
        $this->assertSame($key, $http->request(1)->getHeaderLine('Idempotency-Key'));
    }
}
