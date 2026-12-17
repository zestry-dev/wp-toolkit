<!--
    Generated from src/Modules/Abilities/Effect.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Effect

What running an ability does to the site.

A caller acts on this metadata. WordPress turns it into the HTTP method that the REST endpoint demands, and answers any other method with `405`. An AI agent uses it for two decisions:

- Whether it can call your ability without asking its user first.
- Whether a retry after a timeout is safe.

| Effect   | What it means                        | `/run` accepts |
|----------|--------------------------------------|----------------|
| `Read`   | Changes nothing                      | `GET`          |
| `Create` | Adds something new each time         | `POST`         |
| `Update` | Sets something; twice is once        | `POST`         |
| `Delete` | Removes something                    | `DELETE`       |

`Create` and `Update` differ in one way. Calling `Create` twice does the job twice. Examples:

- "Add a comment" is a `Create`.
- "Publish a post" and "set the site title" are an `Update`.

The method also decides where the input travels. It is always one `input` parameter, never top-level arguments:

- A `GET` or `DELETE` carries it in the query string, as `?input[order_id]=42&input[notify]=1`.
- A `POST` carries it in the JSON body, as `{ "input": { "order_id": 42 } }`.

A JSON string in the query string arrives as a string. WordPress refuses it with a 400, because it is not an object.

## Cases

| Case | Value |
| --- | --- |
| `Effect::Read` | `'read'` |
| `Effect::Create` | `'create'` |
| `Effect::Update` | `'update'` |
| `Effect::Delete` | `'delete'` |

## Methods

### `get_rest_method()`

The HTTP method `wp-abilities/v1/abilities/{ability}/run` will accept.

```php
public function get_rest_method(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

WordPress derives this method from the annotations above and refuses every other method with `405`. A client has to send this one.
