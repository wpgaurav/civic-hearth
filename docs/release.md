# Release and demo

The store offer is Civic Hearth, product 1189180, variation 164. It is a free, one-time, digital lifetime download with unlimited update activations. Resolve its current metadata live before every release.

Build both packages with `python3 distribution/build.py --channel all`. The clean package is for WordPress.org submission; the licensed package belongs to the FluentCart updater. Upload the licensed package through the store's configured R2 driver and read it back by checksum before selecting its download row in `license_settings`.

The demo is https://demo.gatilab.com/civic-hearth/ on the shared demo network. It uses the actual theme, native patterns, menus, widgets, search, service information pages, news, and an examples page. Search indexing is discouraged. `scripts/demo-content.php` checks the exact target and ownership marker before creating or updating its own content. It stores object IDs for safe retries.

Release checks include clean-theme coding standards, PHP lint, native block validation, theme.json validation, Theme Check, package tree and checksum checks, a real licensed update response, a package download, and a WordPress theme-upgrade test in an isolated local installation. Keep credentials, license keys, activation hashes, and signed storage URLs out of logs and git.

For rollback, preserve the existing updater row and metadata before subsequent releases. Restore only the previous product version and selected download row if a later release fails. Do not restore the demo network database to roll back one site.

## 1.0.1 (2026-12-01)

Updates without a license, store build only. Every site sees new versions; without an active key the update entry has an empty package and "Activate your Civic Hearth license to update", and installs (bulk, single, Ajax, WP-CLI) stop with that message. The public lookup sends only the product id and installed version, cached in `civic_hearth_release` for 4 hours.

- Commit `4f9282b`, tag `v1.0.1`, GitHub release assets downloaded back by hash.
- Licensed package `civic-hearth-1.0.1-licensed.zip`: 208,592 bytes, sha256 `a7423f366c1b4d6395212c724672541bc2f6a62e412bc0384486bb109251aff1`. Clean package `civic-hearth-1.0.1.zip`: 202,228 bytes, sha256 `8bd2446361cae990da67d0064098759a6d02c8b6aa13ab1c152f305bee849541`.
- Store download row 665 (R2, read back by hash) is the updater file; row 542 (1.0.0) kept for rollback. Prior updater state and changelog: `~/tmp/civic-hearth-shop-before-1.0.1.json` on the shop. An unlicensed lookup returns 1.0.1 with an empty package.
- Verified on the local `gt-theme-updater-verification` site with the licensed build at version 0.9.0, no key (site restored to Osmium afterwards): Themes details line, Dashboard > Updates row script, `Theme_Upgrader` and `wp theme update` refusal with the license message, auto-update off, license screen "Latest version 1.0.0 · Activate your license to update."
- Demo site 22 runs 1.0.1; backup `~/demo-backups/civic-hearth-theme-before-1.0.1.tar.gz` on the demo host; Cloudflare purged.
- Licensed real update 1.0.0 to 1.0.1 passed (2026-12-01) on the local `gt-theme-updater-verification` site with internal QA license 268 (lifetime variation 164; no customer, order or email): activation and check, native offer with an off-site R2 package, download of 208,592 bytes matching the licensed sha256 above, `Theme_Upgrader` with theme mods unchanged, no further offer afterwards. The site was deactivated, license 268 left **disabled** (0 activations) for future releases, and the local site switched back to Osmium with Civic Hearth removed.
- Not run: WPCS and Theme Check (phpcs not installed locally; PHP lint passed).
- Rollback: restore `license_settings` and `_fluent_sl_changelog` from the backup JSON (version 1.0.0, file 542); untar the demo backup.
