<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use Symfony\Component\HttpClient\Response\JsonMockResponse;

/**
 * framework.http_client.mock_response_factory for the tests: a LibreTranslate that prefixes every text with
 * "[target] ".
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class EchoTranslationResponses
{
    /**
     * 1.16: every request seen (URL, Authorization header, body, timeouts), to check the runtime settings.
     *
     * @var list<array{url: string, authorization: string, body: array<string, mixed>, timeout: mixed, max_duration: mixed, max_redirects: mixed, resolve: mixed}>
     */
    public array $requests = [];

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): JsonMockResponse
    {
        /** @var array{q?: list<string>, text?: list<string>, target?: string, target_lang?: string} $body */
        $body             = json_decode((string) $options['body'], true);
        $headers          = $options['normalized_headers'] ?? [];
        $this->requests[] = ['url' => $url, 'authorization' => (string) ($headers['authorization'][0] ?? ''), 'body' => $body, 'timeout' => $options['timeout'] ?? null, 'max_duration' => $options['max_duration'] ?? null, 'max_redirects' => $options['max_redirects'] ?? null, 'resolve' => $options['resolve'] ?? []];
        $target           = $body['target'] ?? $body['target_lang'] ?? '';
        $texts            = array_map(static fn (string $text): string => '[' . $target . '] ' . $text, $body['q'] ?? $body['text'] ?? []);

        return new JsonMockResponse(['translatedText' => $texts, 'translations' => array_map(static fn (string $text): array => ['text' => $text], $texts)]);
    }
}
