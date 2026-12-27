<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\source;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\State\StateInterface;
use Drupal\migrate\MigrateException;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate_source_csv\Plugin\migrate\source\Csv;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * CSV source that reads uploaded paths from onboarding state.
 *
 * @MigrateSource(
 *   id = "ss_onboarding_csv"
 * )
 */
final class OnboardingCsv extends Csv implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    MigrationInterface $migration,
    private readonly StateInterface $state,
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $migration);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition, ?MigrationInterface $migration = NULL): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $migration,
      $container->get('state'),
      $container->get('extension.list.module'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return parent::defaultConfiguration() + [
      'row_limit' => 0,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function initializeIterator(): \Iterator {
    $migration_id = $this->migration->id();
    $path         = trim((string) ($this->configuration['path'] ?? ''));

    if ($path === '' || !is_readable($path)) {
      $paths = $this->state->get('ss_onboarding.source_paths', []);
      if (!empty($paths[$migration_id]) && is_readable($paths[$migration_id])) {
        $path = $paths[$migration_id];
      }
    }

    if ($path !== '' && is_readable($path)) {
      $this->configuration['path'] = $path;
      $iterator = parent::initializeIterator();
      return $this->applyRowLimit($iterator);
    }

    if (!empty($this->configuration['require_staged_file'])) {
      throw new MigrateException(sprintf('No staged CSV is available for migration %s.', $migration_id));
    }

    if (!empty($this->configuration['template']) && Settings::get('ss_onboarding_allow_template_source', FALSE)) {
      $module_path = $this->moduleExtensionList->getPath('ss_onboarding');
      $this->configuration['path'] = DRUPAL_ROOT . '/' . $module_path . '/templates/csv/' . $this->configuration['template'] . '.csv';
      return $this->applyRowLimit(parent::initializeIterator());
    }

    if (!empty($this->configuration['template'])) {
      throw new MigrateException(sprintf(
        'Staged CSV required for migration %s. Run onboarding import from the admin UI or set ss_onboarding_allow_template_source in settings.php for local/testing.',
        $migration_id,
      ));
    }

    throw new MigrateException(sprintf('No CSV source configured for migration %s.', $migration_id));
  }

  /**
   * Caps rows yielded when test mode sets row_limit on the source plugin.
   */
  private function applyRowLimit(\Iterator $iterator): \Iterator {
    $limit = (int) ($this->configuration['row_limit'] ?? 0);
    if ($limit <= 0) {
      return $iterator;
    }

    $generator = (function () use ($iterator, $limit): \Generator {
      $count = 0;
      foreach ($iterator as $record) {
        yield $record;
        if (++$count >= $limit) {
          break;
        }
      }
    })();
    return $generator;
  }

}