<!--
    Generated from src/Kernel/Lock.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Lock

A lock that one request holds at a time, for work that must not run twice at once.

You get a lock through `Plugin::with_lock()`. It takes the lock, runs your callback and releases the lock. The callback receives the lock, so a long run can `renew()` it between steps:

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

A lock that outlives its time is taken over by the next request that asks. Choose a time longer than the work takes, or renew the lock as you go.

The lock is a row in the options table. One statement writes it, and the database refuses that statement when the row exists. Two requests that arrive together cannot both get the lock.

On multisite the lock is per site.

## Constants

### `MAX_OPTION_NAME_LENGTH`

```php
const MAX_OPTION_NAME_LENGTH = 191;
```

The longest option name the options table holds, in characters.

## Methods

### `renew()`

Extends the lock by its full time, counted from now.

```php
public function renew(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | False when this request no longer holds the lock, because it went stale and another request took it over. Stop the work then |
| **Throws** | — |

<br>

### `is_held()`

Returns whether this request holds the lock.

```php
public function is_held(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
