<?php
/**
 * @license GNU General Public License v2.0
 */
return [
    'pluginVersion' => 'v1.0.0',
    'pluginName' => 'zenX Order Archive',
    'pluginDescription' => 'Archive old orders out of the admin Orders list without deleting anything: archive/unarchive single or selected orders, bulk-archive by status and age with a preview count first, search the archive, optional auto-archive of old completed orders, and an audit log of every archive action. Archived orders keep all their data and can be restored to the list at any time.',
    'pluginAuthor' => 'zenX',
    'pluginId' => 0,
    'zcVersions' => ['v2.2.0', 'v2.2.1', 'v2.2.2'],
    'changelog' => 'v1.0.0 2026-12-13: initial release; 2026-12-14 vanilla-stock fix (still v1.0.0, never published): integer pluginId, DB_PREFIX/core-table constants with legacy-table adoption where the plugin owns tables, guarded optional dependencies, complete Install/Upgrade/Uninstall/Purge/External-services documentation',
    'pluginGroups' => [],
];
