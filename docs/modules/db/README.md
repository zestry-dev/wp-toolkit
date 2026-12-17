<!--
    Generated from src/Modules/DB.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# DB

Names a plugin's own database tables, and WordPress's.

A custom table is named `{$wpdb->prefix}{plugin_prefix}_{name}`:

- Two prefixes keep it from colliding with another plugin's table: `$wpdb->prefix` (usually `wp_`) and the plugin prefix.
- The plugin prefix defaults to the plugin slug with each hyphen turned into an underscore. A prefix you set yourself may not contain a hyphen. `set_table_prefix()` changes it.
- `get_table()` builds the whole name. Nothing else in a plugin should build it by hand.

`Migrations` uses this module to create tables. Every other module, route, block or command uses it to find them afterwards.

[Adding it](#adding-it) &nbsp;·&nbsp; [Naming a table](#naming-a-table) &nbsp;·&nbsp; [Reading and writing rows](#reading-and-writing-rows) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add db
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `DB` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( DB::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    DB::class,
);
```

## Naming a table

```php
// Inside any module, command or page.
$db = $this->with( DB::class );

$db->get_table( 'submissions' );   // wp_acme_plugin_submissions
$db->get_core_table( 'users' );    // wp_users
```

## Reading and writing rows

`$wpdb` does the querying, and this module names the table. Assign `get_wpdb()` to a variable named `$wpdb`, so coding-standards checks recognize it.

Use `%i` for the table name and `%s` for values. `%i` needs WordPress 6.2+. Never interpolate the table into the query.

```php
$wpdb = $this->with( DB::class )->get_wpdb();

$wpdb->get_results(
    $wpdb->prepare(
        'SELECT * FROM %i WHERE status = %s',
        $this->with( DB::class )->get_table( 'submissions' ),
        'unread'
    )
);

$wpdb->insert( $this->with( DB::class )->get_table( 'submissions' ), array( 'status' => 'unread' ), array( '%s' ) );
```

This class has no `query()`, `insert()` or `get_results()`: only naming needs help. `'posts'` alone does not say whether you mean your table or WordPress's. `get_table()` and `get_core_table()` answer that.

## Changing the defaults

Set the prefix before the first migration runs. Changing it later renames nothing, so the existing tables stay under the old name and your plugin stops finding them.

Configure it only to shorten the plugin prefix, which defaults to the plugin slug. MySQL caps a table name at 64 characters. A long slug can leave too little room for the table's own name.

Set a shorter prefix rather than renaming the plugin.

The callback runs before anything asks for a table name.

```php
// bootstrap.php
return array(
    DB::class => static function ( DB $db ): void {
        $db->set_table_prefix( 'mc' );   // wp_mc_submissions
    },
);
```

## Constants

### `MAX_IDENTIFIER_LENGTH`

```php
const MAX_IDENTIFIER_LENGTH = 64;
```

The longest identifier MySQL accepts, in characters.

## Methods

### `set_table_prefix( $prefix )`

Set the prefix this plugin's tables carry, in place of its slug.

```php
public function set_table_prefix( string $prefix ): void
```

|  | Details |
|---|---|
| **Parameters** | `$prefix` — The prefix, without a trailing underscore |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the prefix is empty or not a legal identifier fragment |

Call this from the module's `bootstrap.php` entry. It throws for a prefix that is not a legal SQL identifier fragment, hyphens included. Write the underscore.

Without this call, the prefix is the plugin slug with each hyphen turned into an underscore. You choose this prefix, so the module does not rewrite it.

<br>

### `get_table( $name )`

The full, plugin-namespaced name of a custom table.

```php
public function get_table( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local table name, e.g. 'submissions' |
| **Return** | The `{$wpdb->prefix}{plugin_prefix}_{name}` table name |
| **Throws** | `InvalidArgumentException` — When the name is empty, illegal, or too long for MySQL |

Each hyphen in the plugin slug becomes an underscore:

- A hyphen is common in a plugin slug (`contact-form-7`).
- It is not legal in an unquoted SQL identifier.
- `wp_contact-form-7_entries` fails to create, and WordPress's table-creation helper `dbDelta()` reports success anyway.

A prefix you set with `set_table_prefix()` is not rewritten: a hyphen in it throws.

<br>

### `get_core_table( $name )`

The name of one of WordPress's own tables.

```php
public function get_core_table( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The core table's own name, e.g. 'posts' or 'users' |
| **Return** | The table name for the current site |
| **Throws** | `InvalidArgumentException` — When WordPress declares no such table |

The name is read from `$wpdb`, not built from its prefix, because the two differ on multisite. `posts` is per site (`wp_2_posts`), while `users` and `usermeta` are shared by the network (`wp_users`, never `wp_2_users`). `$wpdb->prefix . 'users'` is correct on a single site and wrong on a network, with no error.

Only a name WordPress declares as a table is accepted. Any other name throws, including the name of a `$wpdb` property that is not a table.

<br>

### `table_exists( $name )`

Whether one of this plugin's tables exists.

```php
public function table_exists( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local table name, e.g. 'submissions' |
| **Return** | True when the table is present |
| **Throws** | `InvalidArgumentException` — When the name is empty, illegal, or too long for MySQL |

Use it to check that a migration created the table.

<br>

### `get_wpdb()`

Returns WordPress's `$wpdb`, so your code needs no `global` line.

```php
public function get_wpdb(): \wpdb
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | WordPress's database handle |
| **Throws** | — |

> [!CAUTION]
> **Assign the result to a variable named `$wpdb`.** Do not chain a call off it. The linter recognizes only that name, so a chained query with an interpolated value slips past `composer lint`.

```php
$wpdb = $this->with( DB::class )->get_wpdb();

$rows = $wpdb->get_results(
    $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s', $this->with( DB::class )->get_table( 'submissions' ), 'unread' )
);
```

<br>

### `get_charset_collate()`

The `DEFAULT CHARACTER SET ... COLLATE ...` clause for the current site.

```php
public function get_charset_collate(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

`dbDelta()` expects each `CREATE TABLE` statement to end with this clause. A new table then matches the site's configured charset and collation, not the server's default.

<br>

### `get_table_prefix()`

The plugin's own table-name prefix, normalized for SQL.

```php
public function get_table_prefix(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The configured prefix, or the slug, with a trailing underscore |
| **Throws** | — |

Build names this module does not cover, such as an index name, with the same prefix.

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

- [`Module`](../module.md) — what every module inherits
- [`wp zt add db`](../../commands/add.md) — the command that copies it
