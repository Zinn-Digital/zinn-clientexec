<?php
/**
 * ClientExec server plugin: sell Zinn Digital® hosting from a ClientExec shop.
 *
 * Does what the WHMCS, HostBill and Blesta modules do, through the same public API: create a
 * client account and a site on an order, suspend, unsuspend, cancel (delete), with a real
 * connection test. Every call is a documented endpoint any reseller can make with their own
 * API key; nothing here needs privileged access.
 *
 * Install: copy the `zinn` folder to `plugins/server/zinn/` in the ClientExec root.
 *
 * @package Zinn\ClientExec
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

require_once dirname(__FILE__) . '/lib/ZinnClientExecClient.php';
require_once 'modules/admin/models/ServerPlugin.php';

class PluginZinn extends ServerPlugin
{
    public $features = [
        'packageName' => true,
        'testConnection' => true,
        'showNameservers' => false,
        'directlink' => false,
    ];

    /**
     * @return array<string,array<string,mixed>>
     */
    public function getVariables()
    {
        return [
            lang('Name') => [
                'type' => 'hidden',
                'description' => lang('Used By ClientExec to show the plugin name'),
                'value' => 'Zinn',
            ],
            lang('Description') => [
                'type' => 'hidden',
                'description' => lang('Description viewable by admin in server settings'),
                'value' => 'Sell Zinn Digital® hosting through the Zinn reseller API.',
            ],
            lang('API address') => [
                'type' => 'text',
                'description' => lang('Defaults to https://api.clientsitepanel.com'),
                'value' => 'https://api.clientsitepanel.com',
            ],
            lang('API key') => [
                'type' => 'password',
                'description' => lang('Your Zinn API key (stored encrypted).'),
                'value' => '',
                'encryptable' => true,
            ],
            lang('Actions') => [
                'type' => 'hidden',
                'description' => lang('Current actions that are active for this plugin per server'),
                'value' => 'Create,Delete,Suspend,UnSuspend,MoveRegion',
            ],
            lang('package_vars_values') => [
                'type' => 'hidden',
                'description' => lang('Hosting account parameters'),
                'value' => [
                    'plan_code' => ['type' => 'text', 'label' => 'Zinn plan code', 'description' => lang('A plan code from GET /v1/reseller/prices.'), 'value' => ''],
                    'billing_interval' => ['type' => 'text', 'label' => 'Billing interval', 'description' => lang('monthly or yearly.'), 'value' => 'monthly'],
                    'product_line' => ['type' => 'text', 'label' => 'Product line', 'description' => lang('mainstream or footprint_free.'), 'value' => 'mainstream'],
                    'stack_type' => ['type' => 'text', 'label' => 'Stack', 'description' => lang('wordpress, php, static or node.'), 'value' => 'wordpress'],
                    'application' => ['type' => 'text', 'label' => 'Application', 'description' => lang('Optional application to install.'), 'value' => ''],
                    'php_version' => ['type' => 'text', 'label' => 'PHP version', 'description' => lang('Optional, for example 8.3.'), 'value' => ''],
                    // P7-231: Footprint-Free only; empty = chosen for you, never "none" (Q084).
                    'cdn_vendor' => ['type' => 'text', 'label' => 'CDN network', 'description' => lang('Footprint-Free only. A CDN network code (your Zinn dashboard lists them by name); empty means chosen for you.'), 'value' => ''],
                    'dns_vendor' => ['type' => 'text', 'label' => 'DNS network', 'description' => lang('Footprint-Free only. A DNS network code; empty means chosen for you.'), 'value' => ''],
                    'cdn_tier' => ['type' => 'text', 'label' => 'CDN tier', 'description' => lang('Optional, not on Footprint-Free: off or premium. Empty means the line default.'), 'value' => ''],
                    // P7-230: not on Footprint-Free (no region choice there); empty = any region.
                    'region' => ['type' => 'text', 'label' => 'Region', 'description' => lang('Optional, not on Footprint-Free: a region code such as eu-de (GET /v1/catalog/app/regions lists those with room). Empty means any region.'), 'value' => ''],
                    // P7-230: "Move region" moves a site to this package's Region. A paid move (the
                    // second in 12 months) is added to YOUR statement at wholesale, so it only
                    // starts when this is yes; otherwise the button states the amount and stops.
                    'region_move_paid' => ['type' => 'text', 'label' => 'Allow paid region moves', 'description' => lang('yes or no. A site\'s first region move in 12 months is free; a later one adds the wholesale move fee to your Zinn statement (your client is not charged). With no, Move region states the amount and moves nothing.'), 'value' => 'no'],
                ],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $args
     */
    public function validateCredentials($args)
    {
    }

    /**
     * Buttons ClientExec shows on the package: Create until a site exists, then Suspend or UnSuspend, and Delete.
     *
     * @param object $userPackage
     * @return array<int,string>
     */
    public function getAvailableActions($userPackage)
    {
        $args = $this->buildParams($userPackage);
        $site = trim((string) ($args['package']['username'] ?? ''));
        if ($site === '') {
            return ['Create'];
        }
        try {
            $row = $this->apiClient($args)->get('/v1/reseller/services/' . rawurlencode($site), []);
        } catch (Throwable $e) {
            return ['Create'];
        }
        $buttons = self::actionsForStatus($row['status'] ?? null);
        // P7-230: offered on a running site whose package names a region; the press decides
        // (already there, a full city, a paid move the package does not allow) and says why.
        $region = trim((string) (((array) ($args['package']['variables'] ?? []))['region'] ?? ''));
        if (($row['status'] ?? null) === 'active' && $region !== '') {
            $buttons[] = 'MoveRegion';
        }
        return $buttons;
    }

    /**
     * The buttons for each site status the platform can return (`SiteStatus` in
     * openapi/openapi.yaml), P7-232.
     *
     * ⛔⛔ An unknown status offers no Suspend or UnSuspend: before this map every status except
     * `suspended` was treated as running, so a quarantined or failed site offered Suspend, and a
     * `paused` state the platform never had (the owner dropped plan pause, [A222]) offered
     * UnSuspend. `integrations/tests/SiteStatusMapTest.php` reads the enum from the spec and
     * fails when it gains a value this map does not name. `restricted` and `quarantined` are
     * abuse-desk holds a billing panel cannot release, so they offer neither button.
     */
    public const SITE_STATUS_ACTIONS = [
        'pending' => [],
        'provisioning' => [],
        'active' => ['Suspend'],
        'restricted' => [],
        'suspended' => ['UnSuspend'],
        'quarantined' => [],
        'failed' => [],
        'deleting' => [],
        'deleted' => [],
    ];

    /**
     * @param mixed $status The `status` field of a service row.
     * @return array<int,string>
     */
    public static function actionsForStatus($status): array
    {
        $status = is_string($status) ? $status : '';
        $buttons = self::SITE_STATUS_ACTIONS[$status] ?? [];
        if ($status === 'deleting' || $status === 'deleted') {
            return $buttons;
        }
        $buttons[] = 'Delete';
        return $buttons;
    }

    public function doDelete($args)
    {
        $userPackage = new UserPackage($args['userPackageId']);
        $this->delete($this->buildParams($userPackage));
        return $userPackage->getCustomField('Domain Name') . ' has been deleted.';
    }

    public function doCreate($args)
    {
        $userPackage = new UserPackage($args['userPackageId']);
        $this->create($this->buildParams($userPackage));
        return $userPackage->getCustomField('Domain Name') . ' has been created.';
    }

    public function doSuspend($args)
    {
        $userPackage = new UserPackage($args['userPackageId']);
        $this->suspend($this->buildParams($userPackage));
        return $userPackage->getCustomField('Domain Name') . ' has been suspended.';
    }

    public function doUnSuspend($args)
    {
        $userPackage = new UserPackage($args['userPackageId']);
        $this->unsuspend($this->buildParams($userPackage));
        return $userPackage->getCustomField('Domain Name') . ' has been unsuspended.';
    }

    /**
     * P7-230: "Move region": move the site to its package's Region, or say plainly why not.
     */
    public function doMoveRegion($args)
    {
        $userPackage = new UserPackage($args['userPackageId']);
        return $this->moveRegion($this->buildParams($userPackage));
    }

    /**
     * @param array<string,mixed> $args
     */
    public function moveRegion($args): string
    {
        $meta = (array) ($args['package']['variables'] ?? []);
        $plan = $this->apiClient($args)->moveToRegion(
            'clientexec',
            $this->requireSiteId($args),
            (string) ($meta['region'] ?? ''),
            strtolower(trim((string) ($meta['region_move_paid'] ?? ''))) === 'yes'
        );
        if ($plan['action'] === 'refuse') {
            throw new CE_Exception($plan['message']);
        }
        return $plan['action'] === 'move'
            ? $plan['message'] . ' The move has started; the site keeps serving visitors until it finishes.'
            : $plan['message'];
    }

    public function unsuspend($args)
    {
        $this->apiClient($args)->post(
            '/v1/reseller/services/' . rawurlencode($this->requireSiteId($args)) . '/unsuspend',
            []
        );
    }

    public function suspend($args)
    {
        $this->apiClient($args)->post(
            '/v1/reseller/services/' . rawurlencode($this->requireSiteId($args)) . '/suspend',
            ['reason' => 'ClientExec package #' . ($args['package']['id'] ?? '')]
        );
    }

    /**
     * Cancel = delete the site, confirmed by its domain as read back from the platform.
     *
     * @param array<string,mixed> $args
     */
    public function delete($args)
    {
        $site = $this->requireSiteId($args);
        $client = $this->apiClient($args);
        try {
            $row = $client->get('/v1/reseller/services/' . rawurlencode($site), []);
        } catch (Throwable $e) {
            if ((int) $e->getCode() === 404) {
                return; // already gone
            }
            throw $e;
        }
        $domain = trim((string) ($row['primary_domain'] ?? ''));
        if ($domain === '') {
            throw new CE_Exception(
                'The hosting platform did not report this account\'s domain, so the deletion '
                . 'could not be confirmed. Nothing has been changed.'
            );
        }
        $client->delete('/v1/sites/' . rawurlencode($site), ['confirm_domain' => $domain]);
    }

    /**
     * @param array<string,mixed> $args
     */
    public function create($args)
    {
        $domain = self::formatDomain((string) ($args['package']['domain_name'] ?? ''));
        if ($domain === '' || strpos($domain, '.') === false) {
            throw new CE_Exception('A domain name is required to create a Zinn site.');
        }
        $client = $this->apiClient($args);
        $customerId = (int) ($args['customer']['id'] ?? 0);
        $org = $client->post(
            '/v1/orgs',
            ['type' => 'customer', 'name' => trim((string) ($args['customer']['company'] ?? '')) ?: ('ClientExec client ' . $customerId)],
            'clientexec-org-' . $customerId
        );
        if (empty($org['id'])) {
            throw new CE_Exception('The hosting platform did not return a client account.');
        }
        $meta = (array) ($args['package']['variables'] ?? []);
        $planCode = trim((string) ($meta['plan_code'] ?? ''));
        if ($planCode === '') {
            throw new CE_Exception(
                'This package has no Zinn plan code, so the order was not provisioned. Set '
                . '"plan_code" on the package to one of the plans from GET /v1/reseller/prices.'
            );
        }
        $plan = $client->post(
            '/v1/reseller/clients/' . rawurlencode((string) $org['id']) . '/plan',
            ['plan_code' => $planCode, 'interval' => trim((string) ($meta['billing_interval'] ?? '')) ?: 'monthly'],
            'clientexec-plan-' . $org['id'] . '-' . $planCode
        );
        if (trim((string) ($plan['subscription_id'] ?? '')) === '') {
            throw new CE_Exception('The hosting platform did not return a subscription for plan "' . $planCode . '".');
        }
        $site = $client->post(
            '/v1/sites',
            self::sitePayload($meta, (string) $org['id'], $domain, (string) $plan['subscription_id']),
            'clientexec-site-' . $customerId . '-' . $domain
        );
        if (empty($site['id'])) {
            throw new CE_Exception('The hosting platform did not return a site.');
        }
        $userPackage = new UserPackage((int) ($args['package']['id'] ?? 0));
        // ClientExec keeps the service identifier in the built-in 'User Name' field (as the cPanel plugin does).
        $userPackage->setCustomField('User Name', (string) $site['id']);
    }

    /**
     * @param array<string,string> $meta Package variables.
     * @return array<string,mixed>
     */
    public static function sitePayload(array $meta, string $orgId, string $domain, string $subscriptionId): array
    {
        $payload = [
            'org_id' => $orgId,
            'product_line' => trim((string) ($meta['product_line'] ?? '')) ?: 'mainstream',
            'primary_domain' => $domain,
            'name' => $domain,
            'stack_type' => trim((string) ($meta['stack_type'] ?? '')) ?: 'wordpress',
            // Without the subscription the site lands on no plan (no allowances, no invoice).
            'subscription_id' => $subscriptionId,
        ];
        foreach (['application', 'php_version'] as $optional) {
            if (trim((string) ($meta[$optional] ?? '')) !== '') {
                $payload[$optional] = trim((string) $meta[$optional]);
            }
        }
        // P7-231: a network choice only on Footprint-Free (a 422 on every other line), and
        // never a tier there: that line always has its CDN (Q084).
        $networkLine = $payload['product_line'] === 'footprint_free';
        // P7-230: a region only off Footprint-Free, which has no region choice (Q056); empty is
        // "any region". A region with no room today is refused at order, naming those that can.
        foreach ($networkLine ? ['cdn_vendor', 'dns_vendor'] : ['cdn_tier', 'region'] as $optional) {
            $value = trim((string) ($meta[$optional] ?? ''));
            if ($value !== '') {
                $payload[$optional] = $optional !== 'cdn_vendor' && $optional !== 'dns_vendor' ? strtolower($value) : $value;
            }
        }
        return $payload;
    }

    public static function formatDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        return (string) preg_replace('#^https?://|/.*$#i', '', $domain);
    }

    /**
     * @param array<string,mixed> $args
     */
    public function testConnection($args)
    {
        $client = $this->apiClient($args);
        $client->get('/v1/reseller/program');
        $client->get('/v1/api-keys/current');
        return true;
    }

    /**
     * @param array<string,mixed> $args
     */
    private function requireSiteId($args): string
    {
        $site = trim((string) ($args['package']['username'] ?? ''));
        if ($site === '') {
            throw new CE_Exception('This service has no Zinn site id, so there is nothing to act on.');
        }
        return $site;
    }

    /**
     * @param array<string,mixed> $args
     */
    protected function apiClient($args): ZinnClientExecClient
    {
        return new ZinnClientExecClient(
            (string) ($args['server']['variables']['plugin_zinn_API_address'] ?? ''),
            (string) ($args['server']['variables']['plugin_zinn_API_key'] ?? '')
        );
    }
}
