# Changelog

All notable changes to **Magabrodev AI Crawler Controls** will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-25
### Added
- Dynamic `/llms.txt` generator following the `llmstxt.org` specification with WordPress transient caching and automatic invalidation on `save_post`, `transition_post_status`, `trashed_post`, and `delete_post`.
- Granular AI bot `robots.txt` controller separating Training Bots from Search / Citation Bots, plus `Crawl-delay` and AI Crawl-Budget Path Guard.
- Non-destructive HTTP `X-Robots-Tag: noai, noimageai` header protection for RSS/Atom feeds, attachment pages, WooCommerce transactional pages (`/cart/`, `/checkout/`, `/my-account/`), and per-post NoAI settings.
- Posts/Pages **AI Policy** column and Bulk Actions (`Mark as NoAI & Exclude from llms.txt` / `Allow AI Indexing`).
- Built-in `/llms.txt` validator, character/token estimator, AI Bot Access Simulator, SEO plugin conflict detector, copy-ready `.htaccess`/Nginx snippets, JSON Import/Export, System Health, and Help & Partner tabs.
