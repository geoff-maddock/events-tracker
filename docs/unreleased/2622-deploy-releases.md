### Deploys that don't touch the live site, and a rollback (#2622)

`bin/deploy` can now build each release in a folder of its own and switch the site to it in one step, once the server is set up for it.

- **Nothing half-deployed.** Packages, assets, caches and migrations are done before the switch, and the new release has to answer its home page first. A deploy that fails leaves the site as it was.
- **It goes back by itself** if the site doesn't answer after the switch.
- **`bin/deploy rollback`** returns to the previous release, and `bin/deploy list` shows the ones on the server. Migrations are not undone.
- **No change until you set it up.** Without the releases folder, `bin/deploy` updates the checkout in place as before.

Set-up: the one-time steps in `docs/deployment_notes.md`, "Releases" (nginx, cron and the queue worker).
