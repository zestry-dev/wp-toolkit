<!--
    Generated from src/Modules/MetaBoxes/Priority.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Priority

Where a box sits among the others sharing its context.

WordPress walks these four priorities in order. A box registered under any other priority is never reached: it registers without an error and is never drawn. For that reason the priorities are a closed set and not a string.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `Priority::High` | `'high'` | Above everything else in the context. |
| `Priority::Core` | `'core'` | Above `Default`, below `High`. Core's own boxes use this. |
| `Priority::Default` | `'default'` | The WordPress default. |
| `Priority::Low` | `'low'` | Below everything else in the context. |
