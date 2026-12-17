<!--
    Generated from src/Modules/Queue/Job.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Job

[A job, and dispatching it](#a-job-and-dispatching-it) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for a file-based background job.

A job file returns a subclass instance. That instance is the handler for one kind of work, discovered by filename.

Each piece of work is queued separately. `Queue::dispatch( 'send-receipt', array( 'order_id' => 42 ) )` writes a row. Whatever drains the queue later calls `handle()` with that payload.

A file at `resources/jobs/send-receipt.php` is not a receipt waiting to be sent. It is the code that sends one receipt:

- It runs for every row, and again for each retry of a row.
- Keep it stateless: a property set in `handle()` is visible to the next job in the same batch.

`wp zt make job <name>` generates a starting point.

## A job, and dispatching it

```php
// resources/jobs/send-receipt.php
return new class() extends Job {

    public function queue(): string {
        return 'mail';
    }

    public function handle( array $payload ): bool|WP_Error {
        $order = get_post( $payload['order_id'] );

        // Anything but true asks to be retried, and says why.
        if ( ! $order instanceof WP_Post ) {
            return new WP_Error( 'order_gone', 'Order ' . $payload['order_id'] . ' is gone.' );
        }

        return wp_mail( get_post_meta( $order->ID, 'email', true ), 'Your receipt', '...' );
    }
};

// Anywhere at all. The request returns without waiting for the mail.
$this->with( Queue::class )->dispatch( 'send-receipt', array( 'order_id' => $order->ID ) );
```

## Generated starting point

[`wp zt make job <name>`](../../commands/make-job.md) writes this file:

```php
<?php
/**
 * example background job.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Queue\Job;

return new class() extends Job {

	// This file is the handler, not the work. Its name, example, is what
	// dispatch() takes, and one instance runs every job queued under that name:
	//
	//     $this->with( Queue::class )->dispatch( 'example', array( 'id' => 42 ) );
	//
	// Keep the instance stateless. A property set during one job is still set for
	// the next job in the same batch.

	// The queue that holds this job's work. A queue is a label that you drain
	// separately. Use another name when this work needs a different interval,
	// because everything on one queue waits its turn.
	public function queue(): string {
		return 'default';
	}

	// How many times a job may run before it is given up. 3 is one attempt and
	// two retries, and 1 never retries. The attempt is counted when the job is
	// claimed. Work that kills the PHP process therefore still runs out.
	public function get_max_attempts(): int {
		return 3;
	}

	// How long to wait before the next attempt. The default doubles the wait each
	// time, so a job does not keep calling a service that is down. Return 0 to
	// retry at the next drain.
	public function get_retry_delay( int $attempt ): int {
		return \MINUTE_IN_SECONDS * ( 2 ** \max( 0, $attempt - 1 ) );
	}

	// The work. $payload is what dispatch() was given, decoded from JSON. It holds
	// scalars and arrays, never objects, so load what you need from the ids.
	//
	// Return true when the work is done. Return false or a WP_Error to put the job
	// back on the queue until the attempts run out.
	//
	// Prefer a WP_Error, because `queue list` shows its message. Many WordPress
	// functions already return one:
	//
	//     $response = \wp_remote_post( $url, $args );
	//
	//     if ( \is_wp_error( $response ) ) {
	//         return $response;
	//     }
	//
	// A thrown exception means the same as a WP_Error. The queue catches it, so
	// one failed job never stops the batch.
	//
	// A retry runs the whole method again. Make the method safe to repeat, or
	// check before you act.
	public function handle( array $payload ): bool|\WP_Error {
		throw new \LogicException( 'example: handle() is not written yet.' );
	}

	// Called once, after the last attempt fails and the row is marked `failed`.
	// The row is already written, so there is no row to clean up. For example,
	// notify someone or mark the order.
	//
	// $error is a WP_Error however the job reported the failure. Branch on
	// $error->get_error_code().
	//
	// public function failed( array $payload, \WP_Error $error ): void {
	// }
};
```

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

### `handle( $payload )`

Do the work, and return whether it worked.

```php
abstract public function handle( array $payload ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$payload` — What `dispatch()` was given |
| **Return** | True when the work is done; false or a WP_Error to be retried |
| **Throws** | — |

The payload is what was passed to `dispatch()`, decoded from the JSON it was stored as. It holds scalars and arrays, and never the objects you put in an argument list. Load what you need from the ids in it.

**`true` is the only return value that means done.** Return `false` or a `WP_Error` and the job is retried. Prefer a `WP_Error`:

- `queue list` shows its message;
- `failed()` can branch on its code;
- a function such as `wp_remote_post()` returns one on failure, so you can return it unchanged.

Return `true` on success. `wp_insert_post()` succeeds with an id, and `handle()` returns `bool|WP_Error`, so an id is a `TypeError` and the job runs again. Check with `is_wp_error()` and return `true`, as the generated job does.

**Throwing means the same thing.** The exception is caught and becomes a `WP_Error` coded `Queue::ERROR_EXCEPTION`, with the original exception in its error data. Use whichever the code in front of you produces.

Either way:

- the attempt is counted;
- the job goes back on the queue after `get_retry_delay()`;
- when `get_max_attempts()` is spent, the row is marked `failed` and `failed()` is called;
- one bad job never stops the rest of the batch.

A retry re-runs the whole method, so a job that half-succeeded runs its first half again. Make the job safe to repeat, or check before acting.

## Methods you can use

### `queue()`

The queue this job's work goes on.

```php
public function queue(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

A queue is a label that is drained independently. Each queue can have its own drain interval, for example receipts every five minutes and a nightly report rebuild.

Work sharing a queue is drained in dispatch order. Slow work holds up the work behind it.

<br>

### `get_max_attempts()`

How many times this job may run before it is given up on.

```php
public function get_max_attempts(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `int` |
| **Throws** | — |

Counting starts at the first run, so `3` means one attempt and two retries. `1` never retries.

The attempt is counted when the job is claimed, so a job that kills its worker still reaches its limit.

<br>

### `get_retry_delay( $attempt )`

How long to wait before the next attempt.

```php
public function get_retry_delay( int $attempt ): int
```

|  | Details |
|---|---|
| **Parameters** | `$attempt` — How many attempts have been made, including the one that just failed |
| **Return** | Seconds to wait |
| **Throws** | — |

The default doubles each time: one minute, two, four. A job that fails because another service is down then stops calling it so often. Return 0 to retry at the next drain.

<br>

### `failed( $payload, $error )`

React to this job being given up on.

```php
public function failed( array $payload, \WP_Error $error ): void
```

|  | Details |
|---|---|
| **Parameters** | `$payload` — What `dispatch()` was given<br>`$error` — The last failure |
| **Return** | — |
| **Throws** | — |

Called once, after the last attempt has failed and the row is marked `failed`. The record is already written. For example, notify an admin, mark the order, or put a notice where a person will see it.

A throw here is caught and logged, and the row stays as it is.

The error is always a `WP_Error`, whichever way the job reported failure:

- A thrown exception gives code `Queue::ERROR_EXCEPTION`, with the original under the `exception` key of the error data.
- A bare `false` gives code `Queue::ERROR_FAILED`.
- A returned `WP_Error` is passed on unchanged, code included.

<br>

### `get_name()`

This job's name, as `dispatch()` takes it.

```php
final public function get_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your filename without `.php`: `resources/jobs/send-receipt.php` is `send-receipt`. Unlike most registered names, it has no plugin slug, because the queue table already belongs to your plugin.

<br>

### `get_plugin()`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

<br>

### `is_enabled()`

*Inherited from [`WithEnablement`](../../kernel/with-enablement.md).*

Returns whether this file registers.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
