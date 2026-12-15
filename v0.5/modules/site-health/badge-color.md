---
url: https://zestry-dev.github.io/wp-toolkit/v0.5/modules/site-health/badge-color.md
---
# BadgeColor

The colour of the category badge beside a check's label.

WordPress renders it as a class name — `<span class="badge {color}">` — and styles exactly these six. Any other string produces an unstyled badge, which looks like a bug in your plugin rather than a typo, and nothing warns you. A closed set is the fix.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `BadgeColor::Blue` | `'blue'` | The default, and what WordPress uses for its own informational badges. |
| `BadgeColor::Gray` | `'gray'` | Muted, for a badge that should not draw the eye. |
| `BadgeColor::Green` | `'green'` |  |
| `BadgeColor::Orange` | `'orange'` |  |
| `BadgeColor::Purple` | `'purple'` |  |
| `BadgeColor::Red` | `'red'` |  |
