<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves static CSV templates for onboarding.
 */
final class TemplateDownloadController extends ControllerBase {

  public function __construct(
    private readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('extension.list.module'),
    );
  }

  /**
   * Downloads a CSV template.
   */
  public function download(string $template): BinaryFileResponse {
    if (!isset(\Drupal\ss_onboarding\OnboardingDefinition::SECTIONS[$template])) {
      throw new NotFoundHttpException();
    }
    $filename = $template . '.csv';
    $path = DRUPAL_ROOT . '/' . $this->moduleExtensionList->getPath('ss_onboarding') . '/templates/csv/' . $template . '.csv';
    if (!is_readable($path)) {
      throw new NotFoundHttpException();
    }
    $response = new BinaryFileResponse($path);
    $response->setContentDisposition('attachment', $filename);
    return $response;
  }

}