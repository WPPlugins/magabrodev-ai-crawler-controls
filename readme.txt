=== Magabrodev AI Crawler Controls ===
Contributors: magabrodev
Tags: llms.txt, ai, robots.txt, geo, crawler
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-bloat AI Crawler & llms.txt Manager: static/dynamic llms.txt generator, AI bot robots.txt controller & per-post noai meta box.

== Description ==

**Magabrodev AI Crawler Controls** by [Magabro Dev](https://magabrodev.com) gives WordPress site owners full control over AI crawlers and Generative Engine Optimization (GEO) without slowing down your site.

= Key Features =

* **Automatic & Static `llms.txt` Generator:** Generates `/llms.txt` following the `llmstxt.org` specification with your site title, summary, and structured links grouped by your selected Post Types.
* **Granular AI Bot `robots.txt` Controller:** Separate 1-click Allow / Disallow controls for **Training Bots** (`GPTBot`, `Google-Extended`, `CCBot`, `Bytespider`, `anthropic-ai`) and **Search / Citation Bots** (`OAI-SearchBot`, `PerplexityBot`, `ClaudeBot`, `Applebot-Extended`).
* **Per-Post / Page AI Visibility & Bulk Actions:** Exclude specific posts from `/llms.txt` and output `<meta name="robots" content="noai, noimageai">` + HTTP `X-Robots-Tag`, with an **AI Policy** column and Bulk Actions in All Posts / Pages.
* **HTTP `X-Robots-Tag: noai` for Feeds & Attachments:** Non-destructive `X-Robots-Tag` headers on `/feed/` and attachment pages so scrapers cannot bypass HTML meta tags.
* **AI Crawl-Budget Guard & `Crawl-delay`:** Automatically disallow `/*?s=`, `/wp-json/`, `/cart/`, and `/checkout/` for allowed AI crawlers with configurable `Crawl-delay`.
* **Built-in `llms.txt` Validator, Token Estimator & Content Policy Note:** Preview `/llms.txt` with live character/token count estimates, optional copyright/licensing note, and HTTP `200 OK` validation.
* **AI Bot Access Simulator:** Test any site URL path (`/cart/`, `/?s=test`, `/your-post/`) against any AI bot to verify `ALLOWED`, `BLOCKED`, or `NoAI` status instantly.
* **WooCommerce Transactional AI Shield:** Automatically protects `/cart/`, `/checkout/`, and `/my-account/` with `noai, noimageai` meta & HTTP headers without blocking product pages.
* **Topic-Cluster `llms.txt` Grouping & Import/Export JSON:** Group posts by primary category, prioritize sticky posts, and migrate settings across sites via 1-click JSON export/import.

== Changelog ==

= 1.0.0 =
* Initial release.
