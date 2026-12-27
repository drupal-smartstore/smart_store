<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\process;

use Drupal\Core\Password\PasswordGeneratorInterface;
use Drupal\Core\Password\PasswordInterface;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Hashes user passwords or generates a random one when empty.
 *
 * @MigrateProcessPlugin(
 *   id = "ss_onboarding_password"
 * )
 */
final class PasswordHash extends ProcessPluginBase {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly PasswordInterface $password,
    private readonly PasswordGeneratorInterface $passwordGenerator,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('password'),
      $container->get('password_generator'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $plain = trim((string) $value);
    if ($plain === '') {
      $plain = $this->passwordGenerator->generate();
    }
    return $this->password->hash($plain);
  }

}