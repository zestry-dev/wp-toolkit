<!--
    Generated from src/Kernel/Lock.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Lock

A lock for work that must not run twice at once. One request holds it at a time.

You get a lock through `Plugin::with_lock()`, which takes a name, your callback and a lifetime in seconds. It takes the lock, runs your callback and releases the lock. The callback receives the lock, so a long run can `renew()` it between steps:

```php
$plugin->with_lock(
    'reindex',
    function ( Lock $lock ): void {
        foreach ( $batches as $batch ) {
            $this->index( $batch );

            // Another request took the lock. Stop.
            if ( ! $lock->renew() ) {
                return;
            }
        }
    },
    10 * MINUTE_IN_SECONDS // the lock's lifetime
);
```

A lock older than its lifetime counts as stale. The next request that asks takes it over. Choose a lifetime longer than the work takes, or renew the lock as you go.

The lock is a row in the options table, written by an `INSERT` that fails when the row exists. Two requests that arrive together cannot both get the lock.

On multisite the lock is per site, so two sites can run the same work at once.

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
| **Return** | False when another request took the lock over. Stop the work then |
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
