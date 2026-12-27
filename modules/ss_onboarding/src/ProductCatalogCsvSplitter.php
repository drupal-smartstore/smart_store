<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Core\File\FileSystemInterface;

/**
 * Splits a unified product catalog CSV into per-entity migration files.
 */
final class ProductCatalogCsvSplitter {

  public function __construct(
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * Splits unified catalog CSV into staged files for migrations.
   *
   * @return array{manifest: array<string, string>, errors: string[]}
   */
  public function split(string $source_uri, string $run_id): array {
    $errors = [];
    if (!is_readable($source_uri)) {
      return ['manifest' => [], 'errors' => [(string) t('Product catalog file is not readable.')]];
    }

    $handle = fopen($source_uri, 'rb');
    if ($handle === FALSE) {
      return ['manifest' => [], 'errors' => [(string) t('Could not open product catalog CSV.')]];
    }

    $headers = fgetcsv($handle);
    if ($headers === FALSE) {
      fclose($handle);
      return ['manifest' => [], 'errors' => [(string) t('Product catalog CSV is empty.')]];
    }
    $headers = array_map(static fn($h) => trim((string) $h), $headers);

    if (!in_array('record_type', $headers, TRUE)) {
      fclose($handle);
      return ['manifest' => [], 'errors' => [(string) t('Product catalog CSV must include a record_type column.')]];
    }

    $directory = "private://onboarding/{$run_id}";
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

    /** @var array<string, array{headers: list<string>, handle: resource}> $writers */
    $writers  = [];
    $manifest = [];

    $row_num = 1;
    while (($data = fgetcsv($handle)) !== FALSE) {
      $row_num++;
      $row = [];
      foreach ($headers as $i => $header) {
        $row[$header] = isset($data[$i]) ? trim((string) $data[$i]) : '';
      }
      if (implode('', $row) === '') {
        continue;
      }

      $type_raw = strtolower(trim($row['record_type'] ?? ''));
      $type_key = OnboardingDefinition::normalizeProductRecordType($type_raw);
      if ($type_key === NULL) {
        $errors[] = (string) t('Product catalog row @row: invalid record_type “@type”. Use category, brand, attribute_value, product, or variation.', [
          '@row' => (string) $row_num,
          '@type' => $type_raw,
        ]);
        continue;
      }

      $section_key = OnboardingDefinition::PRODUCT_RECORD_TYPE_MAP[$type_key];
      $mapped      = OnboardingDefinition::mapUnifiedRowToSection($type_key, $row);
      foreach (OnboardingDefinition::SECTIONS[$section_key]['required'] as $required_col) {
        if (($mapped[$required_col] ?? '') === '') {
          $errors[] = (string) t('Product catalog row @row (@type): missing @column.', [
            '@row' => (string) $row_num,
            '@type' => $type_key,
            '@column' => $required_col,
          ]);
        }
      }

      if (!isset($writers[$section_key])) {
        $out_headers = OnboardingDefinition::sectionCsvHeaders($section_key);
        $destination = "{$directory}/{$section_key}.csv";
        $write_handle = fopen($destination, 'wb');
        if ($write_handle === FALSE) {
          $errors[] = (string) t('Could not write split file for @section.', ['@section' => $section_key]);
          continue;
        }
        fputcsv($write_handle, $out_headers);
        $section = OnboardingDefinition::SECTIONS[$section_key];
        $manifest[$section['migration']] = $destination;
        $writers[$section_key] = [
          'headers' => $out_headers,
          'handle' => $write_handle,
        ];
      }

      $line = [];
      foreach ($writers[$section_key]['headers'] as $header) {
        $line[] = $mapped[$header] ?? '';
      }
      fputcsv($writers[$section_key]['handle'], $line);
    }
    fclose($handle);

    foreach ($writers as $writer) {
      fclose($writer['handle']);
    }

    if ($errors !== []) {
      return ['manifest' => [], 'errors' => $errors];
    }

    return ['manifest' => $manifest, 'errors' => $errors];
  }

}