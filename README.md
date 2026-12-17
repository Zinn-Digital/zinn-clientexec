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
   - **API address**: `https://api.zinndigital.com`
   - **API key**: your Zinn® API key (stored encrypted).
3. On each package set the plugin variables it lists: `plan_code` (one of the plans from
   `GET /v1/reseller/prices`), optionally `billing_interval`, `product_line`, `stack_type`
   (defaults to `wordpress`), `application` and `php_version`. The plugin stores the site id in
   the service's built-in `User Name` field, so no custom field is needed.
4. Order one on a staging ClientExec first.

## The API key

Exactly **six** permissions, the plugin's own list in
[`zinn/api-permissions.json`](zinn/api-permissions.json) (every call it makes and what each
needs):

| Permission           | Why                                              |
| -------------------- | ------------------------------------------------ |
| `org.create`         | **Create a client account on the first order.**  |
| `sites.create`       | Provision a site.                                |
| `sites.view`         | Checked by the cancel call, with `sites.delete`. |
| `sites.delete`       | Cancel.                                          |
| `reseller.view`      | Test connection and read a service's state.      |
| `reseller.provision` | Suspend, release and set a client's plan.        |

⛔ Do not grant `reseller.manage` to an integration; `reseller.provision` is the key that exists
so you do not have to.

## Licence and author

GPL-2.0-or-later. Neil Lock — CEO, Zinn Digital® Ltd. <https://zinndigital.com>
