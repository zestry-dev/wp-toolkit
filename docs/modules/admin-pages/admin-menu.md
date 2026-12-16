<!--
    Generated from src/Modules/AdminPages/AdminMenu.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# AdminMenu

Which of WordPress's admin menus a page belongs to.

A multisite network has two admin menus: the ordinary one each site gets, and the network administrator's at `/wp-admin/network/`. They are built from separate hooks and hold separate menus, so a page appears in one of them.

- Put network-wide settings of a network-activated plugin in `Network`.
- Put anything a single site configures for itself in `Site`.

`Network` does nothing on a single-site install. The hook never fires, so the page is not registered.

## Cases

| Case | Value |
| --- | --- |
| `AdminMenu::Site` | `'site'` |
| `AdminMenu::Network` | `'network'` |
