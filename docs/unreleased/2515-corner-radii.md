### One corner radius (#2515)

Cards, fields, buttons and chips now all have the same 8px corners. Before, fields and buttons were 6px, many icon buttons and thumbnails 4px, and cards 8px.

- Pills and avatars stay fully round.
- Something under about 24px tall (a checkbox, inline code, the smallest chips) keeps 4px corners, since 8px would turn it into a pill.

For developers: `rounded-lg` or `rounded-full`, and plain `rounded` only on something that small. `CornerRadiusTest` fails on `rounded-md`, `rounded-sm`, `rounded-xl` and larger.
