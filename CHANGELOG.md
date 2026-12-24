# Changelog

Every release is tagged `v<version>` on this repository and published at the same version in
the Zinn catalogue (`GET https://api.zinndigital.com/v1/plugins/zinn-clientexec`). The code reports its
own version in `MODULE_VERSION`, stamped from that tag at build time.

Newest first. Dates are UTC.

## 2026-12-24

- `region` package variable (not on Footprint-Free, which has no region choice): a region code such as `eu-de`; empty is any region.
- `cdn_vendor`, `dns_vendor` (Footprint-Free only; empty is chosen for you) and `cdn_tier` (other lines) package variables.

## 2026-12-22

- Signed webhook receiver; unmapped status ids are refused.
- Each release ships this changelog.

## 2026-12-19

- Order SEO extras billed to the reseller.

## 2026-12-18

- The User-Agent carries the module release.

## 2026-12-08

- First release.
