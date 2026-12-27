<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\ss_onboarding\OnboardingDefinition;

/**
 * Store architecture chooser before CSV onboarding.
 */
final class StoreModeChooserController extends ControllerBase {

  /**
   * Displays three store-design cards.
   *
   * @return array<string, mixed>
   */
  public function chooser(): array {
    return [
      '#theme' => 'ss_onboarding_chooser',
      '#modes' => OnboardingDefinition::chooserCards(),
      '#attached' => [
        'library' => ['ss_onboarding/chooser'],
      ],
    ];
  }

}