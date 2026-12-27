<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Component\Utility\Html;

/**
 * Validates CSV headers, row values, and cross-file references.
 */
final class CsvValidator {

  private const PRODUCT_BUNDLES = ['default', 'clothing', 'electronics'];

  private const ATTRIBUTE_IDS = ['color', 'size'];

  /**
   * Validates staged manifest files.
   *
   * @param array<string, string> $manifest
   *   Migration ID to URI map.
   *
   * @return array{errors: string[], warnings: string[]}
   */
  public function validate(array $manifest, ?string $store_mode = NULL): array {
    $errors   = [];
    $warnings = [];
    $map      = $this->migrationToSectionMap();
    $presence = [];
    $headers_by_section = [];
    $index_values = [];
    $store_stats  = [
      'store_count' => 0,
      'store_ids' => [],
      'product_count' => 0,
      'product_store_refs' => [],
    ];

    foreach ($manifest as $migration_id => $uri) {
      $section_key = $map[$migration_id] ?? NULL;
      if ($section_key === NULL) {
        continue;
      }
      $presence[$section_key] = TRUE;
      $this->streamSectionFile(
        $uri,
        $section_key,
        $headers_by_section,
        $index_values,
        $store_stats,
        $errors,
        $warnings,
      );
    }

    $this->validateProductUploadRulesFromPresence($presence, $errors, $warnings);
    $this->streamCrossReferences($manifest, $map, $index_values, $errors, $warnings);

    if ($store_mode !== NULL && $store_mode !== '') {
      $this->validateStoreArchitecture($presence, $store_stats, $store_mode, $errors, $warnings);
    }

    return [
      'errors' => $errors,
      'warnings' => $warnings,
    ];
  }

  /**
   * @return array<string, string>
   */
  private function migrationToSectionMap(): array {
    $map = [];
    foreach (OnboardingDefinition::SECTIONS as $section_key => $section) {
      if (empty($section['migration'])) {
        continue;
      }
      $map[$section['migration']] = $section_key;
    }
    return $map;
  }

  /**
   * @param array<string, list<string>> $headers_by_section
   * @param array<string, array<string, array<string, bool>>> $index_values
   * @param array<string, mixed> $store_stats
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function streamSectionFile(
    string $uri,
    string $section_key,
    array &$headers_by_section,
    array &$index_values,
    array &$store_stats,
    array &$errors,
    array &$warnings,
  ): void {
    $section = OnboardingDefinition::SECTIONS[$section_key];
    $label   = OnboardingDefinition::displayLabel($section_key);

    if (!is_readable($uri)) {
      $errors[] = (string) t('Cannot read CSV for @section at @uri.', [
        '@section' => $label,
        '@uri' => Html::escape($uri),
      ]);
      return;
    }

    $handle = fopen($uri, 'rb');
    if ($handle === FALSE) {
      $errors[] = (string) t('Failed to open CSV for @section.', ['@section' => $label]);
      return;
    }

    $headers = fgetcsv($handle);
    if ($headers === FALSE) {
      $errors[] = (string) t('Empty CSV for @section.', ['@section' => $label]);
      fclose($handle);
      return;
    }
    $headers = array_map(static fn($h) => trim((string) $h), $headers);
    $headers_by_section[$section_key] = $headers;

    $missing = array_diff($section['required'], $headers);
    foreach ($missing as $column) {
      $errors[] = (string) t('@section is missing required column @column.', [
        '@section' => $label,
        '@column' => $column,
      ]);
    }

    $seen_external = [];
    $sku_seen      = [];
    $row_offset    = 1;

    while (($data = fgetcsv($handle)) !== FALSE) {
      $row_offset++;
      $row = [];
      foreach ($headers as $i => $header) {
        $row[$header] = isset($data[$i]) ? trim((string) $data[$i]) : '';
      }
      if (implode('', $row) === '') {
        continue;
      }

      $this->validateDataRow($section_key, $row, (string) $row_offset, $seen_external, $sku_seen, $errors, $warnings);
      $this->indexRowValues($section_key, $row, $index_values);

      if ($section_key === 'store' && ($row['external_id'] ?? '') !== '') {
        $store_stats['store_count']++;
        $store_stats['store_ids'][(string) $row['external_id']] = TRUE;
      }
      if ($section_key === 'products') {
        $store_stats['product_count']++;
        $ref = trim((string) ($row['store_external_id'] ?? ''));
        if ($ref !== '') {
          $store_stats['product_store_refs'][$ref] = ($store_stats['product_store_refs'][$ref] ?? 0) + 1;
        }
      }
    }
    fclose($handle);
  }

  /**
   * @param array<string, array<string, array<string, bool>>> $index_values
   */
  private function indexRowValues(string $section_key, array $row, array &$index_values): void {
    $columns = ['external_id', 'sku'];
    if ($section_key === 'variations') {
      $columns = ['external_id', 'sku'];
    }
    foreach ($columns as $column) {
      $value = trim((string) ($row[$column] ?? ''));
      if ($value === '') {
        continue;
      }
      $index_values[$section_key][$column][$value] = TRUE;
    }
  }

  /**
   * @param array<string, bool> $presence
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function validateProductUploadRulesFromPresence(array $presence, array &$errors, array &$warnings): void {
    if (!array_intersect(array_keys($presence), OnboardingDefinition::PRODUCT_SECTION_ORDER)) {
      return;
    }
    if (!empty($presence['products']) && empty($presence['store'])) {
      $errors[] = (string) t('Product catalog: products CSV requires a store CSV (store_external_id must resolve). Upload the Store section or include store rows.');
    }
    if (!empty($presence['variations']) && empty($presence['products'])) {
      $errors[] = (string) t('Product catalog: variations CSV requires a products CSV.');
    }
  }

  /**
   * @param array<string, bool> $presence
   * @param array<string, mixed> $store_stats
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function validateStoreArchitecture(
    array $presence,
    array $store_stats,
    string $store_mode,
    array &$errors,
    array &$warnings,
  ): void {
    if (empty($presence['store'])) {
      if (!empty($presence['products']) || !empty($presence['orders'])) {
        $errors[] = (string) t('This onboarding type requires a Store CSV when importing products or orders.');
      }
      return;
    }

    $store_count = (int) $store_stats['store_count'];

    if ($store_mode === OnboardingDefinition::STORE_MODE_SINGLE && $store_count !== 1) {
      $errors[] = (string) t('Single store: the Store CSV must contain exactly one data row (found @count).', [
        '@count' => (string) $store_count,
      ]);
    }

    if (in_array($store_mode, [OnboardingDefinition::STORE_MODE_MULTIPLE, OnboardingDefinition::STORE_MODE_FRANCHISE], TRUE) && $store_count < 1) {
      $errors[] = (string) t('Add at least one store row to the Store CSV.');
    }

    if ($store_mode === OnboardingDefinition::STORE_MODE_FRANCHISE && $store_count === 1) {
      $warnings[] = (string) t('Franchise mode usually has multiple locations; only one store row was found.');
    }

    if (empty($presence['products'])) {
      return;
    }

    $store_ids = $store_stats['store_ids'];
    $product_store_refs = $store_stats['product_store_refs'];

    foreach (array_keys($product_store_refs) as $ref) {
      if (!isset($store_ids[$ref])) {
        $errors[] = (string) t('Product catalog: store_external_id @id is not defined in the Store CSV.', [
          '@id' => $ref,
        ]);
      }
    }

    if ($store_mode === OnboardingDefinition::STORE_MODE_SINGLE && count($product_store_refs) > 1) {
      $errors[] = (string) t('Single store: all products must use the same store_external_id as your one store.');
    }

    if ($store_mode === OnboardingDefinition::STORE_MODE_MULTIPLE && $store_count > 1 && count($product_store_refs) === 1 && $store_stats['product_count'] > 0) {
      $warnings[] = (string) t('Multiple stores: all products use the same store_external_id; confirm each product is assigned to the correct store.');
    }
  }

  /**
   * @param array<int, int> $seen_external
   * @param array<int, int> $sku_seen
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function validateDataRow(
    string $section_key,
    array $row,
    string $row_num,
    array &$seen_external,
    array &$sku_seen,
    array &$errors,
    array &$warnings,
  ): void {
    $label = OnboardingDefinition::displayLabel($section_key);
    $ext   = trim((string) ($row['external_id'] ?? ''));
    if ($ext !== '') {
      if (isset($seen_external[$ext])) {
        $errors[] = (string) t('@section row @row: duplicate external_id @id (also on row @other).', [
          '@section' => $label,
          '@row' => $row_num,
          '@id' => $ext,
          '@other' => (string) ($seen_external[$ext]),
        ]);
      }
      $seen_external[$ext] = (int) $row_num;
    }

    switch ($section_key) {
      case 'attribute_values':
        $attr = strtolower(trim((string) ($row['attribute_id'] ?? '')));
        if ($attr !== '' && !in_array($attr, self::ATTRIBUTE_IDS, TRUE)) {
          $errors[] = (string) t('@section row @row: attribute_id must be color or size, found @value.', [
            '@section' => $label,
            '@row' => $row_num,
            '@value' => $attr,
          ]);
        }
        break;

      case 'products':
        $bundle = strtolower(trim((string) ($row['bundle'] ?? '')));
        if ($bundle !== '' && !in_array($bundle, self::PRODUCT_BUNDLES, TRUE)) {
          $errors[] = (string) t('@section row @row: bundle must be default, clothing, or electronics.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        break;

      case 'variations':
        $bundle = strtolower(trim((string) ($row['bundle'] ?? '')));
        if ($bundle !== '' && !in_array($bundle, self::PRODUCT_BUNDLES, TRUE)) {
          $errors[] = (string) t('@section row @row: bundle must be default, clothing, or electronics.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        if (!$this->isNumericValue($row['price_number'] ?? '')) {
          $errors[] = (string) t('@section row @row: price_number must be numeric.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        if (!$this->isNumericValue($row['stock_level'] ?? '')) {
          $errors[] = (string) t('@section row @row: stock_level must be numeric.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        if (trim((string) ($row['sku'] ?? '')) === '') {
          $errors[] = (string) t('@section row @row: sku is required.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        $sku = trim((string) ($row['sku'] ?? ''));
        if ($sku !== '') {
          if (isset($sku_seen[$sku])) {
            $errors[] = (string) t('Product → Variations: duplicate SKU @sku (rows @a and @b).', [
              '@sku' => $sku,
              '@a' => (string) $sku_seen[$sku],
              '@b' => $row_num,
            ]);
          }
          $sku_seen[$sku] = (int) $row_num;
        }
        break;

      case 'store':
        if (!empty($row['mail']) && !filter_var($row['mail'], FILTER_VALIDATE_EMAIL)) {
          $errors[] = (string) t('@section row @row: invalid mail address.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        break;

      case 'users':
        if (!empty($row['email']) && !filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
          $errors[] = (string) t('@section row @row: invalid email.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        if (trim((string) ($row['username'] ?? '')) === '') {
          $errors[] = (string) t('@section row @row: username is required.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        break;

      case 'order_items':
        if (!$this->isNumericValue($row['quantity'] ?? '') || (float) $row['quantity'] <= 0) {
          $errors[] = (string) t('@section row @row: quantity must be a positive number.', [
            '@section' => $label,
            '@row' => $row_num,
          ]);
        }
        break;

      case 'promotions':
        $offer = strtolower(trim((string) ($row['offer_type'] ?? '')));
        $allowed = ['percentage', 'order_percentage', 'fixed_amount', 'gift_card_fixed', ''];
        if ($offer !== '' && !in_array($offer, $allowed, TRUE)) {
          $warnings[] = (string) t('@section row @row: offer_type @type may not import correctly; use percentage, fixed_amount, or gift_card_fixed.', [
            '@section' => $label,
            '@row' => $row_num,
            '@type' => $offer,
          ]);
        }
        break;
    }

    foreach (['status', 'featured', 'popular', 'is_default'] as $bool_col) {
      if (!isset($row[$bool_col]) || $row[$bool_col] === '') {
        continue;
      }
      if (!$this->isBooleanLike($row[$bool_col])) {
        $warnings[] = (string) t('@section row @row: @col should be 1/0, yes/no, or true/false.', [
          '@section' => $label,
          '@row' => $row_num,
          '@col' => $bool_col,
        ]);
      }
    }
  }

  /**
   * @param array<string, string> $manifest
   * @param array<string, string> $map
   * @param array<string, array<string, array<string, bool>>> $index_values
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function streamCrossReferences(
    array $manifest,
    array $map,
    array $index_values,
    array &$errors,
    array &$warnings,
  ): void {
    foreach (OnboardingDefinition::CROSS_REFERENCES as $rule) {
      $from_section = $rule['from'];
      $to_section   = $rule['to'];
      if (empty($index_values[$to_section][$rule['column']])) {
        continue;
      }
      $target_values = $index_values[$to_section][$rule['column']];
      $from_migration = OnboardingDefinition::SECTIONS[$from_section]['migration'] ?? NULL;
      if ($from_migration === NULL || empty($manifest[$from_migration])) {
        continue;
      }
      $uri = $manifest[$from_migration];
      if (!is_readable($uri)) {
        continue;
      }
      $handle = fopen($uri, 'rb');
      if ($handle === FALSE) {
        continue;
      }
      $headers = fgetcsv($handle);
      if ($headers === FALSE) {
        fclose($handle);
        continue;
      }
      $headers = array_map(static fn($h) => trim((string) $h), $headers);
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
        $value = trim((string) ($row[$rule['column']] ?? ''));
        if ($value === '') {
          continue;
        }
        $references = str_contains($value, '|') ? explode('|', $value) : [$value];
        foreach ($references as $reference) {
          $reference = trim($reference);
          if ($reference === '') {
            continue;
          }
          if (!isset($target_values[$reference])) {
            $message = (string) t('@from row @row: @column “@value” not found in @to.', [
              '@from' => OnboardingDefinition::displayLabel($from_section),
              '@row' => (string) $row_num,
              '@column' => $rule['column'],
              '@value' => $reference,
              '@to' => OnboardingDefinition::displayLabel($to_section),
            ]);
            $this->appendIssue($errors, $warnings, $message, !empty($rule['optional']));
          }
        }
      }
      fclose($handle);
    }
  }

  private function isNumericValue(string $value): bool {
    $value = trim($value);
    return $value !== '' && is_numeric($value);
  }

  private function isBooleanLike(string $value): bool {
    return in_array(strtolower(trim($value)), ['0', '1', 'true', 'false', 'yes', 'no', 'y', 'n', 'on', 'off'], TRUE);
  }

  /**
   * @param string[] $errors
   * @param string[] $warnings
   */
  private function appendIssue(array &$errors, array &$warnings, string $message, bool $optional): void {
    if ($optional) {
      $warnings[] = $message;
    }
    else {
      $errors[] = $message;
    }
  }

}