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
 * DeepL API (`/v2/translate`, XML tag handling). A key ending in `:fx` is a DeepL API Free key and goes to
 * api-free.deepl.com.
 *
 * 1.16 (REQ-RUNTIME-004): the key, endpoint, timeouts and formality come from {@see ManualKitConfigProviderInterface}
 * on every request (the bundle wires it), validated and clamped by {@see MachineTranslationSettings}: a missing or
 * invalid value stops the request before it is sent. Without a provider (direct construction) the scalar arguments
 * are the settings.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class DeepLTranslator implements MachineTranslatorInterface
{
    /** DeepL needs a regional variant for these target languages. */
    private const array TARGETS = ['en' => 'EN-GB', 'pt' => 'PT-PT'];

    private LoggerInterface $logger;

    private ManualKitConfigProviderInterface $config;

    private EndpointPolicy $endpoints;

    /**
     * @param string $formality `default`, `less` or `more` (sent as `prefer_*`, so languages
     *                          without formality still translate)
     * @param array<string, string> $languages locale => DeepL target language, over the defaults
     * @param float $timeout idle timeout of the request, in seconds (HttpClient `timeout`)
     * @param float $maxDuration hard deadline of the request, in seconds (HttpClient `max_duration`)
     * @param ManualKitConfigProviderInterface|null $config 1.16: runtime settings, read on every request (null = the
     *                                                      scalar arguments above)
     * @param EndpointPolicy|null $endpoints 1.16: env-only guard of a URL that is not the configured one (null = only
     *                                       the `$url` argument is trusted)
     */
    public function __construct(
        private HttpClientInterface $httpClient,
        #[SensitiveParameter]
        string $apiKey,
        string $url = '',
        string $formality = 'default',
        private array $languages = [],
        float $timeout = 30.0,
        float $maxDuration = 120.0,
        ?LoggerInterface $logger = null,
        ?ManualKitConfigProviderInterface $config = null,
        ?EndpointPolicy $endpoints = null,
    ) {
        $this->logger    = $logger ?? new NullLogger();
        $this->endpoints = $endpoints ?? new EndpointPolicy($url);
        $this->config    = $config ?? new FallbackManualKitConfigProvider(new ManualKitConfig($apiKey, $url, $timeout, $maxDuration, $formality));
    }

    /**
     * {@inheritDoc}
     */
    public function translate(array $texts, string $sourceLocale, string $targetLocale): array
    {
        if ($texts === []) {
            return [];
        }
        // The key travels in a header only; the log context never carries it nor the texts.
        $context          = ['bundle' => 'manual_kit', 'provider' => 'deepl', 'target_locale' => $targetLocale, 'texts' => count($texts)];
        [$settings, $pin] = $this->settings($context);
        $endpoint         = $settings->url !== '' ? rtrim($settings->url, '/') : (str_ends_with($settings->apiKey, ':fx') ? 'https://api-free.deepl.com' : 'https://api.deepl.com');
        $body             = [
            'text'                => $texts,
            'source_lang'         => $this->language($sourceLocale),
            'target_lang'         => $this->languages[$targetLocale] ?? self::TARGETS[$targetLocale] ?? $this->language($targetLocale),
            'tag_handling'        => 'xml',
            'ignore_tags'         => ['x'],
            'preserve_formatting' => true,
        ];
        if ($settings->formality !== 'default') {
            $body['formality'] = 'prefer_' . $settings->formality;
        }

        $this->logger->info('Manual machine translation request started.', $context);
        try {
            $data = $this->httpClient->request('POST', $endpoint . '/v2/translate', [
                'headers'      => ['Authorization' => 'DeepL-Auth-Key ' . $settings->apiKey],
                'json'         => $body,
                'timeout'      => $settings->timeout,
                'max_duration' => $settings->maxDuration,
                // ZFI-L1: neither API redirects; a redirect could carry the key or bounce to another host.
                'max_redirects' => 0,
            ] + ($pin === [] ? [] : ['resolve' => $pin]))->toArray();
            $translations = [];
            foreach (is_array($data['translations'] ?? null) ? $data['translations'] : [] as $row) {
                if (!is_array($row) || !is_string($row['text'] ?? null)) {
                    throw new RuntimeException('DeepL returned a translation without text.');
                }
                $translations[] = $row['text'];
            }
            if (count($translations) !== count($texts)) {
                throw new RuntimeException(sprintf('DeepL returned %d translations for %d texts.', count($translations), count($texts)));
            }
        } catch (ExceptionInterface $e) {
            $this->logger->error('Manual machine translation request failed.', $context + ['error' => $e::class]);

            throw new RuntimeException(sprintf('DeepL request failed: %s', $e->getMessage()), 0, $e);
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
            $settings = MachineTranslationSettings::fromConfig($this->config->current(), true, false);

            return [$settings, $this->endpoints->check('deepl', $settings->url)];
        } catch (InvalidManualKitConfigException $e) {
            $this->logger->error('Manual machine translation settings are invalid.', $context + ['setting' => $e->setting]);

            throw $e;
        } catch (Throwable $e) {
            // ZFI-I4: e.g. a stored secret that cannot be decrypted; never the message (it may quote a value).
            $this->logger->error('Manual machine translation settings could not be read.', $context + ['exception_class' => $e::class]);

            throw $e;
        }
    }

    private function language(string $locale): string
    {
        return strtoupper(str_replace('_', '-', $locale));
    }
}
