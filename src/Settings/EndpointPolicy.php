<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Settings;

use Closure;

use function filter_var;
use function gethostbynamel;
use function in_array;
use function parse_url;
use function rtrim;
use function strtolower;
use function trim;

use const FILTER_FLAG_GLOBAL_RANGE;
use const FILTER_VALIDATE_IP;

/**
 * Env-only guard of the machine translation endpoint (1.16, audit ZFI-M1): where the key and the chapter text may be
 * sent when the URL does not come from the bundle configuration (Instance Settings, a host provider).
 *
 * The configured URL (`machine_translation.url`, `.env`) and the built-in DeepL endpoints (empty URL) are trusted as
 * in 1.15. Any other URL must pass, before any request:
 * - DeepL: `https://api.deepl.com` or `https://api-free.deepl.com` (port 443);
 * - LibreTranslate: a host listed in the env-only `machine_translation.allowed_hosts`, over https unless the env-only
 *   `machine_translation.allow_http` is true;
 * - both: every address the host resolves to (or the IP literal) is a global one: private, loopback, link-local,
 *   CGNAT and reserved ranges are refused. The checked address is pinned for the request (HttpClient `resolve`), so
 *   a second DNS answer cannot move it.
 *
 * A refusal throws {@see InvalidManualKitConfigException} (`machine_translation.url`); its message holds neither the
 * URL nor the key. Stateless (worker-safe).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class EndpointPolicy
{
    /** The only DeepL hosts a URL that does not come from the configuration may name. */
    public const array DEEPL_HOSTS = ['api.deepl.com', 'api-free.deepl.com'];

    /** @var list<string> */
    private array $allowedHosts;

    /**
     * @param string $configuredUrl `machine_translation.url` of the bundle configuration (trusted)
     * @param list<string> $allowedHosts `machine_translation.allowed_hosts` (LibreTranslate, env-only)
     * @param bool $allowHttp `machine_translation.allow_http` (LibreTranslate, env-only)
     * @param (Closure(string): list<string>)|null $resolver host => IPv4 addresses (null = the system resolver)
     */
    public function __construct(
        private string $configuredUrl = '',
        array $allowedHosts = [],
        private bool $allowHttp = false,
        private ?Closure $resolver = null,
    ) {
        $hosts = [];
        foreach ($allowedHosts as $host) {
            $hosts[] = strtolower(trim($host));
        }
        $this->allowedHosts = $hosts;
    }

    /**
     * Checks the endpoint of a request.
     *
     * @param string $provider `deepl` or `libretranslate`
     * @param string $url the validated absolute http(s) URL of the request ('' = DeepL default endpoint)
     *
     * @throws InvalidManualKitConfigException when the endpoint is refused
     *
     * @return array<string, string> HttpClient `resolve` pin (host => checked address); [] for a trusted URL
     */
    public function check(string $provider, string $url): array
    {
        if ($url === '' || rtrim($url, '/') === rtrim(trim($this->configuredUrl), '/')) {
            return [];
        }
        /** @var array{scheme: string, host: string, port?: int} $parts validated by MachineTranslationSettings */
        $parts  = parse_url($url);
        $scheme = strtolower($parts['scheme']);
        $host   = strtolower(trim($parts['host'], '[]'));

        if ($provider === 'deepl') {
            if ($scheme !== 'https' || !in_array($host, self::DEEPL_HOSTS, true) || ($parts['port'] ?? 443) !== 443) {
                throw $this->refused('a DeepL URL that does not come from the configuration must be https://api.deepl.com or https://api-free.deepl.com.');
            }
        } else {
            if (!in_array($host, $this->allowedHosts, true)) {
                throw $this->refused('its host is not listed in the env-only "nowo_manual_kit.machine_translation.allowed_hosts".');
            }
            if ($scheme !== 'https' && !$this->allowHttp) {
                throw $this->refused('https is required ("nowo_manual_kit.machine_translation.allow_http" is false).');
            }
        }

        $literal = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips     = $literal ? [$host] : ($this->resolver ?? $this->resolve(...))($host);
        if ($ips === []) {
            throw $this->refused('its host could not be resolved.');
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw $this->refused('its host is or resolves to a private, loopback, link-local or reserved address.');
            }
        }

        return $literal ? [] : [$host => $ips[0]];
    }

    /**
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        $ips = gethostbynamel($host);

        return $ips === false ? [] : $ips;
    }

    private function refused(string $reason): InvalidManualKitConfigException
    {
        return new InvalidManualKitConfigException('machine_translation.url', 'the endpoint is refused: ' . $reason);
    }
}
