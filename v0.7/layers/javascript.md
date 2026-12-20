---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/layers/javascript.md
---
# Scripts in a layer

A layer builds its own scripts from its own `src/`, into its own `build/`. The plugin's build never reads the layer, so a build of the plugin without the layer's folder still works.

This page assumes the plugin builds scripts with the `assets` module. [JavaScript](../javascript.md) covers that build.

## What `make layer` sets up

When the plugin has a `webpack.config.js`, [`wp zt make layer extras`](../commands/make-layer.md) also writes:

* `extras/webpack.config.js`, which builds `extras/src/blocks/`, `extras/src/entries/` and `extras/src/shared/` into `extras/build/`;
* `extras/package.json`;
* the `build:extras` and `start:extras` npm scripts in the plugin's `package.json`;
* the `extras/src/shared/*` npm workspace;
* `/extras/src` in `.distignore`, as the release zip carries the build and not the source.

Build both before a release:

```bash
npm run build && npm run build:extras
```

Write the layer's scripts with `--layer`, as for PHP files:

```bash
wp zt make script editor-extras --layer=extras     # extras/src/entries/editor-extras/
wp zt make block hero --layer=extras        # extras/src/blocks/hero/
```

## How the plugin loads them

`Assets` reads the manifest of every layer's `build/`. A layer's entry is enqueued by its name, like the plugin's:

```php
$this->with( Assets::class )->enqueue_entry( 'editor-extras' );
```

Blocks register from each layer's `build/blocks/`, as the plugin's do.

An entry name is used once across all layers. A layer's entry named like the plugin's throws a `DiscoveryException` when `Assets` reads the manifests. A layer replaces a shared package of the plugin's only when its `paths.override` lists `build/shared/{name}`.

## One copy of each shared package

The layer's build keeps the plugin's shared packages external. A layer's script that imports `@acme-plugin/hooks` uses the copy the plugin registered, so a page loads it once.

A layer's own shared packages, in `extras/src/shared/`, work the same way for the layer's other scripts. They take the plugin's scope, such as `@acme-plugin/extras-utils`.

## Keep the plugin's scripts out of the layer

The plugin's scripts must never import from a layer, or the plugin breaks when the layer is absent. `make layer` prints an ESLint rule for `eslint.config.mjs`. [Keep an optional folder out of the rest of your code](../javascript.md#keep-an-optional-folder-out-of-the-rest-of-your-code) has a fuller version:

```js
{ files: [ 'src/**' ], rules: { 'no-restricted-imports': [ 'error', { patterns: [ '**/extras/**' ] } ] } }
```

The patterns match paths only. Name each of the layer's shared packages too, beside `patterns`: `paths: [ '@acme-plugin/extras-utils' ]`.

## Extend the plugin's scripts

A layer's script changes the plugin's through hooks, `withFilters()` and SlotFill, as any other script would. [Letting other scripts extend yours](../javascript.md#letting-other-scripts-extend-yours) shows each.

Keep the hook names in the plugin's `HOOKS` constants, and use them in the layer. [`wp zt doctor`](../commands/doctor.md) reports a `HOOKS` key the layer uses that the plugin no longer has.
