# wp-seo

Takes over from Yoast SEO on a WordPress site: the same titles, descriptions, social tags, structured data and sitemaps,
from the settings and texts Yoast already stored. Free, without a paid tier, adverts or notices.

## What it does

- **Reads what Yoast stored**, where Yoast stored it. There is no import and nothing to fill in again.
- **Prints the same head**: titles, descriptions, canonical and previous/next links, Open Graph and X tags, structured data.
- **Answers at the same addresses**: `sitemap_index.xml` and the sitemaps behind it, `robots.txt`, `llms.txt`.
- **Keeps the rest working**: breadcrumbs (block, shortcode and theme function), the structured data of FAQ and how-to
  blocks, the text under posts in feeds, and Yoast's options for cleaning up links, feeds and addresses.
- **Works with WooCommerce**, the shop page included.
- **Has fields for editors** on posts, pages, products, categories, tags and profiles, and a settings page.

It works everything out when a page is asked for and keeps no copies, so nothing goes stale.

## How to switch

1. Install wp-seo while Yoast SEO is still active. It stays silent as long as Yoast is on.
2. Deactivate Yoast SEO. Keep it installed for as long as you may want to go back.

**To go back**, activate Yoast SEO again. It has everything that was edited meanwhile. If you use its `llms.txt`, let Yoast
rebuild its data first (Yoast's own SEO data optimization), as its copies are from before the switch.

## Before you switch

- **Yoast's PHP filters (`wpseo_*`) don't work.** Search your theme and your other plugins for them.
- **Yoast's roles "SEO Manager" and "SEO Editor" disappear** when Yoast is deactivated. Give those people another role first.
- **Yoast SEO Premium isn't replaced**, its redirects included.
- **Yoast's FAQ and how-to blocks can't be edited** without Yoast. Visitors still see them.
- There is no text analysis, and there are no scores or suggestions while you write.
- On a site that isn't in English, save your own titles in Yoast first. This plugin has no translations yet, so texts that
  were never saved would become English.

## What is different on purpose

- Sitemaps have no stylesheet, so a browser shows them plain.
- Cleaning up the address of a search keeps `post_type`, so a search of the shop stays one.
- The advanced fields are for everyone who may edit other people's posts.

## Status

Not released yet. Its output is compared with Yoast SEO 29.1, address by address, on a throwaway WordPress 7.2 with
WooCommerce and made-up content.

Requires WordPress 7.0 and PHP 8.3. From a copy of this repository, run `composer install --no-dev` first.

## License

AGPL-3.0-or-later. Not affiliated with or endorsed by Yoast.
