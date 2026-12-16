<!--
    Generated from src/Modules/SiteHealth/BadgeColor.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# BadgeColor

The colour of the category badge beside a check's label.

WordPress renders it as a class name, `<span class="badge {color}">`, and styles exactly these six. Any other string gives an unstyled badge, and nothing warns you. This enum limits the choice to the six.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `BadgeColor::Blue` | `'blue'` | The default, and what WordPress uses for its own informational badges. |
| `BadgeColor::Gray` | `'gray'` | Muted, for a badge that should not draw the eye. |
| `BadgeColor::Green` | `'green'` |  |
| `BadgeColor::Orange` | `'orange'` |  |
| `BadgeColor::Purple` | `'purple'` |  |
| `BadgeColor::Red` | `'red'` |  |
