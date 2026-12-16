<!--
    Generated from src/Modules/MetaBoxes/Context.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Context

Where on the edit screen a box appears.

The edit screen renders exactly these three contexts. A box registered under any other context registers without an error and is never drawn. For that reason the contexts are a closed set and not a string.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `Context::Side` | `'side'` | The narrow column beside the editor. |
| `Context::Normal` | `'normal'` | The main column, directly under the editor. |
| `Context::Advanced` | `'advanced'` | The main column, below everything in `Normal`. The WordPress default. |
