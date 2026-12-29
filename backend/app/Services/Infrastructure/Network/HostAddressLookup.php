<?php

declare(strict_types=1);

namespace HiEvents\Services\Infrastructure\Network;

class HostAddressLookup
{
    /**
     * @return array<int, string>
     */
    public function lookup(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $addresses = [];

        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;

            if ($address !== null && filter_var($address, FILTER_VALIDATE_IP)) {
                $addresses[] = $address;
            }
        }

        return array_values(array_unique($addresses));
    }
}
