# Editorial Planner: notes for coding agents

If this folder sits in a Teme workshop, read the workshop's own `AGENTS.md` first; its rules apply here.

- `src/Planner.php` holds every rule; the screen, the panel and the jobs only call it. `src/Store.php` is the only class that touches the tables.
- `dist/planner.js` is written by hand, not built. Edit it directly.
- Tests use the database `editorial_planner_test`, never a site's own database. Copy Teme's `phpunit.xml` to `phpunit.local.xml` (git-ignored) with `DB_PORT` 5432 and `DB_DATABASE` `editorial_planner_test`, both forced, and run Pest from Teme's folder with it as `--configuration`.
