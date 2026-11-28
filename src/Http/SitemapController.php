<?php

namespace Devlixar\Optimax\Http;

use Devlixar\Optimax\OptimaxException;
use Devlixar\Optimax\SitemapManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * JSON for the Vue component (@devlixar/optimax-vue). The API key stays on
 * the server: the browser only ever talks to these two routes.
 */
class SitemapController extends Controller
{
    public function __construct(SitemapManager $manager)
    {
        // These routes only serve the Vue card: tell Optimax so.
        $manager->client()->via('vue');
    }

    public function status(SitemapManager $manager): JsonResponse
    {
        try {
            return response()->json($manager->refresh());
        } catch (OptimaxException $e) {
            return $this->fail($e);
        }
    }

    public function generate(SitemapManager $manager): JsonResponse
    {
        try {
            $manager->generate();

            return response()->json($manager->refresh(), 202);
        } catch (OptimaxException $e) {
            return $this->fail($e);
        }
    }

    private function fail(OptimaxException $e): JsonResponse
    {
        // Pass on 4xx meaning (limit reached, plan, key); anything else is a 502.
        $status = $e->status >= 400 && $e->status < 500 && $e->status !== 401 ? $e->status : 502;

        return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], $status);
    }
}
