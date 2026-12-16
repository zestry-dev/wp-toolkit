<!--
    Generated from src/Kernel/Exceptions/ModuleNotFoundException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModuleNotFoundException

Thrown when a requested module class cannot be built.

The class does not exist, or it is not a `Module`, so no instance can be created.

The plugin checks this before it looks up the declaration. A name that can never be a module gets this exception. It does not get a message that tells you to add the name to `bootstrap.php`.
