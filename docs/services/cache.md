# Cache

VLight has two cache drivers in `VLight\Application\Drive\Cache`. Both connect lazily, on first use.

| Driver | Class | PHP extension |
|--------|-------|---------------|
| Redis | `Drive\Cache\Redis` | `redis` |
| Memcached | `Drive\Cache\Memcached` | `memcached` |

## Redis

```php
use VLight\Application\Drive\Cache\Redis;

$cache = new Redis();   // settings from .env

$cache->set('greeting', 'hello');            // default TTL
$cache->set('user:1', ['name' => 'Ada'], 600);   // 10 minutes; arrays are serialized
$cache->get('user:1');                        // ['name' => 'Ada']
$cache->get('missing', 'fallback');           // 'fallback'
$cache->has('user:1');                        // true
$cache->delete('user:1');
$cache->increment('visits');                  // 1, 2, 3, …
```

### Remember

Compute a value only when it isn't cached yet:

```php
$stats = $cache->remember('stats', 300, function () {
    return expensiveStatsQuery();
});

$config = $cache->rememberForever('config', fn() => loadConfig());
```

### Configuration

```ini
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=
REDIS_TIMEOUT=0.0
REDIS_PREFIX=myapp:
REDIS_DEFAULT_TTL=3600
REDIS_COMPRESSION=false
REDIS_DEBUG=false
```

Or pass an array (a non-empty `.env` value wins): `host`, `port`, `timeout`, `auth`, `prefix`, `debug`, `ttl`, `compression`.

```php
$cache = new Redis(['host' => 'redis', 'prefix' => 'shop:', 'ttl' => 60]);
```

Every key is stored with the prefix. `clearPrefix()` deletes every key under it, and `getClient()` returns the underlying `\Redis` object for anything else.

### Methods

| Method | Description |
|--------|-------------|
| `set($key, $value, ?int $ttl = null)` | Store a value. |
| `get($key, $fallback = null)` | Read a value. |
| `has($key)` / `exists($key)` | Whether the key exists. |
| `delete($key)` | Remove a key. |
| `increment($key, $by = 1)` | Add to a counter, returns the new value. |
| `remember($key, $ttl, callable $cb)` | Read, or compute and store. |
| `rememberForever($key, callable $cb)` | Same, without expiry. |
| `clearPrefix()` | Delete all keys with this prefix. |
| `getClient()` | The `\Redis` client. |

## Memcached

```php
use VLight\Application\Drive\Cache\Memcached;

$cache = new Memcached([]);   // settings from .env; the array is required

$cache->set('greeting', 'hello', 600);
$cache->get('greeting');             // 'hello'
$cache->get('missing', 'default');
$cache->has('greeting');
$cache->increment('visits');
$cache->decrement('stock', 2);
$cache->delete('greeting');
$cache->flush();                     // clear everything
```

```ini
MEMCACHED_HOST=127.0.0.1
MEMCACHED_PORT=11211
MEMCACHED_PREFIX=myapp_
MEMCACHED_DEFAULT_TTL=3600
```

Array keys: `host`, `port`, `prefix`, `default_ttl`.
