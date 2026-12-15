<!--
    Generated from src/Modules/MetaBoxes/Priority.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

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
