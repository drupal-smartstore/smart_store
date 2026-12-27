<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Wraps an ID in a single-item entity reference field value list.
 *
 * @MigrateProcessPlugin(
 *   id = "ss_onboarding_wrap_target_id"
 * )
 */
final class WrapTargetId extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    if ($value === NULL || $value === '' || $value === 0) {
      return [];
    }
    return [['target_id' => $value]];
  }

}