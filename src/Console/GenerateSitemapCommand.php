<?php

namespace Devlixar\Optimax\Console;

use Devlixar\Optimax\OptimaxException;
use Devlixar\Optimax\SitemapManager;
use Illuminate\Console\Command;

/**
 * php artisan optimax:sitemap                    crawl OPTIMAX_SITE_URL, wait, save public/sitemap.xml
 * php artisan optimax:sitemap https://shop.test  crawl another address
 * php artisan optimax:sitemap --no-wait          start it and return (save later with --resume)
 * php artisan optimax:sitemap --resume           wait for / save the last crawl
 * php artisan optimax:sitemap --check            test the API key and show the plan
 */
class GenerateSitemapCommand extends Command
{
    protected $signature = 'optimax:sitemap
        {url? : Website to crawl (default: OPTIMAX_SITE_URL or APP_URL)}
        {--no-wait : Start the crawl and return without waiting}
        {--resume : Wait for the last crawl and save it, without starting a new one}
        {--check : Only check the API key and show your plan}';

    protected $description = 'Generate the XML sitemap with Optimax and save it to public/';

    public function handle(SitemapManager $manager): int
    {
        try {
            if ($this->option('check')) {
                return $this->check($manager);
            }

            if (! $this->option('resume')) {
                $crawl = $manager->generate($this->argument('url'));
                $this->info("Crawl started for {$crawl['url']} (id {$crawl['id']}).");

                if ($this->option('no-wait')) {
                    $this->line('Run "php artisan optimax:sitemap --resume" later to save it.');

                    return self::SUCCESS;
                }
            }

            $bar = $this->output->createProgressBar(100);
            $bar->setFormat(' %current%% [%bar%] %message%');
            $bar->setMessage('waiting…');
            $bar->start();

            $state = $manager->wait(function (array $state) use ($bar) {
                $crawl = $state['crawl'] ?? [];
                $bar->setProgress((int) ($crawl['progress'] ?? 0));
                $bar->setMessage(($crawl['pages_crawled'] ?? 0).' pages checked');
            });

            $bar->finish();
            $this->newLine(2);

            return $this->report($state, $manager);
        } catch (OptimaxException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function check(SitemapManager $manager): int
    {
        $me = $manager->client()->me();

        $keyDomain = $me['key']['domain'] ?? null;

        $this->info('API key works.');
        $this->table(['Website', 'Account', 'Plan', 'Crawls today', 'Max URLs'], [[
            $keyDomain ?? '(none)',
            $me['account']['email'] ?? '',
            $me['plan']['name'] ?? '',
            ($me['plan']['crawls_used_today'] ?? 0).' / '.($me['plan']['crawls_per_day'] ?? '?'),
            $me['plan']['max_urls'] ?? 'Unlimited',
        ]]);

        // Each key works for one website only: catch a mismatch before a crawl.
        $site = strtolower((string) parse_url((string) config('optimax.site_url'), PHP_URL_HOST));
        $site = preg_replace('/^www\./', '', $site);

        if ($keyDomain && $site !== '' && $site !== $keyDomain) {
            $this->warn("OPTIMAX_SITE_URL is {$site}, but this key is for {$keyDomain}. Use a key created for {$site}, or set OPTIMAX_SITE_URL to {$keyDomain}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function report(array $state, SitemapManager $manager): int
    {
        $crawl = $state['crawl'] ?? [];

        if (($crawl['status'] ?? null) === 'completed') {
            $this->info("Saved {$crawl['url_count']} URLs to ".$manager->outputPath());
            $this->line('Submit it in Google Search Console: '.$state['sitemap_url']);

            if (! empty($crawl['limit_reached'])) {
                $this->warn('Your plan\'s URL limit was reached, so some pages are not in the sitemap.');
            }

            return self::SUCCESS;
        }

        if (($crawl['status'] ?? null) === 'failed') {
            $this->error('The crawl failed: '.($crawl['error'] ?: 'unknown error'));

            return self::FAILURE;
        }

        $this->warn('Still crawling. Run "php artisan optimax:sitemap --resume" later to save it.');

        return self::SUCCESS;
    }
}
