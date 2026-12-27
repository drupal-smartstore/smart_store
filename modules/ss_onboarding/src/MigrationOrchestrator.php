<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\migrate\MigrateExecutable;
use Drupal\migrate\MigrateMessage;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Plugin\MigrationPluginManagerInterface;
use Drupal\search_api\Task\IndexTaskManagerInterface;

/**
 * Runs onboarding migrations in order and post-import tasks.
 */
final class MigrationOrchestrator {
  use StringTranslationTrait;

  private const IMPORT_LOCK_NAME = 'ss_onboarding.import';

  private const IMPORT_LOCK_TTL = 900.0;

  private const STATE_TEST_MIGRATION_IDS = 'ss_onboarding.last_test_migration_ids';

  private const MAX_SUMMARY_ERRORS = 5;

  public function __construct(
    private readonly MigrationPluginManagerInterface $migrationPluginManager,
    private readonly OnboardingRunManager $runManager,
    private readonly StateInterface $state,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly IndexTaskManagerInterface $indexTaskManager,
    private readonly LoggerChannelInterface $logger,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Prevents concurrent onboarding imports.
   */
  public function acquireImportLock(): bool {
    return $this->lock->acquire(self::IMPORT_LOCK_NAME, self::IMPORT_LOCK_TTL);
  }

  /**
   * Extends import lock TTL while a batch is in progress.
   */
  public function renewImportLock(): bool {
    return $this->lock->acquire(self::IMPORT_LOCK_NAME, self::IMPORT_LOCK_TTL);
  }

  public function releaseImportLock(): void {
    $this->lock->release(self::IMPORT_LOCK_NAME);
  }

  /**
   * Executes migrations for a run synchronously (validate flows use validator only).
   *
   * @param array<string, string> $manifest
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  public function runMigrations(string $run_id, array $manifest, array $options = []): array {
    if (!$this->acquireImportLock()) {
      return ['_error' => ['status' => 'failed', 'message' => 'Import lock not available.']];
    }
    try {
      return $this->runMigrationsUnlocked($run_id, $manifest, $options);
    }
    finally {
      $this->releaseImportLock();
    }
  }

  /**
   * @param array<string, string> $manifest
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>
   */
  private function runMigrationsUnlocked(string $run_id, array $manifest, array $options = []): array {
    $this->activateRun($run_id, $manifest);
    $summary    = [];
    $halt       = FALSE;
    try {
      foreach (OnboardingDefinition::MIGRATION_ORDER as $migration_id) {
        if ($halt) {
          if (isset($manifest[$migration_id])) {
            $summary[$migration_id] = [
              'status' => 'skipped',
              'message' => 'Skipped due to earlier migration failure.',
            ];
          }
          continue;
        }
        if (!isset($manifest[$migration_id])) {
          $summary[$migration_id] = ['status' => 'skipped', 'message' => 'No CSV uploaded.'];
          continue;
        }
        $migration = $this->migrationPluginManager->createInstance($migration_id);
        if (!$migration) {
          $summary[$migration_id] = ['status' => 'failed', 'message' => 'Migration plugin missing.'];
          $halt = TRUE;
          continue;
        }
        $this->configureMigrationSource($migration, $manifest, $options);
        $summary[$migration_id] = $this->importMigration($migration, !empty($options['update']));
        if (($summary[$migration_id]['status'] ?? '') === 'failed') {
          $halt = TRUE;
        }
      }
      if (($options['mode'] ?? '') === 'full' && !$halt) {
        $this->runPostImportTasks();
      }
      if (($options['mode'] ?? '') === 'test' && !$halt) {
        $this->rememberTestMigrationIds(array_keys(array_filter(
          $summary,
          static fn(array $item): bool => ($item['status'] ?? '') === 'completed',
        )));
      }
    }
    finally {
      $this->deactivateRun();
    }

    $this->persistRunSummary($run_id, $summary);

    return $summary;
  }

  /**
   * Imports a single migration plugin.
   *
   * @return array<string, mixed>
   */
  public function importMigration(MigrationInterface $migration, bool $update): array {
    if ($update) {
      $migration->getIdMap()->prepareUpdate();
    }
    $executable = new MigrateExecutable($migration, new MigrateMessage(), $this->state);
    $status     = $executable->import();
    return $this->buildImportSummary($migration, $status);
  }

  /**
   * @return array<string, mixed>
   */
  private function buildImportSummary(MigrationInterface $migration, int $status): array {
    $id_map  = $migration->getIdMap();
    $failed  = $status !== MigrationInterface::RESULT_COMPLETED;
    $summary = [
      'status' => $failed ? 'failed' : 'completed',
      'imported' => $id_map->importedCount(),
      'processed' => $id_map->processedCount(),
      'message_count' => $id_map->messageCount(),
      'message' => (string) $this->t('Processed @processed rows (@imported imported).', [
        '@processed' => $id_map->processedCount(),
        '@imported' => $id_map->importedCount(),
      ]),
    ];
    if ($failed) {
      $summary['errors'] = $this->collectMigrationErrorMessages($migration);
    }
    return $summary;
  }

  /**
   * @return list<string>
   */
  private function collectMigrationErrorMessages(MigrationInterface $migration): array {
    $errors = [];
    foreach ($migration->getIdMap()->getMessages([], MigrationInterface::MESSAGE_ERROR) as $row) {
      $errors[] = (string) $row->message;
      if (count($errors) >= self::MAX_SUMMARY_ERRORS) {
        break;
      }
    }
    return $errors;
  }

  /**
   * Rolls back entities from the previous test import only.
   *
   * @return array{complete: bool, errors: array<string, string>}
   */
  public function rollbackTestEntities(): array {
    $migration_ids = $this->state->get(self::STATE_TEST_MIGRATION_IDS, []);
    if ($migration_ids === []) {
      return ['complete' => TRUE, 'errors' => []];
    }
    $errors  = [];
    $reverse = array_reverse(OnboardingDefinition::MIGRATION_ORDER);
    foreach ($reverse as $migration_id) {
      if (!in_array($migration_id, $migration_ids, TRUE)) {
        continue;
      }
      $migration = $this->migrationPluginManager->createInstance($migration_id);
      if (!$migration || $migration->getIdMap()->processedCount() === 0) {
        continue;
      }
      try {
        $executable = new MigrateExecutable($migration, new MigrateMessage(), $this->state);
        $result     = $executable->rollback();
        if ($result !== MigrationInterface::RESULT_COMPLETED) {
          $errors[$migration_id] = (string) $this->t('Rollback did not complete.');
        }
      }
      catch (\Throwable $throwable) {
        $errors[$migration_id] = $throwable->getMessage();
        $this->logger->error('Rollback failed for @id: @msg', [
          '@id' => $migration_id,
          '@msg' => $throwable->getMessage(),
        ]);
      }
    }
    if ($errors === []) {
      $this->state->delete(self::STATE_TEST_MIGRATION_IDS);
    }
    return ['complete' => $errors === [], 'errors' => $errors];
  }

  /**
   * Reindex Search API products index.
   */
  public function runPostImportTasks(): void {
    $index = $this->entityTypeManager->getStorage('search_api_index')->load('products');
    if ($index) {
      $this->indexTaskManager->addItemsAll($index);
    }
  }

  /**
   * @param array<string, string> $manifest
   *
   * @return array<string, mixed>
   */
  public function buildBatch(string $run_id, array $manifest, array $options): array {
    $operations = [];
    foreach (OnboardingDefinition::MIGRATION_ORDER as $migration_id) {
      if (!isset($manifest[$migration_id])) {
        continue;
      }
      $operations[] = [
        [self::class, 'batchImportMigration'],
        [$run_id, $migration_id, $options],
      ];
    }
    $operations[] = [
      [self::class, 'batchFinalize'],
      [$run_id, $options['mode'] ?? 'full'],
    ];
    return [
      'title' => (string) $this->t('Importing store data…'),
      'operations' => $operations,
      'finished' => [self::class, 'batchFinished'],
    ];
  }

  /**
   * Batch operation: import one migration.
   */
  public static function batchImportMigration(string $run_id, string $migration_id, array $options, array &$context): void {
    /** @var \Drupal\ss_onboarding\MigrationOrchestrator $orchestrator */
    $orchestrator = \Drupal::service('ss_onboarding.migration_orchestrator');
    $context['results']['run_id'] = $run_id;
    $context['results']['mode']   = $options['mode'] ?? 'full';

    if (!$orchestrator->renewImportLock()) {
      $context['results']['summary'][$migration_id] = [
        'status' => 'failed',
        'message' => 'Import lock was lost during batch processing.',
        'errors' => ['Import lock expired or was acquired by another process.'],
      ];
      $context['results']['has_failure']  = TRUE;
      $context['results']['halt_imports'] = TRUE;
      return;
    }

    if (!empty($context['results']['halt_imports'])) {
      $context['results']['summary'][$migration_id] = [
        'status' => 'skipped',
        'message' => 'Skipped due to earlier migration failure.',
      ];
      return;
    }

    try {
      $summary_item = $orchestrator->importMigrationById($run_id, $migration_id, $options);
    }
    catch (\Throwable $throwable) {
      $orchestrator->logger->error('Migration @id failed: @msg', [
        '@id' => $migration_id,
        '@msg' => $throwable->getMessage(),
      ]);
      $context['results']['summary'][$migration_id] = [
        'status' => 'failed',
        'message' => $throwable->getMessage(),
        'errors' => [$throwable->getMessage()],
      ];
      $context['results']['has_failure']  = TRUE;
      $context['results']['halt_imports'] = TRUE;
      return;
    }

    if ($summary_item !== NULL) {
      $context['results']['summary'][$migration_id] = $summary_item;
      $context['message'] = (string) t('Imported @migration', ['@migration' => $migration_id]);
      if (($summary_item['status'] ?? '') === 'failed') {
        $context['results']['has_failure']  = TRUE;
        $context['results']['halt_imports'] = TRUE;
      }
    }
    $orchestrator->renewImportLock();
  }

  /**
   * Imports one migration during a persisted run.
   *
   * @param array<string, mixed> $options
   *
   * @return array<string, mixed>|null
   */
  public function importMigrationById(string $run_id, string $migration_id, array $options): ?array {
    $run = $this->runManager->loadRun($run_id);
    if (!$run || empty($run['file_manifest'])) {
      return NULL;
    }
    $manifest = json_decode($run['file_manifest'], TRUE, 512, JSON_THROW_ON_ERROR);
    $this->activateRun($run_id, $manifest);

    $migration = $this->migrationPluginManager->createInstance($migration_id);
    if (!$migration) {
      return [
        'status' => 'failed',
        'message' => 'Migration plugin missing.',
        'errors' => ['Migration plugin missing.'],
      ];
    }
    $this->configureMigrationSource($migration, $manifest, $options);
    return $this->importMigration($migration, !empty($options['update']));
  }

  /**
   * Batch operation: post processing and persistence.
   */
  public static function batchFinalize(string $run_id, string $mode, array &$context): void {
    /** @var \Drupal\ss_onboarding\MigrationOrchestrator $orchestrator */
    $orchestrator = \Drupal::service('ss_onboarding.migration_orchestrator');
    $summary      = $context['results']['summary'] ?? [];
    $has_failure  = !empty($context['results']['has_failure']);
    $orchestrator->finishBatchRun($run_id, $summary, $has_failure, $mode);
    $context['results']['finalized'] = TRUE;
  }

  /**
   * Batch finished handler — ensures lock and run state are cleared if finalize skipped.
   */
  public static function batchFinished(bool $success, array $results, array $operations): void {
    /** @var \Drupal\ss_onboarding\MigrationOrchestrator $orchestrator */
    $orchestrator = \Drupal::service('ss_onboarding.migration_orchestrator');

    if (empty($results['finalized'])) {
      $run_id = (string) ($results['run_id'] ?? \Drupal::state()->get('ss_onboarding.active_run_id', ''));
      if ($run_id !== '') {
        $summary     = $results['summary'] ?? [];
        $has_failure = !$success || !empty($results['has_failure']);
        if (!$success && $summary === []) {
          $summary['_batch'] = [
            'status' => 'failed',
            'message' => 'Batch processing stopped before migrations completed.',
            'errors' => ['Batch aborted or encountered a fatal error.'],
          ];
          $has_failure = TRUE;
        }
        $mode = (string) ($results['mode'] ?? 'full');
        $orchestrator->finishBatchRun($run_id, $summary, $has_failure, $mode);
      }
      else {
        $orchestrator->releaseImportLock();
        $orchestrator->deactivateRun();
      }
    }

    if ($success && empty($results['has_failure'])) {
      \Drupal::messenger()->addStatus(t('Onboarding import completed.'));
    }
    else {
      \Drupal::messenger()->addError(t('Onboarding import encountered errors. See the run summary below or migration messages.'));
    }
  }

  /**
   * Completes a batch run: optional post-import, state cleanup, persisted summary.
   *
   * @param array<string, mixed> $summary
   */
  public function finishBatchRun(string $run_id, array $summary, bool $has_failure, string $mode): void {
    if ($mode === 'full' && !$has_failure) {
      $this->runPostImportTasks();
    }
    if ($mode === 'test' && !$has_failure && $summary !== []) {
      $this->rememberTestMigrationIds(array_keys(array_filter(
        $summary,
        static fn(array $item): bool => ($item['status'] ?? '') === 'completed',
      )));
    }
    $this->deactivateRun();
    $this->releaseImportLock();
    $this->runManager->updateRun($run_id, [
      'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
      'status' => $has_failure ? 'failed' : 'completed',
    ]);
  }

  /**
   * @param array<string, string> $manifest
   */
  public function activateRun(string $run_id, array $manifest): void {
    $this->state->set('ss_onboarding.source_paths', $manifest);
    $this->state->set('ss_onboarding.active_run_id', $run_id);
    $this->runManager->updateRun($run_id, ['status' => 'running']);
  }

  public function deactivateRun(): void {
    $this->state->delete('ss_onboarding.source_paths');
    $this->state->delete('ss_onboarding.active_run_id');
  }

  /**
   * @param array<string, mixed> $options
   * @param array<string, string> $manifest
   */
  private function configureMigrationSource(MigrationInterface $migration, array $manifest, array $options): void {
    $source       = $migration->getSourceConfiguration();
    $migration_id = $migration->id();
    if (isset($manifest[$migration_id])) {
      $source['path'] = $manifest[$migration_id];
    }
    $source['require_staged_file'] = TRUE;
    if (!empty($options['limit'])) {
      $source['row_limit'] = (int) $options['limit'];
    }
    else {
      unset($source['row_limit']);
    }
    $migration->set('source', $source);
  }

  /**
   * @param list<string> $migration_ids
   */
  public function rememberTestMigrationIds(array $migration_ids): void {
    $this->state->set(self::STATE_TEST_MIGRATION_IDS, $migration_ids);
  }

  /**
   * @param array<string, mixed> $summary
   */
  private function persistRunSummary(string $run_id, array $summary): void {
    $status = 'completed';
    foreach ($summary as $item) {
      if (is_array($item) && ($item['status'] ?? '') === 'failed') {
        $status = 'failed';
        break;
      }
    }
    $this->runManager->updateRun($run_id, [
      'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
      'status' => $status,
    ]);
  }

}