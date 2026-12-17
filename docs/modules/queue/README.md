<!--
    Generated from src/Modules/Queue/Queue.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Queue

Discovers `resources/jobs/` &nbsp;·&nbsp; Each file returns [`Job`](job.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`db`](../db/), [`cli`](../cli/), [`migrations`](../migrations/)

Runs work outside the request that asked for it: a durable job queue backed by a table of its own.

A jobs directory contains PHP files, one per kind of work. Each file returns a `Job` instance, the handler, discovered by filename.

The work is a row. `dispatch()` writes the job's name and a payload to the queue table and returns at once. A later process picks up the row and calls `handle()` with that payload.

```php
// Inside a module, a form handler, a REST route or a webhook.
$this->with( Queue::class )->dispatch( 'send-receipt', array( 'order_id' => 42 ) );
```

> [!IMPORTANT]
> **Nothing in this module runs by itself.** Booting the module only registers the `wp acme-plugin queue` commands, where `acme-plugin` is your plugin slug. Call `process()` from a schedule or a real crontab.

## Draining the queue

`process()` runs the pending jobs. It stops when none are left, or when a budget runs out:

- `set_batch_size()` limits the number of jobs.
- `set_time_limit()` limits the seconds.
- `set_memory_limit_fraction()` limits the memory.

It returns what it did, so a caller can tell "nothing left" from "ran out of time".

The usual trigger is a [`Schedule`](../cron/schedule.md). This file drains the queue every hour. For a shorter interval, register one with `Cron::add_custom_interval()`:

```php
// resources/schedules/drain-queue.php
use Acme\Plugin\Core\Modules\Cron\Schedule;
use Acme\Plugin\Core\Modules\Queue\Queue;

return new class() extends Schedule {

    public function recurrence(): string {
        return 'hourly';
    }

    public function run(): void {
        $this->with( Queue::class )->process();
    }
};
```

The alternatives:

- **A real crontab** running `wp acme-plugin queue work`. WP-Cron runs only when someone visits the site, so on a quiet site a schedule fires late.
- **Your own code**, right after dispatching, when the work is short.

Two workers running at once need no lock. Overlapping runs divide the queue instead of duplicating it.

## Named queues

Every job belongs to a queue, named by `Job::queue()` and defaulting to `default`. A queue is a name on the row, so you can drain each name on its own schedule:

- `process( 'mail' )` drains one queue.
- `process()` drains every queue together.

## Failure

A row has one of three statuses: `pending` (waiting), `reserved` (a worker has it) and `failed` (out of attempts).

`handle()` returns `true` when the work is done. `false`, a `WP_Error` or a thrown exception asks for a retry. `get_error_for()` turns all three into one `WP_Error`.

After a failed attempt:

- The row goes back to `pending` at once. The next drain runs it once `Job::get_retry_delay()` has passed.
- When `Job::get_max_attempts()` is reached, the row is marked `failed` and the error message is recorded.
- Then `Job::failed()` is called.
- Nothing deletes a failed row automatically. `wp acme-plugin queue list --status=failed` shows it, `wp acme-plugin queue retry` puts it back, and `purge()` deletes it.

**The attempt count goes up when a worker starts the job.** A job that crashes PHP still runs out of attempts instead of looping forever. `release_stale_reservations()` reclaims its `reserved` row.

## The table

The queue uses one table, `{$wpdb->prefix}{plugin_prefix}_queue`. The migration that `wp zt add queue` writes creates it.

Run `wp acme-plugin migrations run` before dispatching anything. Until then, every call that touches the table throws `MissingQueueTableException`, which names the command to run.

Payloads are stored as JSON, so only scalars and arrays work. Put an order id in the payload, not an order object, because the code may change before the job runs. Load the object in `handle()`.

[Adding it](#adding-it) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Job](#writing-a-job) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add queue
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Queue` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Queue::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## Changing the defaults

Four settings tune a run. All are optional, and the defaults suit a five-minute schedule on ordinary hosting:

- `set_batch_size()`: 50 jobs.
- `set_time_limit()`: 20 seconds.
- `set_memory_limit_fraction()`: 0.9.
- `set_stale_reservation_timeout()`: five minutes.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Queue::class => static function ( Queue $queue ): void {
            $queue->set_batch_size( 50 );
            $queue->set_time_limit( 20 );
        },
    ),
);
```

## Writing a Job

A file in `resources/jobs/` returns a [`Job`](job.md) instance, which [`wp zt make job <name>`](../../commands/make-job.md) generates.

## Constants

### `JOBS_ROOT`

```php
const JOBS_ROOT = 'resources/jobs';
```

The plugin-relative directory of job files.

### `TABLE_NAME`

```php
const TABLE_NAME = 'queue';
```

The local name of this module's table, as `DB::get_table()` takes it.

### `DEFAULT_QUEUE`

```php
const DEFAULT_QUEUE = 'default';
```

The queue a job belongs to when `Job::queue()` says nothing.

### `STATUS_PENDING`

```php
const STATUS_PENDING = 'pending';
```

Waiting to be claimed, once `available_at` has passed.

### `STATUS_RESERVED`

```php
const STATUS_RESERVED = 'reserved';
```

Claimed by a worker that has not yet finished with it.

### `STATUS_FAILED`

```php
const STATUS_FAILED = 'failed';
```

Out of attempts. Nothing will run it again until you retry it.

### `ERROR_EXCEPTION`

```php
const ERROR_EXCEPTION = 'job_exception';
```

The `WP_Error` code for a job that threw rather than returning.

### `ERROR_FAILED`

```php
const ERROR_FAILED = 'job_failed';
```

The `WP_Error` code for a job that returned a bare `false`.

### `ERROR_INTERRUPTED`

```php
const ERROR_INTERRUPTED = 'job_interrupted';
```

The `WP_Error` code for a job whose worker died mid-run.

## Methods

### `set_batch_size( $jobs )`

Set how many jobs one `process()` call runs before stopping.

```php
public function set_batch_size( int $jobs ): void
```

|  | Details |
|---|---|
| **Parameters** | `$jobs` — Jobs per run; 0 for no limit |
| **Return** | — |
| **Throws** | — |

The batch makes a run end at a predictable point, so one run cannot go on forever. Pass 0 to drain until the queue is empty or another budget stops it. The default is 50.

<br>

### `set_time_limit( $seconds )`

Set how long one `process()` call may spend before stopping.

```php
public function set_time_limit( int $seconds ): void
```

|  | Details |
|---|---|
| **Parameters** | `$seconds` — Seconds per run; 0 for no limit |
| **Return** | — |
| **Throws** | — |

- The check runs between jobs, never during one, because there is no safe point to interrupt a job.
- The default is 20 seconds, well under a typical PHP time limit.
- On the web, the limit is never more than 80% of PHP's `max_execution_time`. In WP-CLI your value applies as set.

<br>

### `set_memory_limit_fraction( $fraction )`

Set the share of PHP's memory limit a run may reach before stopping.

```php
public function set_memory_limit_fraction( float $fraction ): void
```

|  | Details |
|---|---|
| **Parameters** | `$fraction` — Between 0 and 1; 0.9 unless you change it |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the fraction is not between 0 and 1 |

The check runs between jobs. A worker that exhausts memory is killed mid-job:

- the kill costs an attempt;
- it leaves a reserved row for `release_stale_reservations()` to clean up.

Stopping short is cheaper.

<br>

### `set_stale_reservation_timeout( $seconds )`

Set how long a claimed job is trusted to still be running.

```php
public function set_stale_reservation_timeout( int $seconds ): void
```

|  | Details |
|---|---|
| **Parameters** | `$seconds` — Seconds; five minutes unless you change it |
| **Return** | — |
| **Throws** | — |

A worker that dies uncaught leaves its row `reserved` forever. After this long, `release_stale_reservations()` takes the row back.

Make it longer than your slowest job. Reclaiming a job that is still running lets a second worker run it at the same time.

<br>

### `dispatch( $job, $payload, $delay )`

Put a job on its queue, to run the next time that queue is drained.

```php
public function dispatch( string $job, array $payload = array(), int $delay = 0 ): int
```

|  | Details |
|---|---|
| **Parameters** | `$job` — The job file's name without `.php`<br>`$payload` — What `handle()` is given. Must be JSON-encodable<br>`$delay` — Seconds to wait before it may run |
| **Return** | The queued row's id |
| **Throws** | `InvalidArgumentException` — When no job file matches, or the payload will not encode<br>`MissingQueueTableException` — When the queue table does not exist<br>`DiscoveryException` — When the job file returns something other than a Job<br>`RuntimeException` — When the row could not be inserted |

The name is the job file's name without `.php`: `resources/jobs/send-receipt.php` is `send-receipt`. The method resolves it at once, so a typo fails at the call that made it. It returns the new row's id, which `cancel()` takes.

<br>

### `dispatch_at( $job, $payload, $timestamp )`

Put a job on its queue, to run no earlier than a given moment.

```php
public function dispatch_at( string $job, array $payload, int $timestamp ): int
```

|  | Details |
|---|---|
| **Parameters** | `$job` — The job file's name without `.php`<br>`$payload` — What `handle()` is given. Must be JSON-encodable<br>`$timestamp` — Unix timestamp before which it will not run |
| **Return** | The queued row's id |
| **Throws** | `InvalidArgumentException` — When no job file matches, or the payload will not encode<br>`MissingQueueTableException` — When the queue table does not exist<br>`DiscoveryException` — When the job file returns something other than a Job<br>`RuntimeException` — When the row could not be inserted |

It works like `dispatch()` with a delay, for when you have the time and not the interval. A timestamp already past means "as soon as the queue is next drained", because nothing here runs a job itself.

<br>

### `process( $queue )`

Claim and run queued jobs until the queue is empty or a budget runs out.

```php
public function process( ?string $queue = null ): array
```

|  | Details |
|---|---|
| **Parameters** | `$queue` — The queue to drain, or null for every queue |
| **Return** | Counts of `processed`, `retried`, `failed` and `released` rows, and `stopped`, the reason the run ended |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist<br>`DiscoveryException` — When a job file returns something other than a Job |

Pass a queue name to drain only that queue, or nothing to drain every queue. The method reclaims abandoned reservations first, so a worker that died needs one call to `process()` to recover.

A `handle()` that throws is caught, retried or failed, and the run continues. It throws only for a queue problem, such as a missing table or a job file returning the wrong type.

The result counts attempts, not rows:

- `processed` counts jobs that finished;
- `retried` counts jobs put back, and counts them again when they next run;
- `failed` counts terminal failures only.

The `stopped` key says why the run ended: `empty` (nothing left to claim), `batch`, `time` or `memory`. Any value but `empty` means more work is waiting.

<br>

### `release_stale_reservations( $queue )`

Take back every job claimed by a worker that never finished with it.

```php
public function release_stale_reservations( ?string $queue = null ): int
```

|  | Details |
|---|---|
| **Parameters** | `$queue` — The queue to reclaim within, or null for every queue |
| **Return** | How many reservations were taken back |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist<br>`DiscoveryException` — When a job file returns something other than a Job |

`process()` calls this before it claims anything. It is public so you can put back a row stuck `reserved` without waiting for the next drain.

A reclaimed job goes back to `pending`. Its attempt was already counted, so a job that kills the process every time reaches `failed` after `Job::get_max_attempts()`.

<br>

### `cancel( $id )`

Remove a queued job that has not been claimed yet.

```php
public function cancel( int $id ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$id` — The row id `dispatch()` returned |
| **Return** | True when a pending row was found and deleted |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist |

Only a `pending` row can be cancelled. A claimed row is already running, and deleting it from under its worker would not stop it.

<br>

### `retry( $id, $queue )`

Put failed jobs back on their queue.

```php
public function retry( ?int $id = null, ?string $queue = null ): int
```

|  | Details |
|---|---|
| **Parameters** | `$id` — One row to retry, or null for every failure<br>`$queue` — Restrict to one queue. Ignored when $id is given |
| **Return** | How many rows went back to pending |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist |

Their attempt count is reset, so a retried job gets the same number of attempts it started with. Pass an id to retry one, a queue to retry that queue's failures, or neither to retry all of them.

<br>

### `purge( $status, $queue )`

Delete every row with a given status.

```php
public function purge( string $status, ?string $queue = null ): int
```

|  | Details |
|---|---|
| **Parameters** | `$status` — One of the `STATUS_*` constants<br>`$queue` — Restrict to one queue, or null for every queue |
| **Return** | How many rows were deleted |
| **Throws** | `InvalidArgumentException` — When the status is not one this module uses<br>`MissingQueueTableException` — When the queue table does not exist |

You must pass a status, so you cannot wipe the table by accident. Use it to clear failures you have dealt with, or pending work that a release made meaningless. `reserved` is accepted too, but those rows may be running, so avoid it.

<br>

### `get_counts( $queue )`

How many rows a queue holds, by status.

```php
public function get_counts( ?string $queue = null ): array
```

|  | Details |
|---|---|
| **Parameters** | `$queue` — Restrict to one queue, or null for every queue |
| **Return** | Status => row count |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist |

The return holds every status this module uses, zeroes included. A caller never has to check a key before reading it.

<br>

### `get_rows( $status, $queue, $limit )`

Read queued rows, newest first.

```php
public function get_rows( ?string $status = null, ?string $queue = null, int $limit = 100 ): array
```

|  | Details |
|---|---|
| **Parameters** | `$status` — Restrict to one status, or null for every status<br>`$queue` — Restrict to one queue, or null for every queue<br>`$limit` — How many rows at most |
| **Return** | `array` |
| **Throws** | `InvalidArgumentException` — When the status is not one this module uses<br>`MissingQueueTableException` — When the queue table does not exist |

The payload comes back decoded. The method only reads and runs no job. For example, an admin screen or a Site Health check can call it.

<br>

### `get_queues()`

Every queue name the discovered jobs put work on.

```php
public function get_queues(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Queue names, in alphabetical order |
| **Throws** | `DiscoveryException` — When a job file returns something other than a Job |

Read from the job files and not from the table, so a queue that is currently empty is still listed. A schedule can pass these names to `process()`.

<br>

### `get_orphaned_jobs()`

Return every job name with work waiting that nothing on disk can run.

```php
public function get_orphaned_jobs(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Job name => rows waiting, most first |
| **Throws** | `MissingQueueTableException` — When the queue table does not exist<br>`DiscoveryException` — When a job file returns something other than a Job |

A job's identity is its filename. Deleting or renaming a job file abandons every row dispatched under the old name. A worker claims only work it has a handler for, so those rows wait, and this method reports them.

A job switched off with `is_enabled()` is reported too. The method only reports: restore the file, or `purge()` the rows.

<br>

### `get_discovered_jobs()`

Every job file, wired and ready to run, keyed by its local name.

```php
public function get_discovered_jobs(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by local job name |
| **Throws** | `DiscoveryException` — When a job file returns something other than a Job |

A job whose `is_enabled()` returns false is not here, which is what keeps its rows unclaimed.

<br>

### `get_name_of( $job )`

This job's name, from the file it was discovered in.

```php
public function get_name_of( Job $job ): string
```

|  | Details |
|---|---|
| **Parameters** | `$job` — The instance to look up |
| **Return** | The local job name `dispatch()` takes |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module<br>`DiscoveryException` — When a job file returns something other than a Job |

<br>

### `get_table()`

Return the full table name, and throw when the table does not exist.

```php
public function get_table(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The full `{$wpdb->prefix}{plugin_prefix}_queue` table name |
| **Throws** | `MissingQueueTableException` — When the table does not exist |

<br>

### `get_error_for( $failure )`

Return one `WP_Error` for however a job reported failure.

```php
public static function get_error_for( \Throwable|\WP_Error|bool $failure ): \WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$failure` — What the job threw or returned. Only `false` ever reaches here |
| **Return** | `\WP_Error` |
| **Throws** | — |

A thrown exception, a returned `WP_Error` and a bare `false` all mean: try again. This method turns them into one type before anything acts on them.

The result is the same for all three:

- `Job::failed()` branches on a code;
- `last_error` is filled the same way.

A thrown exception keeps everything. It goes under the `exception` key of the error's data, so the stack trace is still there.

<br>

### `get_statuses()`

Every status a queued row can hold.

```php
public static function get_statuses(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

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

## See also

- [`Job`](job.md) — what a file in `resources/jobs/` returns
- [`path`](../path/) — copied in alongside this one
- [`db`](../db/) — copied in alongside this one
- [`cli`](../cli/) — copied in alongside this one
- [`migrations`](../migrations/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add queue`](../../commands/add.md) — the command that copies it
