<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Normalizes truthy/falsey CSV values to booleans.
 *
 * @MigrateProcessPlugin(
 *   id = "ss_onboarding_boolean"
 * )
 */
final class BooleanValue extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $normalized = strtolower(trim((string) $value));
    return in_array($normalized, ['1', 'true', 'yes', 'y', 'on'], TRUE);
  }

}