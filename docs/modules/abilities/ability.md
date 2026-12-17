<!--
    Generated from src/Modules/Abilities/Ability.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Ability

[An ability](#an-ability) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

One thing your plugin can do, described for another program to call.

A file in `resources/abilities/` returns one of these. Its filename is the name it registers under: `create-order.php` becomes `{plugin-slug}/create-order`.

WordPress puts every ability on a REST endpoint. An MCP adapter turns the same registration into a tool that an AI agent can call. It works from your `description()` and your schemas alone.

A `Route` is a URL that you document for developers. An ability is a contract that a program reads on its own.

- `description()` is the whole brief an agent gets, to decide whether to call the ability.
- `input_schema()` tells the agent what to send.

## An ability

```php
use Acme\Plugin\Core\Modules\Abilities\Ability;
use Acme\Plugin\Core\Modules\Abilities\Effect;
use Acme\Plugin\Core\Modules\Validation\Property;

return new class extends Ability {

    public function label(): string {
        return __( 'Cancel an order', 'acme-plugin' );
    }

    public function description(): string {
        return __(
            'Cancels an order that has not shipped yet and restocks its items. Refunds are not issued.',
            'acme-plugin'
        );
    }

    public function effect(): Effect {
        return Effect::Delete;
    }

    #[Property( 'The order to cancel.' )]
    public int $order_id;

    public function permission_check( mixed $input ): bool {
        return current_user_can( 'edit_shop_orders', $this->order_id );
    }

    public function handle( mixed $input ): mixed {
        return array( 'cancelled' => acme_cancel_order( $this->order_id ) );
    }
};
```

## Generated starting point

[`wp zt make ability <name>`](../../commands/make-ability.md) writes this file:

```php
<?php
/**
 * example ability.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Abilities\Ability;
use Acme\Plugin\Core\Modules\Abilities\Effect;
use Acme\Plugin\Core\Modules\Validation\Property;
// use Acme\Plugin\Core\Modules\Validation\Rules\OneOf;

return new class() extends Ability {

	// The ability's name is this file's name: {plugin-slug}/example.
	//
	// If you rename the file, it becomes a different ability. Saved agent tool
	// calls and your own run( '...' ) calls stop finding the old one.

	// Declare each input as a property. The type is the schema type, and a
	// property with no default is required. The value is bound before the
	// methods below run, so read $this->id, not $input['id'].
	//
	// A rule narrows a property. A rule such as OneOf states its limit in the
	// schema, so the caller can read the limit before calling:
	//
	// #[OneOf( 'date', 'title' )]
	// public string $order_by = 'date';
	//
	// An attribute cannot contain `__()`, because PHP allows only constant
	// expressions there. To translate a description, drop it from the attribute
	// and return it from input_schema(). That method adds to the declarations,
	// so the property keeps its type, rules and required state:
	//
	// #[Property]
	// public int $id;
	//
	// public function input_schema(): array {
	//     return array(
	//         'properties' => array(
	//             'id' => array( 'description' => \__( 'Which one to act on.', 'acme-plugin' ) ),
	//         ),
	//     );
	// }
	#[Property( 'Which one to act on.' )]
	public int $id;

	// A short name, shown wherever abilities are listed.
	public function label(): string {
		return \__( 'Example', 'acme-plugin' );
	}

	// The text an AI agent reads to decide whether to call this ability. Say
	// what it does and what it does not do. Add anything the label alone would
	// lead a reader to guess wrong.
	public function description(): string {
		return \__( 'Describe what this does, and what it deliberately does not.', 'acme-plugin' );
	}

	// What running this does to the site. WordPress turns it into the HTTP
	// method of the REST endpoint, and answers any other method with a 405.
	// Read is GET, Create and Update are POST, Delete is DELETE.
	public function effect(): Effect {
		return Effect::Read;
	}

	// Whether code outside your own PHP may call this. True puts the ability on
	// the REST API and offers it to an MCP adapter. False keeps it for
	// run() calls from your own code.
	//
	// Return true only when permission_check() below is right for a stranger.
	// WordPress's run endpoint has no authentication of its own. That check is
	// all that stands between an anonymous request and handle().
	public function is_public(): bool {
		return false;
	}

	// The shape of what handle() returns. WordPress checks the result against
	// it, and a result that does not match is an error.
	public function output_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'ok' => array(
					'type'        => 'boolean',
					'description' => \__( 'Whether it worked.', 'acme-plugin' ),
				),
			),
		);
	}

	// The gate. It runs on every way in (REST, MCP and your own PHP) and
	// returns only a bool: WordPress replaces a refusal with its own message.
	//
	// Ask about the item being acted on, not only the kind. 'edit_posts' lets
	// any author edit any post by changing the id.
	//
	// $this->id is already bound here. If the item is not a post, check that it
	// belongs to the current user.
	public function permission_check( mixed $input ): bool {
		return \current_user_can( 'edit_post', $this->id );
	}

	// Runs after the input is checked and permission_check() passes. Return a
	// WP_Error for a failure the caller should see. The caller reads its message.
	public function handle( mixed $input ): mixed {
		throw new \LogicException( 'example: handle() is not written yet.' );
	}

	// Reach any declared module with `$this->with( Options::class )`.

	// File this ability under a category other than your plugin's own: a
	// WordPress one ('site', 'user'), or one you declared with
	// $abilities->add_categories() in bootstrap.php.
	//
	// public function category(): string {
	//     return 'site';
	// }
};
```

## You must implement

These 5 methods are abstract: a subclass that does not declare all of them will not load.

### `label()`

A short, translated name for this ability.

```php
abstract public function label(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

WordPress shows it wherever abilities are listed. Use a few words.

<br>

### `description()`

What this ability does, in prose.

```php
abstract public function description(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

An agent reads only this text to decide whether to call your ability. Write an instruction to a capable stranger:

- What the ability does.
- What it does not do.
- Anything that would surprise someone who guessed from the label.

Example: "Cancels an order that has not shipped yet and restocks its items. Refunds are not issued."

<br>

### `effect()`

What running this does to the site.

```php
abstract public function effect(): Effect
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Effect` |
| **Throws** | — |

You must state it. WordPress turns it into the HTTP method that the REST endpoint demands, and answers every other method with `405`.

WordPress reads an unstated effect as "no", not "unknown". That would make a read-only ability accept `POST` only. See `Effect`.

<br>

### `permission_check( $input )`

Whether the current user may run this.

```php
abstract public function permission_check( mixed $input ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$input` — The validated input, in the shape input_schema() describes |
| **Return** | `bool` |
| **Throws** | — |

Runs before `handle()`, on every way into the ability: REST, MCP and your own PHP. Put the capability check here, not in `handle()`.

Declared properties are already bound, so the check can name the thing being acted on: `current_user_can( 'edit_post', $this->id )`. They are checked against their schema, cast, and cleaned by each rule's `sanitize()`.

No rule's `check()` has run yet. The rules run after this method allows the call, so a refused caller never learns what they would have said.

Unlike `RestRoute::permission_check()`, this method returns a plain `bool`, so it cannot return a `WP_Error`. WordPress replaces a `false` with its own message before the caller sees it. A check cannot leak why it refused someone.

<br>

### `handle( $input )`

Do the thing.

```php
abstract public function handle( mixed $input ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$input` — The validated input |
| **Return** | The result, or a `WP_Error` |
| **Throws** | — |

Runs only after the input has been checked against `input_schema()` and `permission_check()` has passed. WordPress checks your return value against `output_schema()`. A result that disagrees with the schema is an error, and the caller never receives it.

Return a `WP_Error` for a failure the caller should see. Whatever called your ability reads its message, so write a sentence, not a code.

Declared properties are bound by now. Read `$this->order_id`, not `$input['order_id']`.

## Methods you can use

### `get_name()`

The name this ability is registered under.

```php
final public function get_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The name is `{plugin-slug}/` and your filename, because abilities share one registry with every other plugin: `create-order.php` gives `{plugin-slug}/create-order`. A client calls this name, and it appears in `wp-json/wp-abilities/v1/abilities`.

The filename is used as written. WordPress accepts only lowercase letters, digits and dashes in either half. For a filename with any other character, the module throws a `DiscoveryException` that names the file, at boot.

`create_order.php` throws, so spell the filename with dashes.

<br>

### `input_schema()`

JSON Schema for what this ability accepts.

```php
public function input_schema(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

WordPress checks the input against this schema before your code runs, so `handle()` never sees input that does not fit.

The toolkit builds the schema from your declared properties (see `Property`), and binds the values onto the object. What you return here is laid over the built schema. A property you name nothing for keeps its type, required-ness, rules and binding.

An attribute argument allows only constant expressions, so `__()` cannot go inside one. To translate a description, leave it off the attribute and name the property here:

```php
// Still the declaration: the type, the required-ness and the binding are
// all still coming from here. Only the description moved.
#[Property]
public int $order_id;

public function input_schema(): array {
    return array(
        'properties' => array(
            'order_id' => array( 'description' => __( 'The order to cancel.', 'acme-plugin' ) ),
        ),
    );
}
```

- A keyed map is merged into the built schema, so the rest of that property stays.
- A list, such as `required` or an `enum`, is replaced whole.
- A property that you describe here but never declared is published. WordPress checks it when it states a `type`. Nothing binds it, so read its value from `$input`.
- If you declare no properties, what you return is the whole schema, written by hand. An ability that declares nothing and returns nothing takes no input.

<br>

### `output_schema()`

JSON Schema for what this ability returns.

```php
public function output_schema(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

WordPress checks the result after `handle()`. A result that does not match is an error.

An optional `fields` argument lets the caller narrow a wide result, as WordPress's own abilities do. An agent that needs two of your twenty properties then reads two:

```php
#[Property( 'Which properties to return. All of them, if you leave it out.' )]
#[ListOf( 'string' ), Each( new OneOf( 'id', 'title', 'status' ) )]
public array $fields = array( 'id', 'title', 'status' );
```

The `OneOf` refuses a name the ability lacks. `handle()` can then filter on `$this->fields` without checking it first.

<br>

### `category()`

The category this ability is filed under.

```php
public function category(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The default is a category named after your plugin, which the toolkit registers. Return `'site'` or `'user'` for WordPress's own categories, or the slug of a category that you registered. The category must exist by the time abilities register, or WordPress refuses this ability.

<br>

### `is_public()`

Whether anything outside your own PHP may call this.

```php
public function is_public(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

False by default, as in WordPress. Return true to offer this ability to any MCP adapter installed on the site. It also sets the default of `is_shown_in_rest()`, which puts the ability on the REST API.

`permission_check()` still runs for a public ability. It is the only guard: see the warning on `is_shown_in_rest()`.

<br>

### `is_shown_in_rest()`

Whether this ability is exposed through the REST API.

```php
public function is_shown_in_rest(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

Follows `is_public()`. WordPress's list and run endpoints both check this value.

- The run endpoint checks the input against the schema and calls your permission check. It adds no authentication of its own.
- Listing abilities requires a logged-in user. Running one does not.

Return false from a public ability to keep it available to MCP adapters and remove it from `wp-json/wp-abilities/v1/abilities`.

> [!CAUTION]
> **An ability shown in REST is open to anonymous requests.** An anonymous request reaches `permission_check()` directly, and its answer decides. Read `permission_check()` with a stranger in mind before you return true.

<br>

### `meta()`

Anything else WordPress or an adapter should record about this ability.

```php
public function meta(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

The parts of `meta` that have no method of their own go here. The toolkit merges your array under the parts that do:

- `annotations` comes from `effect()`.
- `public` comes from `is_public()`.
- `show_in_rest` comes from `is_shown_in_rest()`.

WordPress filters on meta, so `wp_get_abilities( array( 'meta' => array( 'group' => 'billing' ) ) )` returns the abilities that declared that value.

<br>

### `abilities()`

The module that discovered this ability.

```php
final protected function abilities(): Abilities
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Abilities` |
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
