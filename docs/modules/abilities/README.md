<!--
    Generated from src/Modules/Abilities/Abilities.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Abilities

Discovers `resources/abilities/` &nbsp;·&nbsp; Each file returns [`Ability`](ability.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`validation`](../validation/)

Publishes what your plugin can do, for the REST API and for AI agents.

A file in `resources/abilities/` returns an `Ability`. Its filename is the name it registers under: `create-order.php` becomes `{plugin-slug}/create-order`.

Each ability carries a description and JSON Schemas for its input and output. A program that has never seen your code can call it from them.

WordPress gives every ability that is shown in REST an endpoint at `wp-json/wp-abilities/v1/abilities/{ability}/run`. An MCP adapter installed on the site turns the same registration into a tool for an AI agent. You write no protocol code.

Requires WordPress 7.1 or newer.

> [!IMPORTANT]
> **No adapter ships with WordPress, and your ability does not need one.** WordPress serves the REST half itself, so you can test against REST today. An adapter is a separate plugin, and it picks up the same registration when a site installs it.

Three commands check the REST half end to end:

```bash
# Every ability registered on this site, yours among them.
wp eval 'echo wp_json_encode( array_keys( wp_get_abilities() ) );'

# And the endpoint, as a client sees it.
curl -s "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities"

# Running one. The arguments go under a single `input`, never at the top level.
curl -s "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities/acme-plugin/list-orders/run?input[status]=open"
```

- An ability missing from the first output is not registered.
- An ability missing from the second is registered but not shown in REST (see `Ability::is_shown_in_rest()`, which follows `is_public()`).
- The third is a `GET` because that ability reads. `Effect` decides the method, and whether `input` travels in the query string or the JSON body.

One operation, described once, is reachable from these callers:

- a REST client
- an AI agent
- a WP-CLI command
- your own PHP, through `run()`

[Adding it](#adding-it) &nbsp;·&nbsp; [An ability](#an-ability) &nbsp;·&nbsp; [Calling one from your own code](#calling-one-from-your-own-code) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing an Ability](#writing-an-ability) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add abilities
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `Abilities` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Abilities::class,
    ),
);
```

## An ability

A typed property with a [`#[Property]`](../validation/property.md) is both the input schema and the value. You describe it once, WordPress checks it, and the module binds it before your code runs. The property states the type and whether the input is required: a property with no default must be supplied.

```php
// resources/abilities/publish-post.php
return new class extends Ability {

    public function label(): string {
        return __( 'Publish a draft', 'acme-plugin' );
    }

    public function description(): string {
        return __( 'Publishes a draft post immediately. Already-published posts are left alone.', 'acme-plugin' );
    }

    public function effect(): Effect {
        return Effect::Update;
    }

    public function is_public(): bool {
        return true;
    }

    #[Property( 'The draft to publish.' )]
    public int $id;

    public function permission_check( mixed $input ): bool {
        return current_user_can( 'publish_post', $this->id );
    }

    public function handle( mixed $input ): mixed {
        return array( 'published' => (bool) wp_publish_post( $this->id ) );
    }
};
```

## Calling one from your own code

```php
$abilities = $this->with( Abilities::class );

$result = $abilities->run( 'publish-post', array( 'id' => 42 ) );

if ( is_wp_error( $result ) ) {
    // Invalid input, no permission, or the ability said no.
}
```

## Changing the defaults

Filing abilities under your own categories

```php
// bootstrap.php
return array(
    'init' => array(
        Abilities::class => static function ( Abilities $abilities ): void {
            $abilities->add_categories(
                array(
                    'acme-billing' => array(
                        'label'       => __( 'Acme billing', 'acme-plugin' ),
                        'description' => __( 'Invoices, refunds and payment methods.', 'acme-plugin' ),
                    ),
                )
            );
        },
    ),
);
```

The callback runs on that hook, right before the module registers anything. That makes the `__()` calls safe. A call that ran at plugin load would report `_load_textdomain_just_in_time` on every request.

## Writing an Ability

A file in `resources/abilities/` returns an [`Ability`](ability.md) instance, which [`wp zt make ability <name>`](../../commands/make-ability.md) generates.

## Related classes

Shipped with this module, and written against directly:

- [`Effect`](effect.md) — enum, what running an ability does to the site

## Constants

### `ABILITIES_ROOT`

```php
const ABILITIES_ROOT = 'resources/abilities';
```

Where abilities are discovered, relative to the plugin root.

## Methods

### `add_categories( $categories )`

Declare ability categories of your own.

```php
public function add_categories( array $categories ): void
```

|  | Details |
|---|---|
| **Parameters** | `$categories` — Labels or configuration, keyed by slug |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When an entry is an array without a label |

WordPress refuses to register an ability whose category does not exist. The toolkit already registers a category named after your plugin and uses it by default. Declare your own to split a larger plugin into groups, or to share a category with another plugin of yours.

Key the array by slug. A string is the label. An array carries a description beside the label:

```php
// bootstrap.php
return array(
    'init' => array(
        Abilities::class => static function ( Abilities $abilities ): void {
            $abilities->add_categories(
                array(
                    'acme-billing' => __( 'Acme billing', 'acme-plugin' ),
                    'acme-reports' => array(
                        'label'       => __( 'Acme reports', 'acme-plugin' ),
                        'description' => __( 'Reads sales figures. Changes nothing.', 'acme-plugin' ),
                    ),
                )
            );
        },
    ),
);

// resources/abilities/refund-order.php
public function category(): string {
    return 'acme-billing';
}
```

A client that lists categories shows the description, so write one.

- The module registers a slug exactly as given, with no plugin prefix, like WordPress's own `site` and `user`.
- An ability's `category()` must return the slug verbatim.
- Choose slugs distinctive enough not to collide. A category already registered by WordPress or another plugin stays as it is.

**Call this method from the entry's callback, as the example does.** The callback runs on the boot hook, where `__()` is correct. Calling it at plugin load would report `_load_textdomain_just_in_time` on every request.

<br>

### `get_discovered_abilities()`

Every discovered ability, keyed by its local name.

```php
public function get_discovered_abilities(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by local name |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

<br>

### `get_ability_name( $name )`

The full name an ability file registers under.

```php
public function get_ability_name( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The ability's local name, its filename without `.php` |
| **Return** | `string` |
| **Throws** | — |

The name is your plugin slug and the filename, joined with `/`. The module reads both as written: `create-order.php` in a plugin slugged `acme-plugin` registers as `acme-plugin/create-order`.

WordPress accepts only lowercase letters, digits and dashes in either half. At discovery the module refuses a file whose name has any other character (see `DiscoveryException::unregistrable_ability_name()`).

<br>

### `get_name_of( $ability )`

The full name of an ability, from the file it was discovered in.

```php
public function get_name_of( Ability $ability ): string
```

|  | Details |
|---|---|
| **Parameters** | `$ability` — The instance to look up |
| **Return** | `string` |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

<br>

### `get_category_slug()`

The slug of the category registered for this plugin.

```php
public function get_category_slug(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your plugin slug, in the form WordPress accepts. `Ability::category()` returns it unless the ability returns another category. The module registers it only if at least one ability uses it.

<br>

### `run( $name, $input )`

Run one of this plugin's abilities.

```php
public function run( string $name, mixed $input = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The ability's local name<br>`$input` — Input matching the ability's schema |
| **Return** | The ability's result, or a `WP_Error` |
| **Throws** | `InvalidArgumentException` — When this plugin has no such ability |

Pass the local name, which is the filename. The method adds your namespace, so `run( 'publish-post', … )` calls `{plugin-slug}/publish-post`. The call goes through the same steps as an outside caller:

- WordPress checks the input against the schema.
- `Ability::permission_check()` runs.
- WordPress checks the result on the way out.

Returns what the ability returned, or a `WP_Error` if any step fails.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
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

- [`Ability`](ability.md) — what a file in `resources/abilities/` returns
- [`path`](../path/) — copied in alongside this one
- [`validation`](../validation/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add abilities`](../../commands/add.md) — the command that copies it
