# CM-007–010: Commerce core

## Product price
The normal product Data/Price form has one tax-exclusive amount and one source currency. There is no second price input, gross-entry mode or new top-level price/tax menu. Use the existing Tax Class selection. Native tax rules, cart/checkout totals, payment currency behavior and shipping extensions are unchanged. Existing product.price remains the tax-exclusive base projection (four decimals). Source currency, amount and applied direct rate are stored in cm_price_* and captured on order product rows. Old products without a source are treated as base prices. Inherited variants inherit source; fixed variant overrides and options, discounts, subscriptions retain native base-currency contracts.

Product detail explains the stored source list price and applied rate (where foreign), converted list price, actual net unit price, applicable tax rates/totals and gross unit total, using the native destination/customer tax engine. Discounts, options, quantity, shipping and address changes are finalized by existing cart/checkout extensions. Rounding follows the existing monetary architecture, not a minor-unit accounting ledger.

## Rates — System / Localization / Currencies
The existing currency list shows the rate per unit in the store's base currency and the selected rate type. In the existing edit form, enter the rate directly (e.g. 1 USD = 40 TRY: enter 40). For a manual cross quote, select another currency with a valid rate; the rate is normalized to the store base at save time, not a permanently linked peg. The native reciprocal value for display currency is maintained internally. Base currency changes still require a reviewed data migration.

Each currency can be manual, TCMB forex buying/selling, TCMB cash (effective/banknote) buying/selling, or ECB reference. Only configured automatic currencies are refreshed. A positive known rate is required for a source price; inactive currencies with valid rates may be used for source pricing without enabling storefront currency selection. USD/EUR start inactive with no fabricated rate. Manual rates are never overwritten by automatic refresh. The existing currency page refresh button fetches configured automatic rates on demand. Provider XML, date, TLS and bounded positive rates are validated; failed groups retain last valid rates. The rate history and last successful check remain in DB.

The existing System / Settings automatic currency toggle is the master schedule switch (enabled on new installs; individual currencies start Manual). A local Docker rates worker runs every 15 minutes even without requests, checking due TCMB rates after 16:00 and ECB after 18:30 Europe/Istanbul. Once a group succeeds, it is not fetched again that day unless manually refreshed; failed groups retry on the next check. Production deployment must configure the CLI scheduler separately, using the installed application's user and file-cache configuration:
```bash
php /path/to/upload/system/commerce_cli.php rates
```
The CLI uses the installed config; it is not a public web route. Local Compose can be observed with `docker compose logs --tail=50 rates`. Real provider connectivity must be tested before production. No provider API keys required for these public published reference rates.

## Existing installation migration
Stop application traffic and scheduled workers, make and verify DB/file backups. Put reviewed code in place offline and run:
```bash
docker compose exec -T web php /var/www/html/system/commerce_cli.php migrate --backup-confirmed
```
Additive migration creates only missing price/rate fields, rate history and inactive currency definitions. Never run clean-install seeds on existing data. Development databases created with the earlier, unmerged PR's two-price/gross-input design are not supported as production upgrade origins; use a disposable reset or back up and manually reconcile those source prices before switching. If failure, remain offline and restore verified code/database backups together.

## Release verification
Stage release.zip, manifest.json, manifest.sig and separately trusted public.pem in DIR_STORAGE/commerce-release. Manifest JSON fields: product commerce_module, repository TeomanBas/Commerce_Module, stable version, sha256 of release.zip. Sign exact manifest bytes with independently held RSA SHA-256 key (openssl dgst -sha256 -sign key.pem -out manifest.sig manifest.json). Never include private signing key or GitHub token in repository or installed applications. Admin verifies archive hash and signature; no remote download, extraction or file replacement. Legal notices remain accessible via header/account navigation rather than footers.

CI checks direct price and rate calculation, provider fixtures, source/role permission checks, signature tampering, fresh installation, real product and currency saves, native quantity VAT, reset/reinstall and synthetic rate projection. External provider connectivity, payment callbacks, completed orders, variant overrides and actual old DB backup/restore require additional manual verification.
