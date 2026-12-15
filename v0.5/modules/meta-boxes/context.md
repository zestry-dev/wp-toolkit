---
url: https://zestry-dev.github.io/wp-toolkit/v0.5/modules/meta-boxes/context.md
---
# Context

Where on the edit screen a box appears.

The edit screen renders exactly these three. A box registered under any other context is registered successfully and then never drawn, with nothing said — which is why this is a closed set rather than a string.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `Context::Side` | `'side'` | The narrow column beside the editor. |
| `Context::Normal` | `'normal'` | The main column, directly under the editor. |
| `Context::Advanced` | `'advanced'` | The main column, below everything in `Normal`. The WordPress default. |
