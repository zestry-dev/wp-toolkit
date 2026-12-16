<!--
    Generated from src/Kernel/Lock.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Lock

A lock one request holds at a time, for work that must not run twice at once.

You get one through `Plugin::with_lock()`, which takes it, runs your callback and lets it go. The callback is handed the lock, so a long run can `renew()` it between steps:

```php
$plugin->with_lock(
    'reindex',
    function ( Lock $lock ): void {
        foreach ( $batches as $batch ) {
            $this->index( $batch );

            // Taken over: another request is running it now.
            if ( ! $lock->renew() ) {
                return;
            }
        }
    },
    10 * MINUTE_IN_SECONDS
);
```

A lock that outlives its time — the request holding it was killed, or ran past it without renewing — is taken over by the next request that asks. Choose a time longer than the work takes, or renew it as you go.

The lock is a row in the options table, written in one statement that the database refuses when the row exists, so two requests arriving together cannot both get it. It is per site on a multisite network.

## Methods

### `renew()`

Extend the lock by its full time again, from now.

```php
public function renew(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | False when this request no longer holds it: it went stale and another request took it over. Stop the work if so |
| **Throws** | — |

<br>

### `is_held()`

Whether this request holds the lock.

```php
public function is_held(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
