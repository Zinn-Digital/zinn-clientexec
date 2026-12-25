# ClientExec plugin — Zinn Digital® hosting

A server plugin so a ClientExec shop can sell Zinn® hosting.

It does what the [WHMCS](../whmcs/), [HostBill](../hostbill/) and [Blesta](../blesta/) modules
do, through the same public endpoints: create a client account and a site on an order, suspend,
unsuspend, cancel, and a real connection test.

## Checked against ClientExec's own plugins

The plugin follows ClientExec's published server plugins, read on 2026-12-08:
[`clientexec/directadmin-server`](https://github.com/clientexec/directadmin-server) and
[`clientexec/cpanel-server`](https://github.com/clientexec/cpanel-server) (class `PluginXxx extends
ServerPlugin`, `getVariables()` with `Name`/`Description`/`Actions`/`package_vars_values`, settings
read as `$args['server']['variables']['plugin_zinn_<Setting_name>']`, `create`/`delete`/`suspend`/
`unsuspend`, the `doCreate`-style wrappers, `getAvailableActions($userPackage)`,
`testConnection($args)`). It is exercised by `integrations/tests/ClientExecPluginTest.php` with a
stub of that framework, not yet by a live ClientExec install: order one on a staging ClientExec
before you sell with it.

**Which buttons a package shows (P7-232).** Suspend only on a running site, Unsuspend only on
a suspended one; a site that is being set up, failed, or held by Zinn® (restricted or
quarantined) shows neither, because our abuse desk's holds are not released from a billing
panel. A status the plugin does not know shows neither as well, never Suspend.

## Install

1. Copy the `zinn` folder into `plugins/server/` in your ClientExec root, so the plugin lands at
   `plugins/server/zinn/PluginZinn.php`.
2. In ClientExec, go to **Settings → Plugins → Servers**, enable **Zinn** and add a server:
   - **API address**: `https://api.clientsitepanel.com`
   - **API key**: your Zinn® API key (stored encrypted).
3. On each package set the plugin variables it lists: `plan_code` (one of the plans from
   `GET /v1/reseller/prices`), optionally `billing_interval`, `product_line`, `stack_type`
   (defaults to `wordpress`), `application`, `php_version`, and (P7-231) `cdn_vendor`,
   `dns_vendor` and `cdn_tier`: Footprint-Free only: the CDN and DNS network the site goes on (empty is chosen for you, never none: that line always has a CDN; `GET /v1/sites/provider-options` lists them by real name); on other lines an optional CDN tier (`off` or `premium`). P7-230: on other lines an optional region code (`region`, e.g. `eu-de`; empty is any region; `GET /v1/catalog/app/regions` lists the regions with room today). Footprint-Free has no region choice. The plugin stores the site id in
   the service's built-in `User Name` field, so no custom field is needed.
4. Order one on a staging ClientExec first.

## The API key

Exactly **six** permissions, the plugin's own list in
[`zinn/api-permissions.json`](zinn/api-permissions.json) (every call it makes and what each
needs):

| Permission           | Why                                                          |
| -------------------- | ------------------------------------------------------------ |
| `org.create`         | **Create a client account on the first order.**              |
| `sites.create`       | Provision a site; start a region move.                       |
| `sites.view`         | The cancel call (with `sites.delete`); the region move read. |
| `sites.delete`       | Cancel.                                                      |
| `reseller.view`      | Test connection and read a service's state.                  |
| `reseller.provision` | Suspend, release and set a client's plan.                    |

⛔ Do not grant `reseller.manage` to an integration; `reseller.provision` is the key that exists
so you do not have to.

## Moving a site to another region (P7-230)

A running site on a package with a `region` offers **MoveRegion**: it moves the site to that
region (nothing when it already runs there). The first move of a site in 12 months is free; a
later one adds the wholesale move fee to your Zinn statement (your client is not charged), and
starts only when the package's `region_move_paid` is `yes`, otherwise the action states the amount
and moves nothing. A full city, a move already running or a Footprint-Free site is refused in plain
words before any write. Your webhook receives `site.region_moved` (`region`, `previous_region`)
once visitors are served from the new city.

## Webhooks + reconcile (P7-222)

Zinn tells ClientExec the moment a site changes (suspended, unsuspended, deleted, package changed),
so a hold placed on our side, or a suspend that finishes after the module call returned, reaches
ClientExec without waiting for a poll. A cron job corrects anything a delivery missed.

1. Copy `zinn-webhook-config.sample.php` to `zinn-webhook-config.php` in `plugins/server/zinn/` and fill in
   your database, the module's API address and key.
2. Subscribe your endpoint once with your reseller key:
   `POST https://api.clientsitepanel.com/v1/reseller/webhook-subscriptions` with
   `{"endpoint": "https://<your ClientExec host>/plugins/server/zinn/webhook.php"}`. The answer shows the signing secret
   ONCE: paste it into `secrets` (keep two there while you rotate). The platform sends a
   `reseller.webhook_verify` ping first; `webhook.php` answers it.
3. Every delivery is HMAC-SHA256 signed (`X-Zinn-Timestamp`, `X-Zinn-Signature`). A bad or
   older-than-5-minutes signature is refused with `401` and changes nothing; an event older than
   the last one applied to a service changes nothing.
4. Add the reconcile cron (it reads each Zinn service with
   `GET /v1/reseller/services/<site id>` and prints one line of counts):

   ```
   */15 * * * * php /path/to/clientexec/plugins/server/zinn/reconcile.php
   ```

**Verify for your install (ClientExec).** Table names are confirmed from ClientExec's own public
plugins (`domains`, `object_customField`, `customField` with `groupId` 2). ClientExec stores a
package status as a status ALIAS id, which differs per install, so the sample ships the four
`status_values` EMPTY and guesses nothing: fill them from your own status aliases, and check the
custom field name (`User Name`) holds the Zinn site id. Until they are filled, a delivery or a
reconcile that needs a status is refused (logged, nothing written), and a service whose current
status id is not in `status_values` is never changed. The reconcile line counts these as
`skipped (status not configured)`.

## Licence and author

GPL-2.0-or-later. Neil Lock — CEO, Zinn Digital® Ltd. <https://zinndigital.com>
