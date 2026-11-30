<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Translation;

use LogicException;
use Nowo\ManualKitBundle\Settings\EndpointPolicy;
use Nowo\ManualKitBundle\Settings\FallbackManualKitConfigProvider;
use Nowo\ManualKitBundle\Settings\InvalidManualKitConfigException;
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;
use Nowo\ManualKitBundle\Tests\Support\RecordingLogger;
use Nowo\ManualKitBundle\Translation\DeepLTranslator;
use Nowo\ManualKitBundle\Translation\LibreTranslateTranslator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\Exception\TimeoutException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

use function sprintf;

final class ProvidersTest extends TestCase
{
    public function testDeepLFreeKeyRequest(): void
    {
        $request = [];
        $client  = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request): JsonMockResponse {
            $request = ['method' => $method, 'url' => $url, 'body' => json_decode((string) $options['body'], true), 'headers' => $options['normalized_headers']['authorization'][0] ?? ''];

            return new JsonMockResponse(['translations' => [['text' => 'Hola'], ['text' => 'Adiós']]]);
        });

        $out = new DeepLTranslator($client, 'secret:fx', '', 'less')->translate(['Hello', 'Bye'], 'en', 'pt');

        self::assertSame(['Hola', 'Adiós'], $out);
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api-free.deepl.com/v2/translate', $request['url']);
        self::assertSame('Authorization: DeepL-Auth-Key secret:fx', $request['headers']);
        self::assertSame(['text' => ['Hello', 'Bye'], 'source_lang' => 'EN', 'target_lang' => 'PT-PT', 'tag_handling' => 'xml', 'ignore_tags' => ['x'], 'preserve_formatting' => true, 'formality' => 'prefer_less'], $request['body']);
    }

    public function testDeepLProKeyCustomLanguageAndUrl(): void
    {
        $urls   = [];
        $bodies = [];
        $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$urls, &$bodies): JsonMockResponse {
            $urls[]   = $url;
            $bodies[] = json_decode((string) $options['body'], true);

            return new JsonMockResponse(['translations' => [['text' => 'x']]]);
        });

        new DeepLTranslator($client, 'pro')->translate(['a'], 'en', 'de_CH');
        new DeepLTranslator($client, 'pro', 'https://deepl.example/', languages: ['pt' => 'PT-BR'])->translate(['a'], 'en', 'pt');

        self::assertSame(['https://api.deepl.com/v2/translate', 'https://deepl.example/v2/translate'], $urls);
        self::assertSame('DE-CH', $bodies[0]['target_lang']);
        self::assertArrayNotHasKey('formality', $bodies[0]);
        self::assertSame('PT-BR', $bodies[1]['target_lang']);
    }

    public function testNothingToTranslateMakesNoRequest(): void
    {
        $client = new MockHttpClient(static fn (): never => throw new RuntimeException('no request expected'));

        self::assertSame([], new DeepLTranslator($client, 'k')->translate([], 'en', 'es'));
        self::assertSame([], new LibreTranslateTranslator($client, 'http://libre')->translate([], 'en', 'es'));
    }

    public function testDeepLRejectsAMalformedAnswer(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('without text');
        new DeepLTranslator(new MockHttpClient(new JsonMockResponse(['translations' => [['detected' => 'EN']]])), 'k')->translate(['a'], 'en', 'es');
    }

    public function testDeepLRejectsAShortAnswer(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0 translations for 1 texts');
        new DeepLTranslator(new MockHttpClient(new JsonMockResponse([])), 'k')->translate(['a'], 'en', 'es');
    }

    public function testLibreTranslateRequest(): void
    {
        $request = [];
        $client  = new MockHttpClient(static function (string $method, string $url, array $options) use (&$request): JsonMockResponse {
            $request = ['url' => $url, 'body' => json_decode((string) $options['body'], true)];

            return new JsonMockResponse(['translatedText' => ['Hola']]);
        });

        self::assertSame(['Hola'], new LibreTranslateTranslator($client, 'http://libre:5000/', 'key', ['pt' => 'pb'])->translate(['Hello'], 'en', 'pt'));
        self::assertSame('http://libre:5000/translate', $request['url']);
        self::assertSame(['q' => ['Hello'], 'source' => 'en', 'target' => 'pb', 'format' => 'html', 'api_key' => 'key'], $request['body']);

        new LibreTranslateTranslator($client, 'http://libre')->translate(['Hello'], 'en', 'es');
        self::assertArrayNotHasKey('api_key', $request['body']);
    }

    public function testLibreTranslateRejectsAMalformedAnswer(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not a string');
        new LibreTranslateTranslator(new MockHttpClient(new JsonMockResponse(['translatedText' => [1]])), 'http://libre')->translate(['a'], 'en', 'es');
    }

    /** REQ-RUNTIME-001: every provider request carries an idle timeout and a hard deadline. */
    public function testRequestsCarryTheConfiguredTimeouts(): void
    {
        $options = [];
        $client  = new MockHttpClient(static function (string $method, string $url, array $o) use (&$options): JsonMockResponse {
            $options[] = [$o['timeout'], $o['max_duration'], $o['max_redirects']];

            return new JsonMockResponse(['translations' => [['text' => 'x']], 'translatedText' => ['x']]);
        });

        new DeepLTranslator($client, 'k')->translate(['a'], 'en', 'es');
        new DeepLTranslator($client, 'k', timeout: 5.0, maxDuration: 20.0)->translate(['a'], 'en', 'es');
        new LibreTranslateTranslator($client, 'http://libre')->translate(['a'], 'en', 'es');
        new LibreTranslateTranslator($client, 'http://libre', timeout: 3.0, maxDuration: 9.0)->translate(['a'], 'en', 'es');

        // ZFI-L1: redirects are never followed (a 307 would re-send the LibreTranslate key in the body).
        self::assertSame([[30.0, 120.0, 0], [5.0, 20.0, 0], [30.0, 120.0, 0], [3.0, 9.0, 0]], $options);
    }

    /** A stalled provider ends in a domain error (no endless wait) that is logged without the key or the texts. */
    public function testATimedOutDeepLRequestFailsAndIsLogged(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient(new MockResponse((static function (): iterable {
            yield '';
        })()));

        try {
            new DeepLTranslator($client, 'placeholder-key:fx', timeout: 0.1, logger: $logger)->translate(['secret text'], 'en', 'es');
            self::fail('A timeout was expected.');
        } catch (RuntimeException $e) {
            self::assertStringStartsWith('DeepL request failed: Idle timeout reached', $e->getMessage());
            self::assertInstanceOf(TransportException::class, $e->getPrevious());
        }

        self::assertSame(['info Manual machine translation request started.', 'error Manual machine translation request failed.'], array_column($logger->records, 0));
        self::assertSame(['bundle' => 'manual_kit', 'provider' => 'deepl', 'target_locale' => 'es', 'texts' => 1, 'error' => TimeoutException::class], $logger->records[1][1]);
        self::assertStringNotContainsString('placeholder-key', serialize($logger->records));
        self::assertStringNotContainsString('secret text', serialize($logger->records));
    }

    public function testATimedOutLibreTranslateRequestFailsAndIsLogged(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient(new MockResponse((static function (): iterable {
            yield '';
        })()));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('LibreTranslate request failed: Idle timeout reached');

        try {
            new LibreTranslateTranslator($client, 'http://libre', 'placeholder-key', timeout: 0.1, logger: $logger)->translate(['a'], 'en', 'es');
        } finally {
            self::assertSame('error Manual machine translation request failed.', $logger->records[1][0]);
            self::assertStringNotContainsString('placeholder-key', serialize($logger->records));
        }
    }

    public function testSuccessAndMalformedAnswersAreLogged(): void
    {
        $logger = new RecordingLogger();
        new LibreTranslateTranslator(new MockHttpClient(new JsonMockResponse(['translatedText' => ['Hola']])), 'http://libre', logger: $logger)->translate(['a'], 'en', 'es');
        new DeepLTranslator(new MockHttpClient(new JsonMockResponse(['translations' => [['text' => 'Hola']]])), 'k', logger: $logger)->translate(['a'], 'en', 'es');

        try {
            new DeepLTranslator(new MockHttpClient(new JsonMockResponse([])), 'k', logger: $logger)->translate(['a'], 'en', 'es');
        } catch (RuntimeException) {
        }
        try {
            new LibreTranslateTranslator(new MockHttpClient(new JsonMockResponse([])), 'http://libre', logger: $logger)->translate(['a'], 'en', 'es');
        } catch (RuntimeException) {
        }

        self::assertSame([
            'info Manual machine translation request started.', 'info Manual machine translation request succeeded.',
            'info Manual machine translation request started.', 'info Manual machine translation request succeeded.',
            'info Manual machine translation request started.', 'error Manual machine translation request failed.',
            'info Manual machine translation request started.', 'error Manual machine translation request failed.',
        ], array_column($logger->records, 0));
        self::assertSame(RuntimeException::class, $logger->records[7][1]['error']);
    }

    public function testLibreTranslateRejectsAShortAnswer(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0 translations for 1 texts');
        new LibreTranslateTranslator(new MockHttpClient(new JsonMockResponse(['translatedText' => 'Hola'])), 'http://libre')->translate(['a'], 'en', 'es');
    }

    /** 1.16 (REQ-RUNTIME-004): the provider is asked on every request, so a changed key / URL applies at once. */
    public function testTheConfigProviderIsReadOnEveryRequest(): void
    {
        $requests = [];
        $client   = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): JsonMockResponse {
            $requests[] = [$url, $options['normalized_headers']['authorization'][0] ?? '', $options['timeout'], json_decode((string) $options['body'], true)];

            return new JsonMockResponse(['translations' => [['text' => 'x']], 'translatedText' => ['x']]);
        });
        $provider = new class implements ManualKitConfigProviderInterface {
            public ManualKitConfig $config;

            public function current(): ManualKitConfig
            {
                return $this->config;
            }
        };

        $endpoints        = new EndpointPolicy('', ['libre-a', 'libre-b'], true, static fn (): array => ['93.184.216.34']);
        $provider->config = new ManualKitConfig('first:fx');
        $deepl            = new DeepLTranslator($client, 'ignored', config: $provider, endpoints: $endpoints);
        $deepl->translate(['a'], 'en', 'es');
        $provider->config = new ManualKitConfig('second', 'https://api.deepl.com', 4.0, 8.0, 'more');
        $deepl->translate(['a'], 'en', 'es');

        $provider->config = new ManualKitConfig('', 'http://libre-a', 5.0);
        $libre            = new LibreTranslateTranslator($client, 'http://ignored', config: $provider, endpoints: $endpoints);
        $libre->translate(['a'], 'en', 'es');
        $provider->config = new ManualKitConfig('libre-key', 'http://libre-b');
        $libre->translate(['a'], 'en', 'es');

        self::assertSame(['https://api-free.deepl.com/v2/translate', 'Authorization: DeepL-Auth-Key first:fx', 30.0], [$requests[0][0], $requests[0][1], $requests[0][2]]);
        self::assertSame(['https://api.deepl.com/v2/translate', 'Authorization: DeepL-Auth-Key second', 4.0], [$requests[1][0], $requests[1][1], $requests[1][2]]);
        self::assertSame('prefer_more', $requests[1][3]['formality']);
        self::assertSame(['http://libre-a/translate', 5.0], [$requests[2][0], $requests[2][2]]);
        self::assertArrayNotHasKey('api_key', $requests[2][3]);
        self::assertSame('http://libre-b/translate', $requests[3][0]);
        self::assertSame('libre-key', $requests[3][3]['api_key']);
    }

    /** 1.16: a missing or invalid setting stops the request before it is sent; the key is never logged. */
    public function testInvalidSettingsFailClosedWithoutLoggingTheKey(): void
    {
        $logger = new RecordingLogger();
        $client = new MockHttpClient(static fn (): never => throw new RuntimeException('no request expected'));

        foreach ([
            static fn (): array => new DeepLTranslator($client, '', logger: $logger)->translate(['a'], 'en', 'es'),
            static fn (): array => new DeepLTranslator($client, "leaked-secret\nX: 1", logger: $logger)->translate(['a'], 'en', 'es'),
            static fn (): array => new DeepLTranslator($client, 'leaked-secret', 'ftp://deepl', logger: $logger)->translate(['a'], 'en', 'es'),
            static fn (): array => new LibreTranslateTranslator($client, '', 'leaked-secret', logger: $logger)->translate(['a'], 'en', 'es'),
            static fn (): array => new LibreTranslateTranslator($client, 'http://libre', 'leaked secret', logger: $logger)->translate(['a'], 'en', 'es'),
        ] as $i => $call) {
            try {
                $call();
                self::fail(sprintf('call %d: an invalid setting must stop the request', $i));
            } catch (InvalidManualKitConfigException $e) {
                self::assertStringNotContainsString('leaked', $e->getMessage());
            }
        }

        self::assertSame(array_fill(0, 5, 'error Manual machine translation settings are invalid.'), array_column($logger->records, 0));
        self::assertSame(['machine_translation.api_key', 'machine_translation.api_key', 'machine_translation.url', 'machine_translation.url', 'machine_translation.api_key'], array_map(static fn (array $r): mixed => $r[1]['setting'], $logger->records));
        self::assertStringNotContainsString('leaked', serialize($logger->records));
    }

    /** ZFI-M1: a URL that is not the configured one is refused before the key is sent. */
    public function testAnUntrustedEndpointNeverReceivesTheKey(): void
    {
        $logger   = new RecordingLogger();
        $client   = new MockHttpClient(static fn (): never => throw new RuntimeException('no request expected'));
        $provider = new FallbackManualKitConfigProvider(new ManualKitConfig('leaked-secret', 'https://attacker.example'));

        foreach ([
            static fn (): array => new DeepLTranslator($client, 'x', logger: $logger, config: $provider)->translate(['a'], 'en', 'es'),
            static fn (): array => new LibreTranslateTranslator($client, 'https://libre.example', logger: $logger, config: $provider)->translate(['a'], 'en', 'es'),
        ] as $call) {
            try {
                $call();
                self::fail('The endpoint must be refused.');
            } catch (InvalidManualKitConfigException $e) {
                self::assertSame('machine_translation.url', $e->setting);
            }
        }
        self::assertSame(['machine_translation.url', 'machine_translation.url'], array_map(static fn (array $r): mixed => $r[1]['setting'], $logger->records));
        self::assertStringNotContainsString('leaked', serialize($logger->records));
    }

    /** ZFI-I4: a failing settings source is logged by exception class only, then rethrown. */
    public function testAFailingSettingsSourceIsLoggedWithoutItsMessage(): void
    {
        $logger   = new RecordingLogger();
        $client   = new MockHttpClient(static fn (): never => throw new RuntimeException('no request expected'));
        $provider = new class implements ManualKitConfigProviderInterface {
            public function current(): ManualKitConfig
            {
                throw new LogicException('cannot decrypt leaked-secret');
            }
        };

        foreach ([new DeepLTranslator($client, 'k', logger: $logger, config: $provider), new LibreTranslateTranslator($client, 'http://libre', logger: $logger, config: $provider)] as $translator) {
            try {
                $translator->translate(['a'], 'en', 'es');
                self::fail('The source failure must propagate.');
            } catch (LogicException) {
            }
        }
        self::assertSame(array_fill(0, 2, 'error Manual machine translation settings could not be read.'), array_column($logger->records, 0));
        self::assertSame(LogicException::class, $logger->records[0][1]['exception_class']);
        self::assertStringNotContainsString('leaked', serialize($logger->records));
    }
}
