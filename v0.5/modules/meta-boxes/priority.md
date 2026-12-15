---
url: https://zestry-dev.github.io/wp-toolkit/v0.5/modules/meta-boxes/priority.md
---
# Priority

Where a box sits among the others sharing its context.

WordPress walks these four in order. A box registered under any other priority is never reached, so it is registered and never drawn — which is why this is a closed set rather than a string.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `Priority::High` | `'high'` | Above everything else in the context. |
| `Priority::Core` | `'core'` | Above `Default`, below `High`. Core's own boxes use this. |
| `Priority::Default` | `'default'` | The WordPress default. |
| `Priority::Low` | `'low'` | Below everything else in the context. |
