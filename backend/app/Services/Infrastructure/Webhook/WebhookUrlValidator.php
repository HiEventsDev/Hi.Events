<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Webhook;

use HiEvents\Exceptions\UnsafeWebhookUrlException;
use HiEvents\Services\Infrastructure\Network\HostAddressLookup;
use HiEvents\Services\Infrastructure\Network\PublicIpAddress;
use HiEvents\Services\Infrastructure\Webhook\DTO\WebhookTargetDTO;
use Illuminate\Support\Facades\Config;

class WebhookUrlValidator
{
    private const array ALLOWED_SCHEMES = ['http', 'https'];

    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    private const array BLOCKED_HOSTS = [
        'localhost',
        '127.0.0.1',
        '::1',
        '0.0.0.0',
    ];

    private const array BLOCKED_TLDS = [
        '.localhost',
        '.local',
        '.internal',
        '.intranet',
    ];

    private const array CLOUD_METADATA_HOSTS = [
        '169.254.169.254',
        'metadata.google.internal',
        'metadata.goog',
    ];

    public function __construct(
        private readonly HostAddressLookup $hostAddressLookup,
    ) {}

    /**
     * @throws UnsafeWebhookUrlException
     */
    public function validate(string $url): WebhookTargetDTO
    {
        $parsedUrl = parse_url($url);

        if ($parsedUrl === false || ! isset($parsedUrl['host']) || $parsedUrl['host'] === '') {
            throw new UnsafeWebhookUrlException(__('The :attribute must be a valid URL.'));
        }

        $scheme = strtolower($parsedUrl['scheme'] ?? '');

        if (! in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            throw new UnsafeWebhookUrlException(__('The :attribute must use http or https protocol.'));
        }

        $host = $this->unwrapIpv6Literal(strtolower($parsedUrl['host']));
        $port = $parsedUrl['port'] ?? self::DEFAULT_PORTS[$scheme];

        $allowedInternalAddresses = $this->allowedInternalAddresses($host);

        if ($allowedInternalAddresses !== []) {
            return new WebhookTargetDTO(
                host: $host,
                port: $port,
                ipAddresses: $allowedInternalAddresses,
            );
        }

        if (in_array($host, self::BLOCKED_HOSTS, true)) {
            throw new UnsafeWebhookUrlException(__('The :attribute cannot point to localhost or internal addresses.'));
        }

        if ($this->hasBlockedTld($host)) {
            throw new UnsafeWebhookUrlException(__('The :attribute cannot use reserved domain names.'));
        }

        if ($this->isCloudMetadataHost($host)) {
            throw new UnsafeWebhookUrlException(__('The :attribute cannot point to cloud metadata endpoints.'));
        }

        $ipAddresses = $this->resolveHostAddresses($host);

        foreach ($ipAddresses as $ipAddress) {
            if (! $this->isPubliclyRoutable($ipAddress)) {
                throw new UnsafeWebhookUrlException(
                    __('The :attribute cannot point to private or internal IP addresses.')
                );
            }
        }

        return new WebhookTargetDTO(
            host: $host,
            port: $port,
            ipAddresses: $ipAddresses,
        );
    }

    /**
     * @return array<int, string>
     *
     * @throws UnsafeWebhookUrlException
     */
    private function resolveHostAddresses(string $host): array
    {
        $addresses = $this->hostAddressLookup->lookup($host);

        if ($addresses === []) {
            throw new UnsafeWebhookUrlException(__('The :attribute could not be resolved to a public address.'));
        }

        return $addresses;
    }

    private function isPubliclyRoutable(string $ipAddress): bool
    {
        $normalised = $this->normaliseToRoutableIp($ipAddress);

        if (! filter_var($normalised, FILTER_VALIDATE_IP)) {
            return false;
        }

        if (filter_var($normalised, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        return PublicIpAddress::isPublic($normalised);
    }

    private function normaliseToRoutableIp(string $ipAddress): string
    {
        $binary = @inet_pton($ipAddress);

        if ($binary === false || strlen($binary) !== 16) {
            return $ipAddress;
        }

        $embeddedIpv4 = $this->extractEmbeddedIpv4($binary);

        return $embeddedIpv4 ?? $ipAddress;
    }

    private function extractEmbeddedIpv4(string $binary): ?string
    {
        $ipv4MappedPrefix = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff";
        $nat64Prefix = "\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00";
        $teredoPrefix = "\x20\x01\x00\x00";
        $sixToFourPrefix = "\x20\x02";

        if (str_starts_with($binary, $ipv4MappedPrefix) || str_starts_with($binary, $nat64Prefix)) {
            return inet_ntop(substr($binary, 12));
        }

        if (str_starts_with($binary, $sixToFourPrefix)) {
            return inet_ntop(substr($binary, 2, 4));
        }

        if (str_starts_with($binary, $teredoPrefix)) {
            return inet_ntop(substr($binary, 12) ^ "\xff\xff\xff\xff");
        }

        if (str_starts_with($binary, str_repeat("\x00", 12)) && substr($binary, 12) !== "\x00\x00\x00\x00") {
            return inet_ntop(substr($binary, 12));
        }

        return null;
    }

    private function unwrapIpv6Literal(string $host): string
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return substr($host, 1, -1);
        }

        return $host;
    }

    private function hasBlockedTld(string $host): bool
    {
        foreach (self::BLOCKED_TLDS as $tld) {
            if (str_ends_with($host, $tld)) {
                return true;
            }
        }

        return false;
    }

    private function isCloudMetadataHost(string $host): bool
    {
        foreach (self::CLOUD_METADATA_HOSTS as $metadataHost) {
            if ($host === $metadataHost || str_ends_with($host, '.'.$metadataHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     *
     * @throws UnsafeWebhookUrlException
     */
    private function allowedInternalAddresses(string $host): array
    {
        $allowedHosts = array_filter(array_map('trim', explode(',', Config::string('app.allowed_internal_webhook_hosts'))));

        if ($allowedHosts === []) {
            return [];
        }

        if (in_array($host, $allowedHosts, true)) {
            return $this->resolveHostAddresses($host);
        }

        return array_values(array_intersect($this->hostAddressLookup->lookup($host), $allowedHosts));
    }
}
