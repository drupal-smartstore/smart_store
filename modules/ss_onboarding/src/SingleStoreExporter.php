<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Core\File\FileSystemInterface;

/**
 * Writes a one-row store CSV from single-store form values.
 */
final class SingleStoreExporter {

  public function __construct(
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * @param array<string, mixed> $values
   *   Keys aligned with store migration columns.
   */
  public function write(string $run_id, array $values): string {
    $directory = "private://onboarding/{$run_id}";
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);
    $destination = "{$directory}/store.csv";
    $headers     = OnboardingDefinition::sectionCsvHeaders('store')
      ?: ['external_id', 'name', 'mail', 'default_currency', 'timezone', 'country_code', 'administrative_area', 'locality', 'postal_code', 'address_line1', 'address_line2', 'is_default'];

    $row = [
      'external_id' => trim((string) ($values['external_id'] ?? 'store_main')),
      'name' => trim((string) ($values['name'] ?? '')),
      'mail' => trim((string) ($values['mail'] ?? '')),
      'default_currency' => strtoupper(trim((string) ($values['default_currency'] ?? ''))),
      'timezone' => trim((string) ($values['timezone'] ?? '')) ?: 'UTC',
      'country_code' => strtoupper(trim((string) ($values['country_code'] ?? ''))),
      'administrative_area' => trim((string) ($values['administrative_area'] ?? '')),
      'locality' => trim((string) ($values['locality'] ?? '')),
      'postal_code' => trim((string) ($values['postal_code'] ?? '')),
      'address_line1' => trim((string) ($values['address_line1'] ?? '')),
      'address_line2' => trim((string) ($values['address_line2'] ?? '')),
      'is_default' => !empty($values['is_default']) ? '1' : '0',
    ];

    $handle = fopen($destination, 'wb');
    if ($handle === FALSE) {
      throw new \RuntimeException('Could not write store CSV.');
    }
    fputcsv($handle, $headers);
    $line = [];
    foreach ($headers as $header) {
      $line[] = $row[$header] ?? '';
    }
    fputcsv($handle, $line);
    fclose($handle);

    return $destination;
  }

}