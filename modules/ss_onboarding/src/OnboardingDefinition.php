<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Core\Url;

/**
 * Central definitions for onboarding migrations, templates, and CSV schemas.
 */
final class OnboardingDefinition {

  public const STORE_MODE_SINGLE = 'single';

  public const STORE_MODE_MULTIPLE = 'multiple';

  public const STORE_MODE_FRANCHISE = 'franchise';

  /**
   * Upload sections shown per store architecture.
   */
  public const STORE_MODE_SECTIONS = [
    self::STORE_MODE_SINGLE => [
      'users',
      'product_catalog',
      'customer_profiles',
      'promotions',
      'coupons',
      'orders',
      'order_items',
      'carts',
    ],
    self::STORE_MODE_MULTIPLE => [
      'store',
      'users',
      'product_catalog',
      'customer_profiles',
      'promotions',
      'coupons',
      'orders',
      'order_items',
      'carts',
    ],
    self::STORE_MODE_FRANCHISE => [
      'store',
      'users',
      'product_catalog',
      'customer_profiles',
      'promotions',
      'coupons',
      'orders',
      'order_items',
      'carts',
    ],
  ];

  /**
   * Internal migration order for catalog entities (split from unified CSV).
   */
  public const PRODUCT_SECTION_ORDER = [
    'categories',
    'brands',
    'attribute_values',
    'products',
    'variations',
  ];

  /**
   * Form upload keys in display order.
   */
  public const UPLOAD_SECTION_ORDER = [
    'store',
    'users',
    'product_catalog',
    'customer_profiles',
    'promotions',
    'coupons',
    'orders',
    'order_items',
    'carts',
  ];

  /**
   * record_type value in unified CSV => internal section key.
   */
  public const PRODUCT_RECORD_TYPE_MAP = [
    'category' => 'categories',
    'brand' => 'brands',
    'attribute_value' => 'attribute_values',
    'product' => 'products',
    'variation' => 'variations',
  ];

  /**
   * All columns in the unified product catalog template (sparse rows).
   */
  public const PRODUCT_UNIFIED_HEADERS = [
    'record_type',
    'external_id',
    'name',
    'parent_external_id',
    'popular',
    'image_url',
    'attribute_id',
    'color_code',
    'bundle',
    'title',
    'status',
    'store_external_id',
    'body',
    'featured',
    'short_description',
    'brand_external_id',
    'categories_external_ids',
    'path_alias',
    'product_external_id',
    'sku',
    'price_number',
    'price_currency',
    'attribute_color_external_id',
    'attribute_size_external_id',
    'stock_level',
  ];

  /**
   * Ordered migration plugin IDs.
   */
  public const MIGRATION_ORDER = [
    'ss_onboarding_store',
    'ss_onboarding_categories',
    'ss_onboarding_brands',
    'ss_onboarding_attribute_values',
    'ss_onboarding_products',
    'ss_onboarding_variations',
    'ss_onboarding_users',
    'ss_onboarding_customer_profiles',
    'ss_onboarding_promotions',
    'ss_onboarding_coupons',
    'ss_onboarding_orders',
    'ss_onboarding_order_items',
    'ss_onboarding_carts',
  ];

  /**
   * Maps form section keys to migration IDs and CSV schemas.
   */
  public const SECTIONS = [
    'store' => [
      'migration' => 'ss_onboarding_store',
      'label' => 'Store',
      'description' => 'Your online Commerce store (currency, contact email, address).',
      'required' => ['external_id', 'name', 'mail', 'default_currency'],
      'headers' => ['external_id', 'name', 'mail', 'default_currency', 'timezone', 'country_code', 'administrative_area', 'locality', 'postal_code', 'address_line1', 'address_line2', 'is_default'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Stable ID (e.g. store_main). Referenced by products and orders.'],
        ['name' => 'name', 'required' => TRUE, 'hint' => 'Store name shown in admin and receipts.'],
        ['name' => 'mail', 'required' => TRUE, 'hint' => 'Store contact email.'],
        ['name' => 'default_currency', 'required' => TRUE, 'hint' => 'ISO currency code (USD, INR, EUR).'],
        ['name' => 'timezone', 'required' => FALSE, 'hint' => 'PHP timezone; defaults to UTC if empty.'],
        ['name' => 'country_code', 'required' => FALSE, 'hint' => 'Two-letter country for address.'],
        ['name' => 'administrative_area', 'required' => FALSE, 'hint' => 'State/province.'],
        ['name' => 'locality', 'required' => FALSE, 'hint' => 'City.'],
        ['name' => 'postal_code', 'required' => FALSE, 'hint' => 'Postal/ZIP code.'],
        ['name' => 'address_line1', 'required' => FALSE, 'hint' => 'Street address.'],
        ['name' => 'address_line2', 'required' => FALSE, 'hint' => 'Address line 2.'],
        ['name' => 'is_default', 'required' => FALSE, 'hint' => '1/0, yes/no — mark as default store.'],
      ],
    ],
    'product_catalog' => [
      'label' => 'Product catalog',
      'description' => 'Single CSV with one row per category, brand, attribute, product, or variation.',
      'unified' => TRUE,
      'field_reference' => [
        ['type' => 'category', 'required' => 'external_id, name', 'optional' => 'parent_external_id, popular, image_url'],
        ['type' => 'brand', 'required' => 'external_id, name', 'optional' => 'image_url'],
        ['type' => 'attribute_value', 'required' => 'external_id, attribute_id, name', 'optional' => 'color_code'],
        ['type' => 'product', 'required' => 'external_id, bundle, title, store_external_id', 'optional' => 'status, body, featured, short_description, brand_external_id, categories_external_ids, image_url, path_alias'],
        ['type' => 'variation', 'required' => 'external_id, product_external_id, bundle, sku, price_number, price_currency, stock_level', 'optional' => 'title, status, image_url, attribute_color_external_id, attribute_size_external_id'],
      ],
    ],
    'categories' => [
      'migration' => 'ss_onboarding_categories',
      'internal' => TRUE,
      'label' => 'Categories',
      'required' => ['external_id', 'name'],
      'headers' => ['external_id', 'name', 'parent_external_id', 'popular', 'image_url'],
    ],
    'brands' => [
      'migration' => 'ss_onboarding_brands',
      'internal' => TRUE,
      'label' => 'Brands',
      'required' => ['external_id', 'name'],
      'headers' => ['external_id', 'name', 'image_url'],
    ],
    'attribute_values' => [
      'migration' => 'ss_onboarding_attribute_values',
      'internal' => TRUE,
      'label' => 'Attribute values',
      'required' => ['external_id', 'attribute_id', 'name'],
      'headers' => ['external_id', 'attribute_id', 'name', 'color_code'],
    ],
    'products' => [
      'migration' => 'ss_onboarding_products',
      'internal' => TRUE,
      'label' => 'Products',
      'required' => ['external_id', 'bundle', 'title', 'store_external_id'],
      'headers' => ['external_id', 'bundle', 'title', 'status', 'store_external_id', 'body', 'featured', 'short_description', 'brand_external_id', 'categories_external_ids', 'image_url', 'path_alias'],
    ],
    'variations' => [
      'migration' => 'ss_onboarding_variations',
      'internal' => TRUE,
      'label' => 'Variations',
      'required' => ['external_id', 'product_external_id', 'bundle', 'sku', 'price_number', 'price_currency', 'stock_level'],
      'headers' => ['external_id', 'product_external_id', 'bundle', 'sku', 'title', 'status', 'price_number', 'price_currency', 'attribute_color_external_id', 'attribute_size_external_id', 'image_url', 'stock_level'],
    ],
    'users' => [
      'migration' => 'ss_onboarding_users',
      'label' => 'Users',
      'description' => 'Customer and staff accounts (roles pipe-separated).',
      'required' => ['external_id', 'email', 'username'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Unique user ID for profiles and orders.'],
        ['name' => 'email', 'required' => TRUE, 'hint' => 'Login email.'],
        ['name' => 'username', 'required' => TRUE, 'hint' => 'Drupal username (required).'],
        ['name' => 'password', 'required' => FALSE, 'hint' => 'Plain password; empty forces a random password (reset required).'],
        ['name' => 'roles', 'required' => FALSE, 'hint' => 'Pipe-separated role machine names (customer|store_manager).'],
        ['name' => 'contact_number', 'required' => FALSE, 'hint' => 'Phone for field_contact_number.'],
      ],
    ],
    'customer_profiles' => [
      'migration' => 'ss_onboarding_customer_profiles',
      'label' => 'Customer profiles',
      'description' => 'Billing/shipping profile per customer user.',
      'required' => ['external_id', 'user_external_id', 'country_code', 'address_line1'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Unique profile ID.'],
        ['name' => 'user_external_id', 'required' => TRUE, 'hint' => 'Users CSV external_id.'],
        ['name' => 'country_code', 'required' => TRUE, 'hint' => 'Two-letter country.'],
        ['name' => 'address_line1', 'required' => TRUE, 'hint' => 'Street address.'],
        ['name' => 'administrative_area', 'required' => FALSE, 'hint' => 'State/province.'],
        ['name' => 'locality', 'required' => FALSE, 'hint' => 'City.'],
        ['name' => 'postal_code', 'required' => FALSE, 'hint' => 'Postal code.'],
        ['name' => 'address_line2', 'required' => FALSE, 'hint' => 'Address line 2.'],
        ['name' => 'given_name', 'required' => FALSE, 'hint' => 'First name.'],
        ['name' => 'family_name', 'required' => FALSE, 'hint' => 'Last name.'],
        ['name' => 'organization', 'required' => FALSE, 'hint' => 'Company name.'],
        ['name' => 'tax_number_type', 'required' => FALSE, 'hint' => 'Tax type (e.g. other, european_union_vat).'],
        ['name' => 'tax_number', 'required' => FALSE, 'hint' => 'Tax/VAT number.'],
      ],
    ],
    'promotions' => [
      'migration' => 'ss_onboarding_promotions',
      'label' => 'Promotions',
      'description' => 'Discounts; gift cards use offer_type gift_card_fixed.',
      'required' => ['external_id', 'name', 'offer_type'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Promotion ID for coupons CSV.'],
        ['name' => 'name', 'required' => TRUE, 'hint' => 'Promotion name.'],
        ['name' => 'status', 'required' => FALSE, 'hint' => '1/0 active.'],
        ['name' => 'offer_type', 'required' => TRUE, 'hint' => 'percentage, fixed_amount, or gift_card_fixed.'],
        ['name' => 'offer_value', 'required' => FALSE, 'hint' => 'Percent or amount number.'],
        ['name' => 'offer_currency', 'required' => FALSE, 'hint' => 'Currency for fixed/gift amounts.'],
        ['name' => 'store_external_id', 'required' => FALSE, 'hint' => 'Store CSV external_id.'],
      ],
    ],
    'coupons' => [
      'migration' => 'ss_onboarding_coupons',
      'label' => 'Coupons',
      'description' => 'Coupon codes linked to promotions.',
      'required' => ['external_id', 'promotion_external_id', 'code'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Unique coupon row ID.'],
        ['name' => 'promotion_external_id', 'required' => TRUE, 'hint' => 'Promotions CSV external_id.'],
        ['name' => 'code', 'required' => TRUE, 'hint' => 'Coupon code customers enter at checkout.'],
        ['name' => 'usage_limit', 'required' => FALSE, 'hint' => 'Max redemptions; empty = unlimited.'],
      ],
    ],
    'orders' => [
      'migration' => 'ss_onboarding_orders',
      'label' => 'Orders',
      'description' => 'Completed/canceled orders (no payment card data).',
      'required' => ['external_id', 'order_number', 'store_external_id', 'state', 'customer_email'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Order ID for line items CSV.'],
        ['name' => 'order_number', 'required' => TRUE, 'hint' => 'Human-readable order number.'],
        ['name' => 'store_external_id', 'required' => TRUE, 'hint' => 'Store CSV external_id.'],
        ['name' => 'user_external_id', 'required' => FALSE, 'hint' => 'Users CSV external_id.'],
        ['name' => 'customer_email', 'required' => TRUE, 'hint' => 'Customer email on the order.'],
        ['name' => 'state', 'required' => TRUE, 'hint' => 'Order state (e.g. completed, canceled).'],
      ],
    ],
    'order_items' => [
      'migration' => 'ss_onboarding_order_items',
      'label' => 'Order line items',
      'description' => 'Line items keyed by order and variation SKU.',
      'required' => ['external_id', 'order_external_id', 'sku', 'quantity'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Unique line ID.'],
        ['name' => 'order_external_id', 'required' => TRUE, 'hint' => 'Orders CSV external_id.'],
        ['name' => 'sku', 'required' => TRUE, 'hint' => 'Variations CSV sku.'],
        ['name' => 'quantity', 'required' => TRUE, 'hint' => 'Positive number.'],
        ['name' => 'unit_price_number', 'required' => FALSE, 'hint' => 'Override unit price.'],
        ['name' => 'unit_price_currency', 'required' => FALSE, 'hint' => 'Currency for unit price.'],
      ],
    ],
    'carts' => [
      'migration' => 'ss_onboarding_carts',
      'label' => 'Carts (optional)',
      'description' => 'Draft cart orders.',
      'required' => ['external_id', 'order_number', 'store_external_id'],
      'columns' => [
        ['name' => 'external_id', 'required' => TRUE, 'hint' => 'Cart ID.'],
        ['name' => 'order_number', 'required' => TRUE, 'hint' => 'Cart reference number.'],
        ['name' => 'store_external_id', 'required' => TRUE, 'hint' => 'Store CSV external_id.'],
        ['name' => 'user_external_id', 'required' => FALSE, 'hint' => 'Users CSV external_id.'],
        ['name' => 'customer_email', 'required' => FALSE, 'hint' => 'Customer email.'],
      ],
    ],
  ];

  /**
   * Cross-reference rules applied during validation.
   */
  public const CROSS_REFERENCES = [
    ['from' => 'categories', 'column' => 'parent_external_id', 'to' => 'categories', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'products', 'column' => 'store_external_id', 'to' => 'store', 'column' => 'external_id'],
    ['from' => 'products', 'column' => 'brand_external_id', 'to' => 'brands', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'products', 'column' => 'categories_external_ids', 'to' => 'categories', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'variations', 'column' => 'product_external_id', 'to' => 'products', 'column' => 'external_id'],
    ['from' => 'variations', 'column' => 'attribute_color_external_id', 'to' => 'attribute_values', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'variations', 'column' => 'attribute_size_external_id', 'to' => 'attribute_values', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'customer_profiles', 'column' => 'user_external_id', 'to' => 'users', 'column' => 'external_id'],
    ['from' => 'coupons', 'column' => 'promotion_external_id', 'to' => 'promotions', 'column' => 'external_id'],
    ['from' => 'order_items', 'column' => 'order_external_id', 'to' => 'orders', 'column' => 'external_id'],
    ['from' => 'order_items', 'column' => 'sku', 'to' => 'variations', 'column' => 'sku'],
    ['from' => 'orders', 'column' => 'store_external_id', 'to' => 'store', 'column' => 'external_id'],
    ['from' => 'orders', 'column' => 'user_external_id', 'to' => 'users', 'column' => 'external_id', 'optional' => TRUE],
    ['from' => 'promotions', 'column' => 'store_external_id', 'to' => 'store', 'column' => 'external_id', 'optional' => TRUE],
  ];

  /**
   * Human-readable label for validation messages.
   */
  public static function displayLabel(string $section_key): string {
    $section = self::SECTIONS[$section_key] ?? ['label' => $section_key];
    if (!empty($section['internal'])) {
      return 'Product catalog → ' . $section['label'];
    }
    return $section['label'];
  }

  /**
   * Normalizes record_type cell to canonical key.
   */
  public static function normalizeProductRecordType(string $raw): ?string {
    $aliases = [
      'category' => 'category',
      'categories' => 'category',
      'brand' => 'brand',
      'brands' => 'brand',
      'attribute_value' => 'attribute_value',
      'attribute_values' => 'attribute_value',
      'attribute' => 'attribute_value',
      'product' => 'product',
      'products' => 'product',
      'variation' => 'variation',
      'variations' => 'variation',
    ];
    return $aliases[$raw] ?? NULL;
  }

  /**
   * Maps a unified CSV row to migration-specific columns.
   *
   * @param array<string, string> $row
   *
   * @return array<string, string>
   */
  public static function mapUnifiedRowToSection(string $type_key, array $row): array {
    $pick = static fn(array $keys): array => array_combine($keys, array_map(static fn(string $k) => $row[$k] ?? '', $keys));

    return match ($type_key) {
      'category' => $pick(['external_id', 'name', 'parent_external_id', 'popular', 'image_url']),
      'brand' => $pick(['external_id', 'name', 'image_url']),
      'attribute_value' => $pick(['external_id', 'attribute_id', 'name', 'color_code']),
      'product' => $pick(['external_id', 'bundle', 'title', 'status', 'store_external_id', 'body', 'featured', 'short_description', 'brand_external_id', 'categories_external_ids', 'image_url', 'path_alias']),
      'variation' => $pick(['external_id', 'product_external_id', 'bundle', 'sku', 'title', 'status', 'price_number', 'price_currency', 'attribute_color_external_id', 'attribute_size_external_id', 'image_url', 'stock_level']),
      default => [],
    };
  }

  /**
   * @return list<string>
   */
  public static function sectionCsvHeaders(string $section_key): array {
    return self::SECTIONS[$section_key]['headers'] ?? [];
  }

  /**
   * @return list<string>
   */
  public static function validStoreModes(): array {
    return [
      self::STORE_MODE_SINGLE,
      self::STORE_MODE_MULTIPLE,
      self::STORE_MODE_FRANCHISE,
    ];
  }

  public static function isValidStoreMode(?string $mode): bool {
    return $mode !== NULL && in_array($mode, self::validStoreModes(), TRUE);
  }

  /**
   * @return list<string>
   */
  public static function uploadSectionsForStoreMode(string $store_mode): array {
    return self::STORE_MODE_SECTIONS[$store_mode] ?? self::STORE_MODE_SECTIONS[self::STORE_MODE_SINGLE];
  }

  public static function storeModeLabel(string $store_mode): string {
    return match ($store_mode) {
      self::STORE_MODE_SINGLE => (string) t('Single store'),
      self::STORE_MODE_MULTIPLE => (string) t('Multiple stores'),
      self::STORE_MODE_FRANCHISE => (string) t('Franchise'),
      default => $store_mode,
    };
  }

  public static function storeModeIntro(string $store_mode): string {
    return match ($store_mode) {
      self::STORE_MODE_SINGLE => (string) t('One online store and your own warehouse. Enter store details below (no Store CSV). Use the same Store ID as store_external_id in catalog, promotions, orders, and carts when you import historical data.'),
      self::STORE_MODE_MULTIPLE => (string) t('Separate stores (e.g. clothing vs toys). Add one Store CSV row per store; each product row must set store_external_id to the store that sells it.'),
      self::STORE_MODE_FRANCHISE => (string) t('One brand, many locations. Same as multiple stores: one Store row per franchise location; products and orders link via store_external_id. Use consistent external_id naming across locations.'),
      default => '',
    };
  }

  /**
   * Section description overrides per store mode.
   */
  public static function sectionDescription(string $section_key, string $store_mode): ?string {
    if ($section_key === 'store' && $store_mode === self::STORE_MODE_FRANCHISE) {
      return (string) t('One row per franchise location (each needs a unique external_id).');
    }
    if ($section_key === 'product_catalog' && $store_mode === self::STORE_MODE_SINGLE) {
      return (string) t('Single CSV for categories, brands, attributes, products, and variations. Every product row must use your one store’s external_id.');
    }
    return NULL;
  }

  /**
   * Card data for the chooser page.
   *
   * @return list<array<string, string>>
   */
  public static function chooserCards(): array {
    $cards = [];
    foreach (self::validStoreModes() as $mode) {
      $cards[] = [
        'id' => $mode,
        'title' => self::storeModeLabel($mode),
        'description' => match ($mode) {
          self::STORE_MODE_SINGLE => (string) t('One storefront, one warehouse — catalog plus optional promos and order history.'),
          self::STORE_MODE_MULTIPLE => (string) t('Different stores and product lines, each with its own store_external_id.'),
          self::STORE_MODE_FRANCHISE => (string) t('Many locations under one brand; one store row per location.'),
        },
        'url' => Url::fromRoute('ss_onboarding.import', ['store_mode' => $mode])->toString(),
      ];
    }
    return $cards;
  }

}