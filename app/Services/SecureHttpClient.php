<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SecureHttpClient
{
    /**
     * Allowed TLDs for API endpoints.
     */
    private const ALLOWED_TLDS = ['com', 'org', 'net', 'io', 'co', 'app', 'dev', 'api', 'tech', 'me'];

    /**
     * Private IP ranges that should be blocked.
     */
    private const PRIVATE_IP_PATTERNS = [
        '/^127\./',           // Loopback
        '/^10\./',            // Private Class A
        '/^172\.(1[6-9]|2[0-9]|3[0-1])\./', // Private Class B
        '/^192\.168\./',      // Private Class C
        '/^169\.254\./',      // Link-local
        '/^fc00:/i',          // IPv6 private
        '/^fe80:/i',          // IPv6 link-local
        '/^::1$/i',           // IPv6 loopback
    ];

    /**
     * Known metadata endpoints that should never be accessed.
     */
    private const METADATA_ENDPOINTS = [
        '169.254.169.254',    // AWS, Azure
        'metadata.google.internal', // GCP
    ];

    /**
     * Maximum allowed timeout for API requests (seconds).
     */
    private const MAX_TIMEOUT = 30;

    /**
     * Create a secure HTTP client with SSRF protection.
     */
    public function createClient(array $headers = []): PendingRequest
    {
        return Http::timeout(self::MAX_TIMEOUT)
            ->withHeaders(array_merge([
                'User-Agent' => 'ConferenceHub/1.0',
                'Accept' => 'application/json',
            ], $headers))
            ->withOptions([
                'allow_redirects' => false, // Don't follow redirects automatically
                'verify' => true,          // Always verify SSL
            ])
            ->throw(function ($response) {
                return $this->handleError($response);
            });
    }

    /**
     * Validate that a URL is safe to call (SSRF protection).
     *
     * @throws \InvalidArgumentException if URL is unsafe
     */
    public function validateUrl(string $url): void
    {
        // Parse the URL
        $parsed = parse_url($url);

        if ($parsed === false || !isset($parsed['host'])) {
            throw new \InvalidArgumentException('Invalid URL format');
        }

        $host = strtolower($parsed['host']);
        $scheme = $parsed['scheme'] ?? '';

        // Check for metadata endpoints FIRST (before IP check)
        foreach (self::METADATA_ENDPOINTS as $endpoint) {
            if (str_contains($host, $endpoint)) {
                throw new \InvalidArgumentException('Access to metadata endpoints is blocked');
            }
        }

        // Block IPv6 addresses (contain colons)
        if (str_contains($host, ':')) {
            throw new \InvalidArgumentException('IPv6 addresses are not allowed');
        }

        // Extract IP address from host (handles brackets for IPv6)
        $ip = $this->extractIpFromHost($host);

        // If it's an IP address, check if it's private first
        if ($ip !== null) {
            foreach (self::PRIVATE_IP_PATTERNS as $pattern) {
                if (preg_match($pattern, $ip)) {
                    throw new \InvalidArgumentException('Access to private IP addresses is blocked');
                }
            }
            // If not private, still block public IPs
            throw new \InvalidArgumentException('IP addresses are not allowed');
        }

        // For hostnames, resolve DNS to check if it points to private IPs
        $ips = $this->resolveHost($host);

        foreach ($ips as $resolvedIp) {
            foreach (self::PRIVATE_IP_PATTERNS as $pattern) {
                if (preg_match($pattern, $resolvedIp)) {
                    throw new \InvalidArgumentException('Access to private IP addresses is blocked');
                }
            }
        }

        // Validate TLD (prevent file:// and other schemes)
        $tld = $this->extractTld($host);
        if ($tld && !in_array($tld, self::ALLOWED_TLDS, true) && !$this->isCommonPublicApi($host)) {
            throw new \InvalidArgumentException('Unrecognized TLD or domain');
        }

        // Ensure HTTPS is used (unless explicitly in development mode)
        if (!app()->environment('local') && $scheme !== 'https') {
            throw new \InvalidArgumentException('Only HTTPS URLs are allowed');
        }

        // Block ports other than standard HTTP/HTTPS
        if (isset($parsed['port']) && !in_array($parsed['port'], [80, 443], true)) {
            throw new \InvalidArgumentException('Non-standard ports are blocked');
        }

        // Block usernames/passwords in URL
        if (isset($parsed['user']) || isset($parsed['pass'])) {
            throw new \InvalidArgumentException('Credentials in URL are not allowed');
        }
    }

    /**
     * Extract IP address from host (handles brackets for IPv6).
     */
    private function extractIpFromHost(string $host): ?string
    {
        // Remove IPv6 brackets if present
        $cleanHost = str_replace(['[', ']'], '', $host);

        // Check if it's a valid IP address
        if (filter_var($cleanHost, FILTER_VALIDATE_IP) !== false) {
            return $cleanHost;
        }

        return null;
    }

    /**
     * Resolve a hostname to its IP addresses.
     */
    private function resolveHost(string $host): array
    {
        $ips = gethostbynamel($host);

        if ($ips === false) {
            return [];
        }

        return $ips;
    }

    /**
     * Extract TLD from hostname.
     */
    private function extractTld(string $host): ?string
    {
        // Handle IPv6 addresses in brackets
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            return null; // IPv6 addresses don't have TLDs
        }

        // Handle IPv4 addresses (all numeric parts)
        if (ip2long($host) !== false) {
            return null; // IPv4 addresses don't have TLDs
        }

        $parts = explode('.', $host);
        return end($parts) ?: null;
    }

    /**
     * Check if host is a known public API.
     */
    private function isCommonPublicApi(string $host): bool
    {
        $knownApis = [
            'eventbrite.com',
            'meetup.com',
            'ticketmaster.com',
            'lanyrd.com',
            'confapi.com',
        ];

        foreach ($knownApis as $known) {
            if (str_ends_with($host, $known)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Handle API errors consistently.
     */
    private function handleError($response): \Exception
    {
        $statusCode = $response->status();

        return match (true) {
            $statusCode >= 500 => new \RuntimeException("External API error: {$response->body()}"),
            $statusCode === 429 => new \RuntimeException("Rate limit exceeded"),
            $statusCode >= 400 => new \RuntimeException("Client error: {$response->body()}"),
            default => new \RuntimeException("Unexpected error: {$response->body()}"),
        };
    }

    /**
     * Add authentication to the request.
     */
    public function withAuth(PendingRequest $client, string $authType, array $credentials): PendingRequest
    {
        return match ($authType) {
            'bearer' => $client->withToken($credentials['token'] ?? ''),
            'api_key' => $client->withHeaders([
                $credentials['key_name'] ?? 'X-API-Key' => $credentials['key_value'] ?? '',
            ]),
            'oauth2' => $client->withToken($credentials['access_token'] ?? ''),
            'none' => $client,
            default => throw new \InvalidArgumentException("Unsupported auth type: {$authType}"),
        };
    }
}
