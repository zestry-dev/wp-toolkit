---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/kernel/module-not-found-exception.md
---
# ModuleNotFoundException

Thrown when a requested module class cannot be built.

The class does not exist, or it is not a `Module`, so no instance can be created.

The plugin checks this first, before it looks up the declaration.
