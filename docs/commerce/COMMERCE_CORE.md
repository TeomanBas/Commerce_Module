# CM-007–010: Commerce core

Master product price input is base currency; nonempty (including zero) takes precedence over foreign input. The cm_price_* fields preserve source amount/currency, inclusive flag, reference tax percentage, and rate. Existing product.price remains net base currency, projected to four decimals. Legacy products and fixed variants retain net price; inherited variants inherit source. Options, fixed discounts and subscriptions retain the existing base-currency contract. Gross entry supports zero tax or one percentage rule. If reference tax rules change, review and re-save gross-priced products. Actual checkout tax depends on destination/customer. Base-currency changes require a reviewed data migration.

Cart and confirmation display net unit, net extended, tax extended and gross extended amounts. Example: 2 × 1000 net at 20% = 2000 net + 400 tax = 2400 gross, before discounts and shipping. Existing total extensions aggregate taxes, coupons and shipping. Order product rows capture source fields alongside the existing order amounts. Rounding remains the existing floating point/decimal architecture, not an accounting-grade minor-unit ledger.

Fresh install seeds inactive USD/EUR with zero unknown rates. Select TCMB or ECB, refresh, and enable display currencies only after a valid rate. Manual currency values are foreign units per base unit (USD 0.025 means TRY 40 per USD). Positive rates can be used for product pricing even when display is disabled. TLS/XML/date validation and transactional repricing preserve last valid values on failure. Rate history records provider/date. Auto-refresh is initially off; enable it after verifying provider connectivity. Configure the existing cron or schedule `docker compose exec -T web php /var/www/html/system/commerce_cli.php rates` at 16:35 Europe/Istanbul with retries. Checkout and payment routes use the base currency; preference remains display-only. Test payment initiation, callbacks, discounts, refunds, API orders, and rounding before production.

Flat shipping optional free threshold uses net subtotal before discounts, zero disables. Confirmation recalculates quote. Other built-in shipping methods are retained; external carrier API, labels, and desi are not implemented. Finance navigation is permission-aware. Existing roles remain unchanged; role templates fill checkboxes for review. Primary administrator group and grant permissions are protected.

## Existing installation migration
Stop application traffic and scheduled workers, make and verify DB/file backups. Put reviewed code in place offline and run twice if desired:
```bash
docker compose exec -T web php /var/www/html/system/commerce_cli.php migrate --backup-confirmed
```
Uses installed config, prefix and migration lock. Adds missing schema and inactive currency definitions only. Never run clean-install seeds on an existing DB. If failure, stay offline and review/restore backup. Rollback after use requires restoring code and DB together. Fresh installers use schema helper.

## Release verification
Stage release.zip, manifest.json, manifest.sig and separately trusted public.pem in DIR_STORAGE/commerce-release. Manifest JSON fields: product commerce_module, repository TeomanBas/Commerce_Module, stable version, sha256 of release.zip. Sign exact manifest bytes with independently held RSA SHA-256 key (openssl dgst -sha256 -sign key.pem -out manifest.sig manifest.json). Never include signing private key or GitHub token in repository or installed applications. The admin page verifies the archive hash and signature, reports newer/invalid/current/pending. Legacy web download/install remain forbidden; no remote fetch, extraction or file replacement. Private release distribution and automated deployment/rollback require actual infrastructure and keys. Legal notices remain accessible.

CI checks pure calculation, rate XML fixtures, signature tampering, clean install, repeatable migration and synthetic rate projection. Browser checkout, permission matrix, provider connectivity and payment gateway integration require additional testing.
