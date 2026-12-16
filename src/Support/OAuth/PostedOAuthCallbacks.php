<?php

namespace Datalogix\GuardianOAuth\Support\OAuth;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A callback the provider posted (`response_mode=form_post`), kept on `guardian.cache_store` while the browser is sent
 * to the callback: the code, the state and the user's data in its URL would end up in logs, the history and proxies.
 */
class PostedOAuthCallbacks
{
    /**
     * The query parameter of the callback with the key of what was posted.
     */
    public const QUERY_KEY = 'form_post';

    public const TTL = 300;

    /**
     * In bytes, as JSON: far more than a provider posts, so that anyone can't fill the cache.
     */
    public const MAX_SIZE = 16384;

    /**
     * The key to give the callback, or `null` for a post too large to keep.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function put(array $payload): ?string
    {
        if (strlen((string) json_encode($payload)) > static::MAX_SIZE) {
            return null;
        }

        $key = Str::random(40);

        $this->cache()->put($this->cacheKey($key), $payload, static::TTL);

        return $key;
    }

    /**
     * Once only: an expired or unknown key gives nothing, and the callback fails like a stale state.
     *
     * @return array<array-key, mixed>
     */
    public function pull(string $key): array
    {
        $payload = $key === '' ? null : $this->cache()->pull($this->cacheKey($key));

        return is_array($payload) ? $payload : [];
    }

    /**
     * What the callback reads instead of its query: only for one carrying a key.
     */
    public function restore(Request $request): void
    {
        if ($request->query->has(static::QUERY_KEY)) {
            $request->query->replace($this->pull((string) $request->query(static::QUERY_KEY)));
        }
    }

    protected function cacheKey(string $key): string
    {
        return "guardian:oauth:form-post:{$key}";
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }
}
