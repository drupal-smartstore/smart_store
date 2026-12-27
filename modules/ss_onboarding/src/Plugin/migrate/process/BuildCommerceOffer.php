<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Builds a commerce_promotion offer field value from CSV columns.
 *
 * @MigrateProcessPlugin(
 *   id = "ss_onboarding_build_commerce_offer"
 * )
 */
final class BuildCommerceOffer extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $offer_type  = strtolower(trim((string) ($row->getSourceProperty('offer_type') ?? '')));
    $offer_value = trim((string) ($row->getSourceProperty('offer_value') ?? ''));
    $currency    = trim((string) ($row->getSourceProperty('offer_currency') ?? 'USD'));

    return match ($offer_type) {
      'percentage', 'order_percentage' => [
        'target_plugin_id' => 'order_percentage',
        'target_plugin_configuration' => [
          'percentage' => $offer_value,
        ],
      ],
      'gift_card_fixed' => [
        'target_plugin_id' => 'order_fixed_amount',
        'target_plugin_configuration' => [
          'amount' => [
            'number' => $offer_value,
            'currency_code' => $currency,
          ],
        ],
      ],
      default => [
        'target_plugin_id' => 'order_fixed_amount',
        'target_plugin_configuration' => [
          'amount' => [
            'number' => $offer_value !== '' ? $offer_value : '0',
            'currency_code' => $currency,
          ],
        ],
      ],
    };
  }

}