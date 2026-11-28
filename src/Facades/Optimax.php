<?php

namespace Devlixar\Optimax\Facades;

use Devlixar\Optimax\SitemapManager;
use Illuminate\Support\Facades\Facade;

/**
 * Optimax::generate()   start a crawl of OPTIMAX_SITE_URL
 * Optimax::refresh()    check it and save public/sitemap.xml when finished
 * Optimax::client()->me()
 *
 * @method static array generate(?string $url = null)
 * @method static array refresh()
 * @method static array wait(?callable $onTick = null, ?int $timeout = null)
 * @method static array state()
 * @method static string outputPath()
 * @method static \Devlixar\Optimax\OptimaxClient client()
 */
class Optimax extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SitemapManager::class;
    }
}
