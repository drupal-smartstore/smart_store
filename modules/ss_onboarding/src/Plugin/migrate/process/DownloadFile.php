<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Plugin\migrate\process;

use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use GuzzleHttp\ClientInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Downloads a remote image URL into a managed file URI.
 *
 * @MigrateProcessPlugin(
 *   id = "ss_onboarding_download_file"
 * )
 */
final class DownloadFile extends ProcessPluginBase {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly ClientInterface $httpClient,
    private readonly FileSystemInterface $fileSystem,
    private readonly FileRepositoryInterface $fileRepository,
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
      $container->get('http_client'),
      $container->get('file_system'),
      $container->get('file.repository'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $url = trim((string) $value);
    if ($url === '') {
      return NULL;
    }
    if (str_starts_with($url, 'public://') || str_starts_with($url, 'private://')) {
      return ['target_id' => $url];
    }
    try {
      $response = $this->httpClient->request('GET', $url, ['timeout' => 30]);
      $data     = (string) $response->getBody();
      if ($data === '') {
        return NULL;
      }
      $basename = basename(parse_url($url, PHP_URL_PATH) ?: 'image.jpg');
      $directory = 'public://onboarding';
      $this->fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
      $uri = $directory . '/' . $basename;
      $file = $this->fileRepository->writeData($data, $uri, FileSystemInterface::EXISTS_RENAME);
      return ['target_id' => $file->id()];
    }
    catch (\Throwable) {
      return NULL;
    }
  }

}