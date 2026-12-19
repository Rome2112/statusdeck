<?php

namespace App\Services;

use App\Models\Monitor;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class EndpointChecker
{
    /**
     * @return array{is_up: bool, status_code: int|null, latency_ms: int|null, error: string|null}
     */
    public function check(Monitor $monitor): array
    {
        $startedAt = hrtime(true);

        try {
            $response = $this->requestWithRedirects($monitor->url, $monitor->timeout);

            $latency = (int) round((hrtime(true) - $startedAt) / 1_000_000);
            $statusCode = $response->status();

            return [
                'is_up' => $statusCode === $monitor->expected_status,
                'status_code' => $statusCode,
                'latency_ms' => $latency,
                'error' => $statusCode === $monitor->expected_status
                    ? null
                    : "Expected HTTP {$monitor->expected_status}, received HTTP {$statusCode}.",
            ];
        } catch (Throwable $exception) {
            return [
                'is_up' => false,
                'status_code' => null,
                'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'error' => $exception->getMessage(),
            ];
        }
    }

    private function requestWithRedirects(string $url, int $timeout): Response
    {
        if (! defined('CURLOPT_RESOLVE')) {
            throw new RuntimeException('The PHP cURL extension is required for safe endpoint checks.');
        }

        $deadline = microtime(true) + $timeout;

        for ($redirect = 0; $redirect <= 5; $redirect++) {
            $target = $this->resolvePublicTarget($url);
            $remaining = $deadline - microtime(true);

            if ($remaining <= 0) {
                throw new RuntimeException("Request timed out after {$timeout} seconds.");
            }

            $address = str_contains($target['address'], ':')
                ? "[{$target['address']}]"
                : $target['address'];
            $resolve = "{$target['host']}:{$target['port']}:{$address}";

            $response = Http::timeout($remaining)
                ->connectTimeout(min($remaining, 3))
                ->withOptions([
                    'verify' => true,
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => [$resolve]],
                ])
                ->head($url);

            $status = $response->status();
            $location = $response->header('Location');

            if ($status < 300 || $status >= 400 || ! is_string($location) || $location === '') {
                return $response;
            }

            if ($redirect === 5) {
                throw new RuntimeException('The endpoint exceeded the five-redirect limit.');
            }

            $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
        }

        throw new RuntimeException('The endpoint exceeded the five-redirect limit.');
    }

    /**
     * @return array{host: string, port: int, address: string}
     */
    private function resolvePublicTarget(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Only valid HTTP and HTTPS URLs can be checked.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('URLs containing credentials cannot be checked.');
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw new RuntimeException('Custom ports are not supported.');
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new RuntimeException('Private and local network hosts cannot be checked.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses = [$host];
        } else {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            $addresses = array_values(array_filter(array_map(
                static fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null,
                $records ?: [],
            )));
        }

        if ($addresses === []) {
            throw new RuntimeException('The host did not resolve to a public IP address.');
        }

        foreach ($addresses as $address) {
            if (! filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            )) {
                throw new RuntimeException('Private and reserved network addresses cannot be checked.');
            }
        }

        return [
            'host' => $host,
            'port' => $port,
            'address' => $addresses[0],
        ];
    }
}
