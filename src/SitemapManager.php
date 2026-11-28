<?php

namespace Devlixar\Optimax;

use Illuminate\Support\Facades\File;

/**
 * Starts crawls, follows the latest one and saves the finished sitemap to
 * public/. What happened last is kept in storage/app/optimax.json so the
 * artisan command, the scheduler and the Vue component all agree.
 */
class SitemapManager
{
    public function __construct(
        private readonly OptimaxClient $client,
        private readonly array $config,
    ) {
    }

    public function client(): OptimaxClient
    {
        return $this->client;
    }

    /** Starts a crawl of $url (default: config site_url) and remembers it. */
    public function generate(?string $url = null): array
    {
        $url = $url ?: (string) ($this->config['site_url'] ?? '');

        if ($url === '') {
            throw new OptimaxException('Set OPTIMAX_SITE_URL (or APP_URL) to the website to crawl.', 'not_configured');
        }

        $crawl = $this->client->start($url);

        $this->writeState([
            'crawl'      => $crawl,
            'started_at' => now()->toIso8601String(),
            'saved_at'   => null,
            'saved_id'   => $this->state()['saved_id'] ?? null,
            'last_saved' => $this->state()['last_saved'] ?? null,
            'error'      => null,
        ]);

        return $crawl;
    }

    /**
     * Checks the latest crawl, saves the file once it has finished, and
     * returns the state. Cheap to call often: finished crawls are not
     * fetched again.
     */
    public function refresh(): array
    {
        $state = $this->state();
        $crawl = $state['crawl'] ?? null;

        if (! $crawl || ($crawl['is_finished'] ?? false) && ($state['saved_id'] ?? null) === ($crawl['id'] ?? null)) {
            return $this->present($state);
        }

        if (! ($crawl['is_finished'] ?? false)) {
            $crawl = $this->client->status($crawl['id']);
            $state['crawl'] = $crawl;
        }

        if (($crawl['status'] ?? null) === 'completed' && ($state['saved_id'] ?? null) !== $crawl['id']) {
            $state = $this->save($crawl, $state);
        } elseif (($crawl['status'] ?? null) === 'failed') {
            $state['error'] = $crawl['error'] ?: 'The crawl failed.';
        }

        $this->writeState($state);

        return $this->present($state);
    }

    /** Waits for the latest crawl to finish (artisan / queue only). */
    public function wait(?callable $onTick = null, ?int $timeout = null): array
    {
        $deadline = time() + ($timeout ?? (int) ($this->config['wait_timeout'] ?? 3600));
        $failures = 0;
        $state    = $this->present($this->state());

        do {
            try {
                $state = $this->refresh();
                $failures = 0;
            } catch (OptimaxException $e) {
                // A slow or dropped status check is not a failed crawl: the
                // crawl keeps running on Optimax. Retry a few times first.
                $temporary = $e->errorCode === 'connection_failed' || $e->status >= 500 || $e->status === 429;

                if (! $temporary || ++$failures >= 5) {
                    throw $e;
                }

                sleep(max(5, (int) ($this->config['poll_seconds'] ?? 5)) * $failures);

                continue;
            }

            if ($onTick) {
                $onTick($state);
            }

            if ($state['crawl']['is_finished'] ?? true) {
                return $state;
            }

            sleep(max(1, (int) ($this->config['poll_seconds'] ?? 5)));
        } while (time() < $deadline);

        return $state;
    }

    /** Full path of the sitemap file in public/. */
    public function outputPath(): string
    {
        return public_path(ltrim((string) ($this->config['output_path'] ?? 'sitemap.xml'), '/\\'));
    }

    public function state(): array
    {
        $file = $this->stateFile();

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }

    private function save(array $crawl, array $state): array
    {
        $path = $this->outputPath();
        File::ensureDirectoryExists(dirname($path));

        // Over 50,000 URLs the main file is an index of sitemap-1.xml,
        // sitemap-2.xml...; those parts go next to it. Download everything
        // first, then swap the files in, so a failed download changes nothing
        // and visitors never get half a file.
        $files = $crawl['files'] ?? ['sitemap.xml'];
        $ready = [];

        foreach ($files as $name) {
            if (! preg_match('/^sitemap(-\d+)?\.xml$/', (string) $name)) {
                continue;
            }

            $xml = $this->client->download($crawl['id'], 'xml', $name);

            if (! str_contains($xml, '<urlset') && ! str_contains($xml, '<sitemapindex')) {
                throw new OptimaxException("The downloaded file {$name} is not a sitemap.", 'bad_download');
            }

            $target = $name === 'sitemap.xml' ? $path : dirname($path).DIRECTORY_SEPARATOR.$name;
            file_put_contents($target.'.tmp', $xml);
            $ready[$target.'.tmp'] = $target;
        }

        // Parts first, the index last, so the index never points at a missing part.
        foreach (array_reverse($ready, true) as $tmp => $target) {
            rename($tmp, $target);
        }

        if (! empty($this->config['write_robots_txt']) && ! is_file(public_path('robots.txt'))) {
            file_put_contents(public_path('robots.txt'), $this->client->download($crawl['id'], 'robots'));
        }

        $state['saved_id']   = $crawl['id'];
        $state['saved_at']   = now()->toIso8601String();
        $state['last_saved'] = [
            'id'        => $crawl['id'],
            'url_count' => $crawl['url_count'] ?? null,
            'saved_at'  => $state['saved_at'],
        ];
        $state['error'] = null;

        return $state;
    }

    private function present(array $state): array
    {
        $public = '/'.ltrim(str_replace('\\', '/', (string) ($this->config['output_path'] ?? 'sitemap.xml')), '/');

        return [
            'crawl'       => $state['crawl'] ?? null,
            'last_saved'  => $state['last_saved'] ?? null,
            'error'       => $state['error'] ?? null,
            'file_exists' => is_file($this->outputPath()),
            'sitemap_url' => rtrim((string) ($this->config['site_url'] ?? ''), '/').$public,
        ];
    }

    private function writeState(array $state): void
    {
        File::ensureDirectoryExists(dirname($this->stateFile()));
        file_put_contents($this->stateFile(), json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function stateFile(): string
    {
        return storage_path('app/optimax.json');
    }
}
