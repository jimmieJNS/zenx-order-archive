# zenX Order Archive

Archive old orders out of the Zen Cart admin Orders list **without deleting
anything**. Archiving only records the order id in the plugin's own table;
the order, its items, totals and status history are untouched, and any
archived order can be restored to the list at any time.

## Features

- **Tools → Order Archive** admin page with Active / Archived tabs,
  search by order number or customer name/email, and status filter.
- Archive or restore selected orders (with an optional note).
- **Bulk archive** by status + purchased-before date, with a preview
  count before anything happens.
- Archived orders are hidden from the stock admin Orders listing
  (via the `NOTIFY_ADMIN_ORDERS_SEARCH_PARMS` observer — no core files
  changed). "Show archived in this list" link on the Orders page, or
  open a specific order, to see them anyway.
- Optional **auto-archive**: orders with chosen statuses older than N
  days are archived when the Orders list or the plugin page is opened.
  Off by default.
- Audit log of every archive / restore / bulk / settings change.
- Uninstall keeps the archive data.

## Install

Copy `JnsOrderArchive/v1.0.0` into `zc_plugins/JnsOrderArchive/v1.0.0`,
then install from Admin → Modules → Plugin Manager. Grant the
"Order Archive" page to admin profiles that should use it
(Superuser is granted automatically).

## License

GNU General Public License v2.0. See LICENSE.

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
