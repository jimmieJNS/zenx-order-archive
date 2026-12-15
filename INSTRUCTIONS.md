# zenX Order Archive — Instructions

**What it does:** takes old orders out of your admin Orders list so the
list stays short and fast. Nothing is ever deleted — archiving just
marks the order, and you can put it back any time.

## Where it is

Admin → **Tools → Order Archive**. There are also two buttons at the
top of the normal Orders page: "Order Archive (N archived)" and
"Show archived in this list".

## Archive some orders

1. **Active Orders** tab — search by order number or customer, or
   filter by status.
2. Tick the orders, add a note if you want, click **Archive selected**.
3. They disappear from the Orders list. The orders themselves are
   unchanged.

## Bring orders back

**Archived** tab → tick them → **Restore selected to Orders list**.

## Archive a lot at once

**Bulk Archive** tab: tick the status(es) (for example Completed),
pick a date ("purchased before"), click **Preview count** to see how
many match, then confirm. Example: Completed + one year ago clears
last year's finished orders out of the list in one go.

## Settings

- **Hide archived orders from the Orders list** — on by default.
  Turn it off if you want archived orders to still show there.
- **Auto-archive** — set a number of days and the statuses it applies
  to (for example 365 days + Completed) and old matching orders are
  archived automatically when you open the Orders list. 0 days = off.

## Audit Log

Every archive, restore, bulk archive and settings change is recorded
with who did it and when.

## Install

1. Back up your store files and database first, and test on a copy of your store if you can.
2. Unzip the package and upload the `JnsOrderArchive` folder into your Zen Cart `zc_plugins/` directory so the plugin files sit at exactly `zc_plugins/JnsOrderArchive/v1.0.0/` (with `manifest.php` inside that `v1.0.0` folder). Do not copy its `admin/` or `catalog/` files into your store's core folders — this is an encapsulated plugin and no core files are edited.
3. In Zen Cart admin go to **Modules > Plugin Manager**, find **zenX Order Archive**, and click **Install**.
4. If your admin profile does not see the new menu item, go to **Admin > Admins > Admin Profiles**, edit your profile, and tick the new page (the Superuser profile is granted automatically).
5. Open **Tools > Order Archive**. Auto-archive is off by default; enable it there only if you want old orders archived automatically.

## Upgrade

1. Back up files and database.
2. Replace the contents of `zc_plugins/JnsOrderArchive/v1.0.0/` with the new package's `v1.0.0` contents (or, for a future version, upload the new version folder beside the old one, e.g. `zc_plugins/JnsOrderArchive/v1.1.0/`).
3. In **Modules > Plugin Manager**, run **Upgrade** if offered, otherwise **Install** again. The installer is idempotent: existing tables, settings and data are kept, and only missing pieces are created.
- On a store with a `DB_PREFIX`, unprefixed archive tables left by a pre-fix build are adopted (renamed) automatically, so archived orders stay archived.

## Uninstall

In **Modules > Plugin Manager**, select **zenX Order Archive** and click **Uninstall**, then delete the `zc_plugins/JnsOrderArchive/` folder if Plugin Manager leaves it behind. Uninstalling removes the admin page registration only and deliberately keeps the archive data (below), so archived orders are still archived if you reinstall. Note: while uninstalled, archived orders reappear in the normal Orders list because nothing is hiding them — no order data is changed either way.

## Purge / data retention

Retained after uninstall: tables `prefix_jns_order_archive` (which orders are archived, by whom, note), `prefix_jns_order_archive_audit` and `prefix_jns_order_archive_settings`. Orders themselves are never modified by this plugin.

To purge completely (every order returns to the normal list permanently), uninstall first, then run:

```sql
DROP TABLE IF EXISTS prefix_jns_order_archive, prefix_jns_order_archive_audit, prefix_jns_order_archive_settings;
```

In the SQL below, replace `prefix_` with your store's actual `DB_PREFIX` value from `includes/configure.php` (on many stores it is empty, in which case delete `prefix_` entirely). Take a database backup before running any purge SQL; purging is permanent and cannot be undone by reinstalling.

## External services

None. This plugin makes no external calls and sends no data to any third party; it only records order ids in its own tables and filters your admin Orders listing.
