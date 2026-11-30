<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Translation;

use Nowo\ManualKitBundle\Settings\EndpointPolicy;
use Nowo\ManualKitBundle\Settings\FallbackManualKitConfigProvider;
use Nowo\ManualKitBundle\Settings\InvalidManualKitConfigException;
use Nowo\ManualKitBundle\Settings\MachineTranslationSettings;
use Nowo\ManualKitBundle\Settings\ManualKitConfig;
use Nowo\ManualKitBundle\Settings\ManualKitConfigProviderInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;

use function count;
use function is_array;
use function is_string;
use function sprintf;

/**
 * LibreTranslate (`/translate`, HTML format) — self-hosted, no account: `docker run -p 5000:5000 libretranslate/libretranslate`.
 *
 * 1.16 (REQ-RUNTIME-004): the URL, optional key and timeouts come from {@see ManualKitConfigProviderInterface} on every
 * request (the bundle wires it), validated and clamped by {@see MachineTranslationSettings}: a missing or invalid
 * value stops the request before it is sent. Without a provider (direct construction) the scalar arguments are the
 * settings.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class LibreTranslateTranslator implements MachineTranslatorInterface
{
    private LoggerInterface $logger;

    private ManualKitConfigProviderInterface $config;

    private EndpointPolicy $endpoints;

    /**
     * @param array<string, string> $languages locale => LibreTranslate language code
     * @param float $timeout idle timeout of the request, in seconds (HttpClient `timeout`)
     * @param float $maxDuration hard deadline of the request, in seconds (HttpClient `max_duration`)
     * @param ManualKitConfigProviderInterface|null $config 1.16: runtime settings, read on every request (null = the
     *                                                      scalar arguments above)
     * @param EndpointPolicy|null $endpoints 1.16: env-only guard of a URL that is not the configured one (null = only
     *                                       the `$url` argument is trusted)
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        string $url,
        #[SensitiveParameter]
        string $apiKey = '',
        private array $languages = [],
        float $timeout = 30.0,
        float $maxDuration = 120.0,
        ?LoggerInterface $logger = null,
        ?ManualKitConfigProviderInterface $config = null,
        ?EndpointPolicy $endpoints = null,
    ) {
        $this->logger    = $logger ?? new NullLogger();
        $this->endpoints = $endpoints ?? new EndpointPolicy($url);
        $this->config    = $config ?? new FallbackManualKitConfigProvider(new ManualKitConfig($apiKey, $url, $timeout, $maxDuration));
    }

    /**
     * {@inheritDoc}
     */
    public function translate(array $texts, string $sourceLocale, string $targetLocale): array
    {
        if ($texts === []) {
            return [];
        }
        // The log context never carries the key (sent in the body) nor the texts.
        $context          = ['bundle' => 'manual_kit', 'provider' => 'libretranslate', 'target_locale' => $targetLocale, 'texts' => count($texts)];
        [$settings, $pin] = $this->settings($context);
        $body             = [
            'q'      => $texts,
            'source' => $this->languages[$sourceLocale] ?? $sourceLocale,
            'target' => $this->languages[$targetLocale] ?? $targetLocale,
            'format' => 'html',
        ];
        if ($settings->apiKey !== '') {
            $body['api_key'] = $settings->apiKey;
        }

        $this->logger->info('Manual machine translation request started.', $context);
        try {
            $data = $this->httpClient->request('POST', rtrim($settings->url, '/') . '/translate', [
                'json'         => $body,
                'timeout'      => $settings->timeout,
                'max_duration' => $settings->maxDuration,
                // ZFI-L1: neither API redirects; a redirect could carry the key or bounce to another host.
                'max_redirects' => 0,
            ] + ($pin === [] ? [] : ['resolve' => $pin]))->toArray();
            $translations = [];
            foreach (is_array($data['translatedText'] ?? null) ? $data['translatedText'] : [] as $text) {
                if (!is_string($text)) {
                    throw new RuntimeException('LibreTranslate returned a translation that is not a string.');
                }
                $translations[] = $text;
            }
            if (count($translations) !== count($texts)) {
                throw new RuntimeException(sprintf('LibreTranslate returned %d translations for %d texts.', count($translations), count($texts)));
            }
        } catch (ExceptionInterface $e) {
            $this->logger->error('Manual machine translation request failed.', $context + ['error' => $e::class]);

            throw new RuntimeException(sprintf('LibreTranslate request failed: %s', $e->getMessage()), 0, $e);
        } catch (RuntimeException $e) {
            $this->logger->error('Manual machine translation request failed.', $context + ['error' => $e::class]);

            throw $e;
        }
        $this->logger->info('Manual machine translation request succeeded.', $context);

        return $translations;
    }

    /**
     * The validated settings of this request and the address pin of its endpoint; an invalid setting or a refused
     * endpoint is logged by name only and stops the request; a failing settings source is logged by exception class.
     *
     * @param array<string, int|string> $context log context (never the key)
     *
     * @return array{MachineTranslationSettings, array<string, string>}
     */
    private function settings(array $context): array
    {
        try {
            $settings = MachineTranslationSettings::fromConfig($this->config->current(), false, true);

            return [$settings, $this->endpoints->check('libretranslate', $settings->url)];
        } catch (InvalidManualKitConfigException $e) {
            $this->logger->error('Manual machine translation settings are invalid.', $context + ['setting' => $e->setting]);

            throw $e;
        } catch (Throwable $e) {
            // ZFI-I4: e.g. a stored secret that cannot be decrypted; never the message (it may quote a value).
            $this->logger->error('Manual machine translation settings could not be read.', $context + ['exception_class' => $e::class]);

            throw $e;
        }
    }
}
