# Smart Store onboarding (`ss_onboarding`)

**DDEV:** The runnable site is `smart-store-project/`. Composer installs `smartstore/smart_store` from Packagist/GitHub, so new profile modules are not visible until you sync:

```bash
./scripts/sync-ss-onboarding.sh
ddev drush cr
```

Enable after site install (not enabled by profile default):

```bash
drush en ss_onboarding -y
drush cr
```

Admin UI: `/admin/commerce/onboarding`

### Product catalog (single CSV)

Download **product_catalog.csv**. Each row includes `record_type`: `category`, `brand`, `attribute_value`, `product`, or `variation`. Fill only columns that apply; link rows with matching `external_id` values. Products need a **Store** row (`store_external_id`). Use **Validate** before **Test** or **Onboard**.

Drush import (after staging CSV paths via UI or custom state):

```bash
drush migrate:import --group=smart_store_onboarding --update
drush migrate:status --group=smart_store_onboarding
```

Optional modules `commerce_stock_field` and `commerce_stock_local` are required dependencies; variation `field_stock_level` is installed with this module.

After enabling on an existing site: `drush updb -y` (applies dependency cleanup update).

Local/kernel tests may set `$settings['ss_onboarding_allow_template_source'] = TRUE;` in `settings.php`; production imports require staged CSVs from the onboarding UI.