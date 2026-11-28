<?php

namespace Devlixar\Optimax;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the Optimax API v1. Every method returns the decoded
 * "data" array or throws OptimaxException.
 */
class OptimaxClient
{
    public const VERSION = '1.0.0';

    private ?string $via = null;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeout = 30,
    ) {
    }

    /** Account, plan and crawls used today. */
    public function me(): array
    {
        return $this->send('get', '/me');
    }

    /** Starts a crawl. Returns the sitemap: id, status, progress, ... */
    public function start(string $url): array
    {
        return $this->send('post', '/sitemaps', ['url' => $url])['data'];
    }

    public function status(string $id): array
    {
        return $this->send('get', '/sitemaps/'.rawurlencode($id))['data'];
    }

    /** Your most recent sitemaps, newest first. */
    public function list(int $perPage = 20): array
    {
        return $this->send('get', '/sitemaps', ['per_page' => $perPage]);
    }

    /**
     * The finished sitemap XML (or robots.txt with $format = 'robots').
     * Above 50,000 URLs sitemap.xml is an index; fetch each part listed in
     * the status "files" with $file = 'sitemap-2.xml'.
     */
    public function download(string $id, string $format = 'xml', string $file = 'sitemap.xml'): string
    {
        $query = $format === 'xml' ? ($file === 'sitemap.xml' ? [] : ['file' => $file]) : ['format' => $format];

        try {
            $response = $this->request()
                ->withHeaders(['Accept' => $format === 'robots' ? 'text/plain' : 'application/xml'])
                ->timeout(max(120, $this->timeout))   // large files
                ->get('/sitemaps/'.rawurlencode($id).'/download', $query);
        } catch (ConnectionException $e) {
            throw new OptimaxException('Could not reach Optimax: '.$e->getMessage(), 'connection_failed');
        }

        $this->guard($response);

        return $response->body();
    }

    private function send(string $method, string $path, array $data = []): array
    {
        try {
            $response = $this->request()->{$method}($path, $data);
        } catch (ConnectionException $e) {
            throw new OptimaxException('Could not reach Optimax: '.$e->getMessage(), 'connection_failed');
        }

        $this->guard($response);

        return (array) $response->json();
    }

    private function request(): PendingRequest
    {
        if (! $this->apiKey) {
            throw new OptimaxException('Set OPTIMAX_API_KEY in your .env file. Create a key at https://optimax.devlixar.com/dashboard/api-keys', 'not_configured');
        }

        return Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeout)
            // Lets Optimax support see which tool and versions a site uses.
            ->withUserAgent('optimax-laravel/'.self::VERSION)
            ->withHeaders(array_filter([
                'X-Optimax-Platform' => 'PHP '.PHP_VERSION.'; Laravel '.app()->version(),
                'X-Optimax-Via'      => $this->via,
            ]));
    }

    /** Marks the next calls as coming from another tool (the Vue card). */
    public function via(?string $tool): static
    {
        $this->via = $tool;

        return $this;
    }

    private function guard(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        throw new OptimaxException(
            (string) ($response->json('message') ?: 'Optimax answered with HTTP '.$response->status()),
            (string) ($response->json('code') ?: 'http_'.$response->status()),
            $response->status(),
        );
    }
}
