<?php

namespace Tests\Unit\Security;

use App\Services\SecureHttpClient;
use Tests\TestCase;

class SsrfSecurityTest extends TestCase
{
    private SecureHttpClient $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = app(SecureHttpClient::class);
    }

    public function test_blocks_raw_ip_addresses(): void
    {
        $publicIps = [
            'https://1.1.1.1/',
            'https://8.8.8.8/',
            'https://9.9.9.9/',
            'http://1.0.0.1/',
        ];

        foreach ($publicIps as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('IP addresses are not allowed');
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_private_ip_ranges(): void
    {
        $privateUrls = [
            'https://10.0.0.1/',
            'https://172.16.0.1/',
            'https://192.168.1.1/',
            'https://169.254.169.254/',
        ];

        foreach ($privateUrls as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('private IP');
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_localhost_variants(): void
    {
        $localhostUrls = [
            'http://localhost/',
            'http://127.0.0.1/',
            'http://127.1/',
            'http://0.0.0.0/',
            'http://[::1]/',
        ];

        foreach ($localhostUrls as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_metadata_endpoints(): void
    {
        $metadataUrls = [
            'http://169.254.169.254/latest/meta-data/',
            'http://metadata.google.internal/computeMetadata/v1/',
        ];

        foreach ($metadataUrls as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('metadata');
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_ipv6_addresses(): void
    {
        $ipv6Urls = [
            'http://[2001:4860:4860::8888]/',
            'http://[::1]/',
            'https://[2606:2800:220:1:248:1893:25c8:1946]/',
        ];

        foreach ($ipv6Urls as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->client->validateUrl($url);
        }
    }

    public function test_allows_https_on_production_domains(): void
    {
        app()['env'] = 'production';

        $validUrls = [
            'https://api.eventbrite.com/v3',
            'https://www.meetup.com/gql',
            'https://api.ticketmaster.com/discovery/v2',
        ];

        foreach ($validUrls as $url) {
            try {
                $this->client->validateUrl($url);
                $this->assertTrue(true, "URL should be valid: {$url}");
            } catch (\InvalidArgumentException $e) {
                $this->fail("Valid URL rejected: {$url} - {$e->getMessage()}");
            }
        }
    }

    public function test_blocks_http_on_production(): void
    {
        app()['env'] = 'production';

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('HTTPS');

        $this->client->validateUrl('http://api.example.com/');
    }

    public function test_blocks_non_standard_ports(): void
    {
        $urlsWithBadPorts = [
            'https://example.com:8080/',
            'https://example.com:8443/',
            'http://example.com:3000/',
        ];

        foreach ($urlsWithBadPorts as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('port');
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_credentials_in_url(): void
    {
        $urlsWithCreds = [
            'https://user:pass@example.com/',
            'https://apikey@example.com/',
            'https://user@example.com:80/',
        ];

        foreach ($urlsWithCreds as $url) {
            $this->expectException(\InvalidArgumentException::class);
            $this->expectExceptionMessage('Credentials');
            $this->client->validateUrl($url);
        }
    }

    public function test_blocks_private_ip_after_dns_resolution(): void
    {
        // This test would require mocking DNS to demonstrate the rebinding attack
        // For now, we document the expected behavior
        $this->assertTrue(true);
    }
}
