# Brand and hosted services policy

Cloudlog is open source under the [MIT License](LICENSE). That licence governs the **source code**. It does **not** grant permission to use the **Cloudlog** name, logos, or other branding, and it does **not** grant access to **Magicbug** hosted services that the official application uses by default.

This policy is for anyone who forks the repository, ships a modified build, or redistributes binaries. Read it before you publish a derivative project.

## Brand and naming

The names **Cloudlog**, **cloudlog.org**, **docs.cloudlog.org**, and Cloudlog logos and visual identity are used to identify the official project maintained by Peter Goodhall (MM9SQL) and published under the [magicbug/Cloudlog](https://github.com/magicbug/Cloudlog) repository. We do not claim every mark is registered in every jurisdiction; regardless, **you must not imply that your fork or modified distribution is official Cloudlog**.

If you publish a fork or modified distribution of this codebase (source or binaries), you **must**:

1. **Not use "Cloudlog" (or confusingly similar spelling) in the product name, package name, installer title, repository name, domain name, social accounts, or marketing.** Choose a clearly distinct name.
2. **Not use Cloudlog logos, icons, screenshots presented as your brand, or other branding that suggests endorsement by Magicbug or the official Cloudlog project.**
3. **State plainly that your project is independent and unofficial**, for example in your README and about dialog: it is **not** affiliated with, sponsored by, or supported by Magicbug or the official Cloudlog project, unless we have agreed otherwise in writing.

Forking on GitHub for private development, or contributing changes back via pull request, is fine. This policy applies when you **distribute** software (or a network service built from it) to others under your own name.

Compliance with the MIT License is separate from this policy. You must satisfy both (including retaining copyright notices where required).

## Hosted services (not part of the licence)

The official Cloudlog application connects to infrastructure operated for the Cloudlog project. **Forks and modified distributions are not permitted to use these services.** They are provided for official builds and registered operators, not for third-party redistributions.

Unless Magicbug gives you **written permission**, you must **not** configure a derivative application to use (including default URLs, hard-coded endpoints, or settings pre-filled for operators):

### CDN and data feeds (`cdn.cloudlog.org`)

| Service | Default URL (official app) | Where configured |
| -------- | --------------------------- | ---------------- |
| Club Log CTY fallback (DXCC and exceptions) | `https://cdn.cloudlog.org/clublogxml.gz` | `application/controllers/Update.php` (used when Club Log download fails) |
| DXpedition list (NG3K feed) | `https://cdn.cloudlog.org/read_ng3k_dxped_list.php` | Default `dxped_url` in `application/migrations/177_add_dxped_url_option.php`; fetched via `application/helpers/outbound_url_helper.php` |

Server-side fetches for `dxped_url` are restricted to HTTPS hosts on an allowlist that includes `cdn.cloudlog.org`, `cloudlog.org`, and `www.cloudlog.org` (`application/helpers/outbound_url_helper.php`). Derivative builds must not ship with those defaults or encourage use of Magicbug CDN endpoints.

### Real-time WebSocket services

| Service | Default URL (official app) | Where configured |
| -------- | --------------------------- | ---------------- |
| DX Cluster live feed | `wss://dxc.cloudlog.org` | `application/views/dxcluster/index.php`, `application/views/dxcluster/bandmap.php`, `application/views/qso/index.php` |
| Winkey / CAT relay | `wss://relay.cloudlog.org/` | `application/views/interface_assets/footer.php`, `application/controllers/Qso.php`, `application/views/qso/index.php` (placeholder) |
| Remote operation (WebRTC) | `wss://relay.cloudlog.org/ws-webrtc` | `assets/js/remote-operation.js`, `application/views/qso/components/remoteoperationsettings.php` (placeholder) |

### Website, documentation, and project links

| Service | URL (official app) | Where used |
| -------- | ------------------- | ---------- |
| Project website | `https://cloudlog.org` | `README.md` |
| Operator documentation | `https://docs.cloudlog.org/` (and paths such as `/guide/adif/`, `/guide/winkey/`, `/guide/radios/`, `/guide/search/`, `/Installing-Cloudlog-with-Docker/`) | `application/views/interface_assets/header.php`, language packs, views under `application/views/` |
| Community forum | `https://github.com/magicbug/Cloudlog/discussions` | `application/views/interface_assets/header.php`, `README.md` |
| Source repository | `https://github.com/magicbug/Cloudlog` | `README.md`, public widgets (`application/views/widgets/`, `application/views/station_diary/public_index.php`) |

These links are appropriate for the **official** project. Derivative distributions must replace them in the UI and docs so users are not directed to official Magicbug support or branding as if your build were Cloudlog.

### Commercial hosting

Magicbug offers managed Cloudlog hosting via [magicbug.co.uk](https://magicbug.co.uk) (`README.md`). That service is for the official product; do not present third-party forks or hosts as part of or endorsed by that offering.

### Official release checks

The version dialog can load release notes from the GitHub Releases API: `https://api.github.com/repos/magicbug/Cloudlog/releases` (`application/views/version_dialog/index.php`). A derivative must **not** present those releases as updates for your own build. Point update checks at **your** repository and release artefacts, or disable the feature.

### Outbound identification

Some integrations append `(+https://github.com/magicbug/Cloudlog)` to the HTTP user agent (`application/models/Logbook_model.php`). Derivative software must not identify itself to third-party services as the official Cloudlog project unless you are running an unmodified official build.

## What you should do instead

1. **CDN and reference data:** Download DXCC, Club Log, and DXpedition data from the primary sources (for example Club Log) or from feeds you operate. Remove the `cdn.cloudlog.org` fallback and change the default `dxped_url` before you ship.
2. **DX Cluster:** Run your own cluster cache and WebSocket relay, or integrate with a third-party service that permits your use. Replace hard-coded `wss://dxc.cloudlog.org` with your endpoint or make it fully operator-configurable with no Magicbug default.
3. **Winkey and remote operation:** Run your own relay server, or disable these features until operators configure their own `wss://` URL. Replace defaults and placeholders that point at `relay.cloudlog.org`.
4. **Help and support:** Host your own documentation and support links. State clearly how operators reach **you**, not the official Cloudlog forum or docs, for your distribution.
5. **Branding:** Rename the application, replace icons and "Powered by Cloudlog" attribution on public pages, and update the user agent string if your build contacts external APIs.
6. **Updates:** Wire the version dialog to your fork's GitHub releases, or turn release-note fetching off.

Shipping a build that still defaults to Cloudlog URLs or branding is not acceptable, even if operators can change settings manually.

## Questions

For permission requests or clarification about this policy, use the official support channels described in [README.md](README.md): [GitHub Discussions](https://github.com/magicbug/Cloudlog/discussions) for general setup help, or [peter@magicbug.co.uk](mailto:peter@magicbug.co.uk) for security reports. This document is not legal advice.

---

Copyright © 2026 Peter Goodhall (MM9SQL). See [LICENSE](LICENSE) for software licensing terms.