<!--
    Generated from src/Kernel/ and the classes it declares.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Kernel reference

The classes underneath every plugin: what you catch, what you implement, and
what the discovery modules share. Read [`Plugin`](../plugin.md) first. A discovery
module finds files in a folder, such as `resources/commands/`, and registers each
one. You rarely use these classes directly. Read them when something fails.

## Exceptions

- [`ModuleException`](module-exception.md) — The one class that catches every module failure
- [`DiscoveryException`](discovery-exception.md) — A discovered file returned the wrong thing, or two files claim one name
- [`ModuleNotFoundException`](module-not-found-exception.md) — A class was asked for that cannot be built
- [`CircularDependencyException`](circular-dependency-exception.md) — Two classes depend on each other

## Contracts and traits

- [`PluginAware`](plugin-aware.md) — The contract for an object the plugin hands itself to
- [`WithPlugin`](with-plugin.md) — The trait that satisfies it
- [`Bootable`](bootable.md) — Makes the plugin call a module's on_boot() when a hook fires
- [`WithFolderWalker`](with-folder-walker.md) — The walk under one folder, which `Layers::find_files()` runs in every layer
- [`WithEnablement`](with-enablement.md) — Let a discovered file say it should not register

## Layers

- [`Layers`](layers.md) — A plugin's layers, and the files found across them
- [`Layer`](layer.md) — One folder that adds to a plugin, or replaces and removes parts of it

## Helpers

- [`Arr`](arr.md) — Nested array paths, and the operations you reach for on a list of rows
- [`Str`](str.md) — Convert a name to kebab, snake, camel or Pascal case
- [`Lock`](lock.md) — The lock `Plugin::with_lock()` gives your callback

See also [`Module`](../modules/module.md).
