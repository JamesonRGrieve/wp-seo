# wp-seo — Agent Operating Guide

AGPL-3.0-or-later WordPress plugin that takes over from Yoast SEO: same output, from the settings and per-page fields
Yoast stored. PHP rules: SOP *Stack Standards → PHP*.

## Layout

- `src/` outside `Wp/` — logic without WordPress, all unit-tested. `src/Wp/` — asks WordPress and prints; no decisions.
- `Stored` gives every value that comes from WordPress its type, once, where it comes in.
- `Settings` reads Yoast's options under Yoast's own names; `Phrases` holds the translatable words of its defaults.
- `Subject` is what WordPress knows about the page being shown; `Composer` applies the settings and makes a `Page`.
- `Page` is what one page's head says, `Head` turns it into tags in Yoast's order.
- `Facts` is everything the structured data of one page is made of (`src/Wp/Known.php` collects it, `Trail` the breadcrumbs);
  `Schema` turns it into pieces in Yoast's order.
- `Sitemaps` answers at Yoast's addresses by reading the request itself: no rewrite rules, no cache. Each
  `SitemapSource` lists one kind of content; WordPress loads no theme after it.
- `Redirects`, `Feeds`, `Links` and `Breadcrumbs` in `src/Wp/` are what Yoast does outside the head of a page.
  `src/functions.php` holds the function themes call for breadcrumbs.
- `Cleanup`, `CleanAddresses` and `CategoryAddresses` are Yoast's options that are off by default. Only the last one has
  rewrite rules; `forget()` makes WordPress work them out again.
- `Editing` puts Yoast's fields on WordPress's editing screens: `FieldList` says which, `Form` prints and reads them.
- `src/admin/picture.ts` is the button that chooses a picture. `assets/js/` is built from `src/admin/` and committed:
  `tools/ci.sh <dir> bootstrap` on a runner lane rebuilds it.
- `SettingsPage` changes Yoast's options, one tab at a time and only what was changed; `SettingList` says what is on each tab.
- `Handover` marks Yoast's copies as outdated on the way back to Yoast, so it shows what was edited meanwhile.
- `tests/bootstrap.php` starts a real WordPress 7.2 on a temporary SQLite database for the tests in `tests/Unit/Wp/`. The gate runs the tests a second time on MariaDB (`TEST_DB_HOST`).
- `tools/ci.sh` — the gate, on a build runner lane or GitHub Actions, never on the desktop. `tools/ratchet.py` and
  `tools/test_ratchet.py` are shared, byte-identical; change them in opnsense-alloy first.

## Rules

- "The same as Yoast" is what builder-tooling `wordpress-seo-compare/` recorded or what Yoast's source does, never memory.
- Work everything out when the page is asked for. Yoast's stored copies go stale; ours must not exist.
- Going back to Yoast must stay possible. Its data is only changed where someone fills in a field, in Yoast's own place and
  form; a field that wasn't on the form stays as it is.
- Version stays 0.0.1 until a public release.
