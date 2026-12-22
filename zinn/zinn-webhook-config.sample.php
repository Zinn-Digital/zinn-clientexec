<?php
/**
 * P7-222: copy to zinn-webhook-config.php (keep it out of the web root's listing and of
 * version control) and fill in. Read by webhook.php and reconcile.php.
 */

return [
    // The signing secret(s) shown ONCE when you subscribed the webhook; two while you rotate.
    'secrets' => ['whsec_paste_yours_here'],
    // Your ClientExec database (the one in its own configuration file).
    'db_dsn' => 'mysql:host=localhost;dbname=clientexec;charset=utf8mb4',
    'db_user' => '',
    'db_password' => '',
    // For reconcile.php: the same API address and key as the module.
    'api_address' => 'https://api.clientsitepanel.com',
    'api_key' => '',
    // How ClientExec keeps a Zinn service. Confirmed from ClientExec's public plugin code:
    // packages live in `domains` (status column `status`), custom fields in `object_customField`
    // (objectid, customFieldId, value) joined to `customField` (groupId 2 = package fields).
    // VERIFY FOR YOUR INSTALL: the field name 'User Name' (the field holding the Zinn site id).
    'find_sql' => "SELECT d.id, d.status, ocf.value AS username FROM domains d JOIN object_customField ocf ON ocf.objectid = d.id JOIN customField cf ON cf.id = ocf.customFieldId AND cf.groupId = 2 AND cf.name = 'User Name' WHERE ocf.value = :site",
    'all_sql' => "SELECT d.id, d.status, ocf.value AS username FROM domains d JOIN object_customField ocf ON ocf.objectid = d.id JOIN customField cf ON cf.id = ocf.customFieldId AND cf.groupId = 2 AND cf.name = 'User Name' WHERE ocf.value <> ''",
    'update_sql' => "UPDATE domains SET status = :status WHERE id = :id",
    // ClientExec status name => the id stored in domains.status.
    // VERIFY FOR YOUR INSTALL: ClientExec stores a status ALIAS id (its StatusAliasGateway maps
    // aliases onto PACKAGE_STATUS_PENDING/ACTIVE/SUSPENDED/CANCELLED), so the ids differ per
    // install. Fill each one from your own status aliases. Nothing is guessed: an empty value
    // means "not configured", and a delivery or the reconcile that would need it is REFUSED
    // (logged and skipped, nothing written). A service whose current id is not listed here is
    // never changed either.
    'status_values' => [
        'Pending' => defined('PACKAGE_STATUS_PENDING') ? (string) PACKAGE_STATUS_PENDING : '',
        'Active' => defined('PACKAGE_STATUS_ACTIVE') ? (string) PACKAGE_STATUS_ACTIVE : '',
        'Suspended' => defined('PACKAGE_STATUS_SUSPENDED') ? (string) PACKAGE_STATUS_SUSPENDED : '',
        'Cancelled' => defined('PACKAGE_STATUS_CANCELLED') ? (string) PACKAGE_STATUS_CANCELLED : '',
    ],
];
