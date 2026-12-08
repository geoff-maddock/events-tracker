### Colours from the theme (#2515)

The last fixed colours that had no dark-theme counterpart now come from the theme.

- The green "copied" state of the Copy Filter URL buttons and the green notices (sign-in messages, email verification) use the theme's green, which is tuned for each theme.
- "Delete Tag", the delete button on a photo and the red count badges on the admin modules page use the theme's red.
- Colours that are meant to be the same in both themes stay: scrims behind modals, text on photos, the account status dots and the amber count pills on a profile.

For developers: `ThemeColourTest` fails on a fixed shade (`bg-green-500`, `text-red-600`) in a view without a `dark:` sibling on the same line.

The last Bootstrap class names are gone too (three, none of which did anything); `BootstrapLeftoversTest` fails on a new one.
