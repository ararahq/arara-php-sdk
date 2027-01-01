<?php

declare(strict_types=1);

namespace Arara\Tests\Unit;

use Arara\Arara;
use Arara\Config;
use Arara\Exceptions\BadRequestException;
use Arara\Tests\Support\RecordingClient;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MediaTest extends TestCase
{
    public function test_upload_posts_the_file_as_multipart_with_its_content_type(): void
    {
        $http = new RecordingClient([new Response(200, [], '{"url":"https://x.test/s","directUrl":"https://x.test/d"}')]);

        $result = (new Arara(new Config(apiKey: 'k'), $http->client))->media->upload('%PDF-1', 'nota.pdf', 'application/pdf');

        $this->assertSame('https://x.test/s', $result['url']);
        $request = $http->request(0);
        $this->assertSame('/v1/media/upload', $request->getUri()->getPath());
        $this->assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        $body = (string) $request->getBody();
        $this->assertStringContainsString('name="file"; filename="nota.pdf"', $body);
        $this->assertStringContainsString('Content-Type: application/pdf', $body);
        $this->assertStringContainsString('%PDF-1', $body);
    }

    public function test_upload_refusal_keeps_the_api_message(): void
    {
        $http = new RecordingClient([new Response(400, [], '{"error":"Tipo de arquivo não suportado"}')]);

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Tipo de arquivo não suportado');

        (new Arara(new Config(apiKey: 'k'), $http->client))->media->upload('x', 'a.bin', 'application/x-bin');
    }
}
