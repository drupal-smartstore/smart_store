<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Database\Connection;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\file\Entity\File;

/**
 * Persists onboarding run metadata and staged CSV files.
 */
final class OnboardingRunManager {

  public function __construct(
    private readonly Connection $database,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly FileSystemInterface $fileSystem,
    private readonly ProductCatalogCsvSplitter $productCatalogSplitter,
    private readonly SingleStoreExporter $singleStoreExporter,
  ) {}

  /**
   * Creates a new run record and prepares the private directory.
   */
  public function createRun(string $run_operation, ?string $store_mode = NULL): string {
    $run_id = Uuid::generate();
    $now    = $this->time->getRequestTime();
    $directory = "private://onboarding/{$run_id}";
    $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

    $fields = [
      'run_id' => $run_id,
      'uid' => (int) $this->currentUser->id(),
      'mode' => $run_operation,
      'status' => 'pending',
      'created' => $now,
      'updated' => $now,
      'file_manifest' => NULL,
      'summary' => NULL,
    ];
    if ($this->database->schema()->fieldExists('ss_onboarding_run', 'store_mode')) {
      $fields['store_mode'] = $store_mode ?? '';
    }

    $this->database->insert('ss_onboarding_run')
      ->fields($fields)
      ->execute();

    return $run_id;
  }

  /**
   * Copies uploads into the run directory and builds the migration manifest.
   *
   * @param array<string, int|null> $uploads
   *   Map of section key to managed file fid (or NULL to skip).
   * @param array<string, mixed>|null $single_store
   *   Single-store form values; when set, writes store.csv for migration.
   *
   * @return array{manifest: array<string, string>, errors: string[]}
   */
  public function stageUploads(string $run_id, array $uploads, ?array $single_store = NULL): array {
    $manifest = [];
    $errors   = [];

    if ($single_store !== NULL) {
      try {
        $manifest['ss_onboarding_store'] = $this->singleStoreExporter->write($run_id, $single_store);
      }
      catch (\Throwable $exception) {
        $errors[] = (string) t('Could not save store details: @msg', ['@msg' => $exception->getMessage()]);
      }
    }

    foreach (OnboardingDefinition::UPLOAD_SECTION_ORDER as $section_key) {
      $fid = $uploads[$section_key] ?? NULL;
      if (empty($fid)) {
        continue;
      }
      $file = File::load((int) $fid);
      if (!$file) {
        continue;
      }

      $section = OnboardingDefinition::SECTIONS[$section_key];
      if (!empty($section['unified'])) {
        $source = $file->getFileUri();
        $split  = $this->productCatalogSplitter->split($source, $run_id);
        if ($split['errors'] !== []) {
          $errors = array_merge($errors, $split['errors']);
          continue;
        }
        $manifest = array_merge($manifest, $split['manifest']);
        continue;
      }

      if (empty($section['migration'])) {
        continue;
      }
      $destination = "private://onboarding/{$run_id}/{$section_key}.csv";
      $this->fileSystem->copy($file->getFileUri(), $destination, FileSystemInterface::EXISTS_REPLACE);
      $manifest[$section['migration']] = $destination;
    }

    if ($errors === [] && $manifest !== []) {
      $this->updateRun($run_id, [
        'file_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR),
        'status' => 'pending',
      ]);
    }

    return ['manifest' => $manifest, 'errors' => $errors];
  }

  /**
   * Loads a run row as an associative array.
   */
  public function loadRun(string $run_id): ?array {
    $row = $this->database->select('ss_onboarding_run', 'r')
      ->fields('r')
      ->condition('run_id', $run_id)
      ->execute()
      ->fetchAssoc();
    return $row ?: NULL;
  }

  /**
   * Updates run fields.
   *
   * @param array<string, mixed> $fields
   */
  public function updateRun(string $run_id, array $fields): void {
    $fields['updated'] = $this->time->getRequestTime();
    $this->database->update('ss_onboarding_run')
      ->fields($fields)
      ->condition('run_id', $run_id)
      ->execute();
  }

  /**
   * Returns the latest finished run summary for display.
   */
  public function loadLatestSummary(): ?array {
    $row = $this->database->select('ss_onboarding_run', 'r')
      ->fields('r', ['run_id', 'mode', 'status', 'summary', 'updated'])
      ->condition('status', ['completed', 'failed'], 'IN')
      ->orderBy('updated', 'DESC')
      ->range(0, 1)
      ->execute()
      ->fetchAssoc();
    if (!$row || empty($row['summary'])) {
      return NULL;
    }
    $row['summary'] = json_decode($row['summary'], TRUE, 512, JSON_THROW_ON_ERROR);
    return $row;
  }

}