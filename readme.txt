=== Nexura Database Cleaner & Optimizer ===
Contributors: nexurasecurity, freemius
Tags: database cleaner, database optimizer, woocommerce cleaner, action scheduler, speed up wordpress
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Safely clean, defragment, and optimize your WordPress database with health audits, orphan detection, cleanup previews, and MySQL table tools.

== Description ==

**Nexura Database Cleaner & Optimizer** removes the clutter that builds up in a WordPress database and keeps it fast. It is built around one rule: **scan first, preview what was found, and clean only what you approve.**

Nothing is deleted when you activate the plugin or run a scan. You choose what to clean, and you can always run a Dry Run first to see exactly what would be removed.

= Watch: how to clean your WordPress database (5 minutes) =

https://www.youtube.com/watch?v=uIH9CH_LMcc

This video uses the Free version only: install, scan, preview, Dry Run, cleanup, table optimization, autoload and scheduling.

= Links =

* [Official website](https://nexurasecurity.com/database-cleaner-optimizer/)
* [Pricing and Pro version](https://nexurasecurity.com/database-cleaner-optimizer/#pricing)
* [GitHub repository](https://github.com/nexurasecurity/nexura-database-cleaner)

= Why clean your database? =

Every busy WordPress or WooCommerce site collects data it no longer needs:

* Old post revisions and auto-drafts from years of editing.
* Metadata left behind by deleted posts, users, terms and removed plugins.
* Large autoloaded options in `wp_options` that load on every page.
* Hundreds of thousands of finished task logs in the WooCommerce Action Scheduler tables.
* Expired transients and spam comments.

This makes the database bigger, slows down admin screens and checkout, and makes backups take longer.

= Main features =

* **Health score (0 to 100)** with a clear list of what lowered the score.
* **Dry Run and preview:** see the matching rows and the estimated space before anything is deleted.
* **Risk level** for every item: Safe, Low, Medium or High.
* **Batch cleanup:** large cleanups run in small batches, so they do not time out.
* **Scheduled cleanup:** daily, weekly or monthly, with an optional email summary.
* **One cleanup at a time:** a lock stops two cleanups from running on the same tables.
* **History and charts:** database size over time, each optimized table before and after, and a log of every cleanup.
* **Autoload by plugin:** see which plugin, theme or WordPress itself loads the most data on every page, with a plain suggestion for each.
* **Site Health:** adds a "Database health" test and a Database Cleaner section to Tools > Site Health.
* **WP-CLI commands** for hosts, agencies and scripts.
* **Multisite aware:** keeps network tables and subsite tables apart.

= What it can clean =

**Posts and content**

* Post revisions (published posts are never touched).
* Auto-drafts. Auto-drafts changed in the last 24 hours are always kept, so an editor that is open right now is safe.
* Trashed posts and pages.

**Comments**

* Spam comments, trashed comments, pingbacks and trackbacks.

**Metadata**

* Orphaned post, user, comment and term meta.
* Orphaned term relationships.
* Duplicated post, user and comment meta.

**Transients and caches**

* Expired transients and expired site transients.
* oEmbed caches.

**WooCommerce Action Scheduler**

* Completed actions older than 30 days.
* Failed and canceled actions.
* Orphaned action logs.

= Table optimization =

* See every table with its engine, rows, data size, index size and overhead.
* Optimize one table or many with one click.
* Run `ANALYZE TABLE` to refresh index statistics.
* InnoDB tables keep a normal reserve of about 2 MB after optimizing. The plugin shows this as "Optimal" instead of a false warning.

= Options, autoload and cron =

* Total autoload size, with a warning above 800 KB.
* The largest options in your database.
* Turn autoload on or off for any option with one click.
* Autoload grouped by plugin, theme or WordPress core. For inactive plugins and themes, autoload can be turned off in one click. Their options still work when read.
* A list of all scheduled cron events, with orphaned events (no callback) marked. Orphaned events can be removed with one click.

= Free and Pro =

The Free version includes everything above, at no cost:

* All cleanups listed above, including Action Scheduler cleanup.
* Table optimization and analysis.
* Autoload tools and autoload by plugin.
* Cron event analyzer.
* Dry Run, batch cleanup, history and charts.
* One scheduled cleanup (daily, weekly or monthly) with an email summary.
* Site Health test and WP-CLI commands.

Pro adds tools for stores, agencies and large sites:

* **Automatic backup** of the affected tables before every cleanup. If the backup cannot be made, nothing is deleted.
* **Leftover plugin cleanup:** a built-in list of popular plugins finds tables and options left behind by plugins you removed. (Free shows the list; Pro can delete them.)
* **WooCommerce deep clean:** expired customer sessions, orphaned variations, order items and meta, webhook logs and lookup rows.
* **A separate schedule for each cleaner**, from hourly to monthly.
* **1-click SQL backup** of any table (structure and every row).
* **MyISAM to InnoDB converter.**
* **Table data, column and index browser.**
* **Search inside options and post meta.**
* **Multisite network cleanup** for super admins.
* **Priority email support.**

See the Pro tools in 4 minutes:

https://www.youtube.com/watch?v=Xfg6C_VSz0s

[See Pro plans and pricing](https://nexurasecurity.com/database-cleaner-optimizer/#pricing)

= Privacy =

* All scans and cleanups run on your own server.
* Your database content, posts, users and customer data are never sent anywhere.

= Third-party service: Freemius =

This plugin uses Freemius for licensing, upgrades and optional usage data. No data is collected unless you choose to opt in.

* [Freemius Privacy Policy](https://freemius.com/privacy/)
* [Freemius Terms of Service](https://freemius.com/terms/)

== Installation ==

1. In your WordPress admin, go to Plugins > Add New.
2. Search for "Nexura Database Cleaner".
3. Click Install Now, then Activate.
4. Open **Database Cleaner** in the admin menu and run your first scan.

To install manually, upload the `nexura-database-cleaner` folder to `/wp-content/plugins/` and activate it on the Plugins screen.

== Frequently Asked Questions ==

= Will the plugin delete anything on its own? =

No. Nothing is deleted when you activate the plugin or run a scan. You choose what to clean. Scheduled cleanups run only if you turn them on.

= What is a Dry Run? =

A Dry Run counts the rows that would be removed without deleting anything. Use it to check what a cleanup will do before you run it.

= Will cleaning revisions or auto-drafts break my posts? =

No. Revisions and auto-drafts are old copies. Your published posts, pages and custom post types are not changed.

= Should I make a backup first? =

Yes, a backup before any large cleanup is always a good idea. The Free version reminds you before bulk cleanups. Pro makes an automatic backup of the affected tables before every cleanup and keeps the newest 5 by default. Pro can also export any table to a `.sql` file with one click. Backup files are stored in a protected folder under `wp-content/uploads`.

= How does cleaning speed up my site? =

WordPress queries the database on every request. Smaller, tidier tables and a smaller autoload size mean faster queries, less memory and a faster response time.

= How do I clean the WooCommerce Action Scheduler tables? =

Open the WooCommerce section of the cleanup screen. You can remove completed actions older than 30 days, failed actions, canceled actions and orphaned logs. Pending and running actions are never touched.

= How do I reduce the autoload size? =

Open the Settings screen and look at "Autoload by source" and "Largest Options". You will see which plugin loads the most data. For an inactive plugin or theme you can turn autoload off with one click.

= Why did the database size not drop right after a cleanup? =

InnoDB keeps the space of deleted rows inside the table so it can reuse it. The size on disk drops after the table is optimized. The Reports screen shows rows before and after each cleanup, and size before and after each optimization.

= Why does an InnoDB table still show about 2 MB free after optimizing? =

This is normal. MySQL and MariaDB keep a small reserve of space in each InnoDB table for future writes. It is not fragmentation, so the plugin shows it as "Optimal".

= Can I use it with WP-CLI? =

Yes. Some examples:

    wp nexura-db scan
    wp nexura-db clean revisions expired_transients --dry-run
    wp nexura-db clean --all-safe --yes
    wp nexura-db optimize --all
    wp nexura-db autoload

Run `wp help nexura-db` to see every option. WP-CLI cleanups follow the same safety rules and appear in the same history as cleanups from the admin screens.

= Does it work on Multisite? =

Yes. Network tables and subsite tables are kept apart. Network-wide cleanup for super admins is part of Pro.

= Is the code on GitHub? =

Yes. See the [GitHub repository](https://github.com/nexurasecurity/nexura-database-cleaner).

== Screenshots ==

1. Dashboard with the health score, database size and quick actions.
2. Cleanup list with risk levels, row counts, estimated space and Dry Run.
3. Table optimization with table sizes, overhead and the InnoDB reserve.
4. Autoload tools: total autoload size, largest options and one-click toggle.
5. Scheduled cleanup settings.
6. Reports: database size chart, before and after view, and cleanup history.

== Changelog ==

= 1.1.1 =
* Fixed: Duplicate meta cleanup ignored upper and lower case and accents, so two different values such as "Red" and "red" could count as duplicates. Only exact copies are removed now.
* Fixed: One failed request during a cleanup could block the items after it. The request is now repeated, and the log shows clearly when an item could not be cleaned.
* Fixed: An item that could not be cleaned was marked as passed. It is now shown as failed, also in the history.
* Fixed: The removed size in the reports could be far too high. It now matches the estimate of the scan.
* Fixed: Tables of WP File Upload could be listed as Wordfence tables, and paid editions of some plugins as inactive.
* Fixed: The preview of canceled Action Scheduler actions could be empty.
* Fixed: The cleanup progress kept the numbers of the previous item, and the newest log line could be cut off.
* Fixed: The upgrade note touched the text above it.
* Pro: Fixed the cleanup of orphaned product lookup rows, which did not remove anything.
* Pro: Automatic backups from the last 3 hours are never removed, so a large cleanup keeps all of its own backups.
* Pro: SQL backups are written in smaller parts, so they import on servers with a low packet limit.
* Pro: Fixed hourly schedules that ran every second hour, and partly finished scheduled cleanups that were missing from the history.
* Pro: Dropping or converting a table now reports an error if the database refuses it.
* Pro: WooCommerce items appear in the scan right after activation.
* Pro: Network cleanup handles subsites with and without Action Scheduler correctly.

= 1.1.0 =
* Fixed: Large cleanups stopped after the first batch.
* Fixed: Scheduled cleanups did not delete anything.
* Fixed: A cleanup that found nothing to remove could block the next cleanup for up to 10 minutes.
* Fixed: The history showed only the last batch instead of the whole cleanup.
* Fixed: Duplicate meta counts showed pairs instead of rows.
* Fixed: Auto-drafts from an editor that is open right now could be removed. Auto-drafts changed in the last 24 hours are now kept.
* Fixed: Orphaned term relationships could include link categories and other object types.
* Fixed: Removing a cron event that was scheduled with arguments did nothing.
* Fixed: Autoload tools now support the values used since WordPress 6.6, and core options are protected.
* Fixed: The "last scan" time was shifted twice by the site timezone.
* Fixed: InnoDB tables were reported as failed after a successful optimization.
* Fixed: A fatal error when the Free and Pro versions were both active.
* Fixed: The email report could lower the PHP memory limit.
* New: Database size chart and before/after view on the Reports screen.
* New: Autoload by plugin, theme and core, with suggestions.
* New: Site Health test and Site Health Info section.
* New: WP-CLI commands (`wp nexura-db`).
* New: Previews for site transients, duplicated meta, oEmbed caches and Action Scheduler logs.
* New: A safe upgrade step runs once after updating. Deactivating the plugin now removes its scheduled events.
* Pro: Automatic backup of the affected tables before every cleanup.
* Pro: The SQL backup now exports every row and protects the backup folder.
* Updated: Freemius SDK 2.13.5.
* Tested with WordPress 7.2.

= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 1.1.1 =
Important fixes for duplicate meta cleanup, Pro automatic backups, WooCommerce lookup rows and schedules. Recommended for all users. Your settings are kept.

= 1.1.0 =
Fixes large and scheduled cleanups, and adds size charts, autoload by plugin, a Site Health check and WP-CLI commands. Recommended for all users. Your settings are kept.
