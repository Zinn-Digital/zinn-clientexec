<?php
/**
 * P7-222 reconcile: run from cron (e.g. every 15 minutes: php plugins/server/zinn/reconcile.php). Reads every
 * Zinn service from the platform with GET /v1/reseller/services/<site id> and corrects the
 * ClientExec status of any whose webhook delivery never arrived. Prints one line of counts.
 *
 * @package Zinn\ClientExec
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

require_once __DIR__ . '/lib/ZinnClientExecClientPdoStore.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$zinnConfig = require __DIR__ . '/zinn-webhook-config.php';
$zinnStore = ZinnClientExecClientPdoStore::fromConfig($zinnConfig);
$zinnClient = new ZinnClientExecClient((string) $zinnConfig['api_address'], (string) $zinnConfig['api_key']);
$zinnCounts = ZinnClientExecClient::reconcileAll(
    $zinnStore->services(),
    static fn (string $site): array => $zinnClient->get('/v1/reseller/services/' . rawurlencode($site), []),
    $zinnStore,
    gmdate('Y-m-d\TH:i:s\Z')
);
printf(
    "zinn reconcile: checked %d, changed %d, unreadable %d, skipped (status not configured) %d\n",
    $zinnCounts['checked'],
    $zinnCounts['changed'],
    $zinnCounts['failed'],
    $zinnCounts['skipped']
);
exit($zinnCounts['failed'] > 0 ? 1 : 0);
