<!--
    Generated from src/Modules/AdminPages/Contracts/RendersCriticalStyles.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# RendersCriticalStyles

A page with styles that have to be inlined before first paint.

`AdminPages` calls `enqueue_critical_styles()` on any page that declares this interface, immediately before it calls the page's own `enqueue_assets()`. The two methods are separate, so you override `enqueue_assets()` without a `parent::` call to remember. Forgetting such a call cannot cost the page its layout.

`ModernAdminPage` is the implementation this module ships. To give a page its own critical CSS on the same terms, implement the interface yourself. The CSS is inline, in `<head>`, before anything the browser has to fetch.

## Methods

### `enqueue_critical_styles()`

Print this page's critical styles inline, before first paint.

```php
public function enqueue_critical_styles(): void
```

The module calls this on `admin_enqueue_scripts`, and only while this page is the one being displayed.

Attach the styles to `common` with `wp_add_inline_style()`. WordPress registers that handle on every admin request. It prints the handle in `<head>`, so the styles arrive ahead of first paint.

A stylesheet of your own, enqueued from `enqueue_assets()`, arrives too late to stop a layout jump.

Scope every rule to the page's body class, which `AdminPage::get_base_css_classname()` returns. `AdminPages` adds that class only on this plugin's pages. Unscoped rules reach the whole of wp-admin.

```php
public function enqueue_critical_styles(): void {
    $page = $this->get_base_css_classname();

    wp_add_inline_style(
        'common',
        sprintf(
            '.%1$s #wpcontent { padding-inline-start: 0; }
             .%1$s #wpfooter { display: none; }',
            esc_attr( $page )
        )
    );
}
```
