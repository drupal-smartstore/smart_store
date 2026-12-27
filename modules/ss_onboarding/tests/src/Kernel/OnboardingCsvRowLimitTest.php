<?php

declare(strict_types=1);

namespace Drupal\Tests\ss_onboarding\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\ss_onboarding\Plugin\migrate\source\OnboardingCsv;

/**
 * @group ss_onboarding
 */
final class OnboardingCsvRowLimitTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'migrate',
    'migrate_plus',
    'migrate_source_csv',
    'ss_onboarding',
  ];

  /**
   * row_limit caps source rows for test migrations.
   */
  public function testRowLimit(): void {
    $fixture = DRUPAL_ROOT . '/' . $this->container->get('extension.list.module')->getPath('ss_onboarding') . '/tests/fixtures/store.csv';
    $migration = $this->createMock(MigrationInterface::class);
    $migration->method('id')->willReturn('ss_onboarding_store');
    $plugin = new OnboardingCsv(
      [
        'path' => $fixture,
        'ids' => ['external_id'],
        'row_limit' => 1,
      ],
      'ss_onboarding_csv',
      [],
      $migration,
      $this->container->get('state'),
      $this->container->get('extension.list.module'),
    );

    $count = 0;
    foreach ($plugin->initializeIterator() as $ignored) {
      $count++;
    }
    $this->assertSame(1, $count);
  }

}