---
url: https://zestry-dev.github.io/wp-toolkit/v0.2/kernel/circular-dependency-exception.md
---
# CircularDependencyException

Thrown when two modules reach for each other while building.

Only `make()` can get here. `get()` publishes the shared instance before the module boots, so anything reaching back for it during that boot receives the in-flight one — `make()` never publishes, so two modules making each other would recurse until the stack gave out. The plugin tracks the classes it is part-way through building and raises this the moment one is asked for again.
