<!--
    Generated from src/Modules/Abilities/Effect.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Effect

What running an ability does to the site.

It tells WordPress which HTTP method `/run` accepts, and answers any other method with `405`. It also tells an AI agent two things:

- Whether it can call your ability without asking its user first.
- Whether a retry after a timeout is safe.

| Effect   | What it means                        | `/run` accepts |
|----------|--------------------------------------|----------------|
| `Read`   | Changes nothing                      | `GET`          |
| `Create` | Adds something new each time         | `POST`         |
| `Update` | Repeating it gives the same result   | `POST`         |
| `Delete` | Removes something                    | `DELETE`       |

`Create` and `Update` differ in one way. Calling `Create` twice does the job twice. Examples:

- "Add a comment" is a `Create`.
- "Publish a post" and "set the site title" are an `Update`.

The method also decides where the input travels. It is always one `input` parameter, never top-level arguments:

- A `GET` or `DELETE` carries it in the query string, as `?input[order_id]=42&input[notify]=1`.
- A `POST` carries it in the JSON body, as `{ "input": { "order_id": 42 } }`.

Do not send `?input={"a":1}`. WordPress refuses it with a 400, because a JSON string in the query string is not an object. Use `?input[a]=1`.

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
