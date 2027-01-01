<?php

declare(strict_types=1);

namespace Arara\Tests\Unit\Utils;

use Arara\Utils\WebhookUtils;
use PHPUnit\Framework\TestCase;

final class WebhookUtilsTest extends TestCase
{
    private const SECRET = 'whsec_TESTE_1234567890';

    private const PAYLOAD = '{"event":"message.status_updated","data":{"status":"delivered"}}';

    public function testShouldAcceptSignatureProducedByTheAraraScheme(): void
    {
        $timestamp = time();
        $signature = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . self::PAYLOAD, self::SECRET);

        $this->assertTrue(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldAcceptSignatureWithoutTheSha256Prefix(): void
    {
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . self::PAYLOAD, self::SECRET);

        $this->assertTrue(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldRejectSignatureOverTheBodyAlone(): void
    {
        $timestamp = time();
        $legacySignature = hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        $this->assertFalse(
            WebhookUtils::verifySignature(self::PAYLOAD, $legacySignature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldRejectWhenTimestampIsMissing(): void
    {
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, time());

        $this->assertFalse(WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET));
    }

    public function testShouldRejectReplayOutsideTheToleranceWindow(): void
    {
        $timestamp = time() - (WebhookUtils::DEFAULT_TOLERANCE_SECONDS + 1);
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, $timestamp);

        $this->assertFalse(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldRejectTimestampTooFarInTheFuture(): void
    {
        $timestamp = time() + (WebhookUtils::DEFAULT_TOLERANCE_SECONDS + 1);
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, $timestamp);

        $this->assertFalse(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldRejectNonNumericTimestamp(): void
    {
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, time());

        $this->assertFalse(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, 'not-a-timestamp'),
        );
    }

    public function testShouldRejectWhenSecretIsWrong(): void
    {
        $timestamp = time();
        $signature = WebhookUtils::sign(self::PAYLOAD, 'whsec_OUTRO_SEGREDO', $timestamp);

        $this->assertFalse(
            WebhookUtils::verifySignature(self::PAYLOAD, $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testShouldRejectWhenBodyWasTampered(): void
    {
        $timestamp = time();
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, $timestamp);

        $this->assertFalse(
            WebhookUtils::verifySignature('{"event":"outro"}', $signature, self::SECRET, (string) $timestamp),
        );
    }

    public function testSignShouldMatchTheBackendFormat(): void
    {
        $signature = WebhookUtils::sign(self::PAYLOAD, self::SECRET, 1_700_000_000);

        $this->assertSame(
            'sha256=' . hash_hmac('sha256', '1700000000.' . self::PAYLOAD, self::SECRET),
            $signature,
        );
        $this->assertMatchesRegularExpression('/^sha256=[0-9a-f]{64}$/', $signature);
    }

    public function testShouldRecognizeTheInboundMessageEventSentByTheApi(): void
    {
        $this->assertTrue(WebhookUtils::isInboundMessageEvent(['event' => 'message.received']));
        $this->assertFalse(WebhookUtils::isInboundMessageEvent(['event' => 'message.status_updated']));
    }

    public function testShouldMatchThePublishedTestVector(): void
    {
        $secret = 'whsec_test_0123456789abcdefghijklmnopqrstuvwxyzABCDE';
        $body = '{"event":"webhook.test","apiVersion":"2026-05-13","data":{"test":true},"timestamp":"2026-01-01T00:00:00Z","organizationId":"00000000-0000-0000-0000-000000000001"}';
        $signature = 'sha256=a3a88f2af4a4be4858ab9f1adde72cbbfd69bc5adfe10615eef32cb475dc5589';

        $this->assertSame($signature, WebhookUtils::sign($body, $secret, 1767225600));
        $this->assertTrue(WebhookUtils::verifySignature($body, $signature, $secret, '1767225600', PHP_INT_MAX));
    }
}
