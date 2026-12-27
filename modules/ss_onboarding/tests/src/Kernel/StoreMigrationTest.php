<?php

declare(strict_types=1);

namespace Drupal\Tests\ss_onboarding\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\migrate\MigrateExecutable;
use Drupal\migrate\MigrateMessage;
use Drupal\migrate\Plugin\MigrationInterface;

/**
 * @group ss_onboarding
 */
final class StoreMigrationTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'address',
    'file',
    'path',
    'entity',
    'commerce',
    'commerce_store',
    'commerce_price',
    'migrate',
    'migrate_plus',
    'migrate_source_csv',
    'ss_onboarding',
  ];

  /**
   * Tests importing a store row from fixture CSV.
   */
  public function testStoreMigration(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('commerce_store');
    $this->installConfig(['commerce_store', 'ss_onboarding']);

    $fixture = DRUPAL_ROOT . '/' . $this->container->get('extension.list.module')->getPath('ss_onboarding') . '/tests/fixtures/store.csv';
    $this->container->get('state')->set('ss_onboarding.source_paths', [
      'ss_onboarding_store' => $fixture,
    ]);

    $migration = $this->container->get('plugin.manager.migration')->createInstance('ss_onboarding_store');
    $this->assertNotNull($migration);

    $executable = new MigrateExecutable($migration, new MigrateMessage(), $this->container->get('state'));
    $status = $executable->import();
    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $status);

    $stores = $this->container->get('entity_type.manager')->getStorage('commerce_store')->loadMultiple();
    $this->assertCount(1, $stores);
    $store = reset($stores);
    $this->assertSame('Main Store', $store->getName());
  }

}