<?php

declare(strict_types=1);

namespace Drupal\ss_onboarding\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\ss_onboarding\CsvValidator;
use Drupal\ss_onboarding\MigrationOrchestrator;
use Drupal\ss_onboarding\OnboardingDefinition;
use Drupal\ss_onboarding\OnboardingRunManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * CSV onboarding form filtered by store architecture mode.
 */
final class StoreOnboardingForm extends FormBase {

  private const TEST_ROW_LIMIT = 5;

  public function __construct(
    private readonly OnboardingRunManager $runManager,
    private readonly CsvValidator $csvValidator,
    private readonly MigrationOrchestrator $migrationOrchestrator,
    private readonly RouteMatchInterface $currentRouteMatch,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('ss_onboarding.run_manager'),
      $container->get('ss_onboarding.csv_validator'),
      $container->get('ss_onboarding.migration_orchestrator'),
      $container->get('current_route_match'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ss_onboarding_store_onboarding';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $store_mode = (string) $this->currentRouteMatch->getParameter('store_mode');
    if (!OnboardingDefinition::isValidStoreMode($store_mode)) {
      $this->messenger()->addError($this->t('Unknown store type.'));
      $form_state->setRedirect('ss_onboarding.chooser');
      return $form;
    }

    $form['#attached']['library'][] = 'ss_onboarding/onboarding_form';

    $form['store_mode'] = [
      '#type' => 'hidden',
      '#value' => $store_mode,
    ];

    $form['mode_header'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ss-onboarding-mode-header']],
    ];
    $form['mode_header']['title'] = [
      '#markup' => '<p class="ss-onboarding-mode-title"><strong>' . OnboardingDefinition::storeModeLabel($store_mode) . '</strong></p>',
    ];
    $form['mode_header']['intro'] = [
      '#markup' => '<p class="ss-onboarding-desc">' . OnboardingDefinition::storeModeIntro($store_mode) . '</p>',
    ];
    $form['mode_header']['back'] = [
      '#type' => 'link',
      '#title' => $this->t('← Change store type'),
      '#url' => Url::fromRoute('ss_onboarding.chooser'),
      '#attributes' => ['class' => ['ss-onboarding-back']],
    ];

    $lead = $store_mode === OnboardingDefinition::STORE_MODE_SINGLE
      ? $this->t('<p class="ss-onboarding-lead">Set your store below, then upload CSVs for catalog and customers. Product file uses <code>record_type</code>. No payment card numbers.</p>')
      : $this->t('<p class="ss-onboarding-lead">Upload CSVs for the sections below. Empty sections are skipped. Product data uses one file with <code>record_type</code>. No payment card numbers.</p>');
    $form['help'] = ['#type' => 'item', '#markup' => $lead];

    $form['replace_test_data'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Replace existing onboarding test data'),
      '#description' => $this->t('Rolls back entities from your last successful test migration only. If rollback fails, the test import is blocked until you fix the issue or reset staging manually.'),
    ];

    if ($store_mode === OnboardingDefinition::STORE_MODE_SINGLE) {
      $this->buildSingleStoreFields($form);
    }

    $sections = OnboardingDefinition::uploadSectionsForStoreMode($store_mode);
    foreach ($sections as $section_key) {
      $section = OnboardingDefinition::SECTIONS[$section_key];
      $open    = $section_key === 'product_catalog';
      $desc    = OnboardingDefinition::sectionDescription($section_key, $store_mode)
        ?? ($section['description'] ?? '');

      $form[$section_key] = [
        '#type' => 'details',
        '#title' => $section['label'],
        '#open' => $open,
        '#tree' => TRUE,
        '#attributes' => ['class' => ['ss-onboarding-section']],
      ];

      if ($desc !== '') {
        $form[$section_key]['description'] = [
          '#type' => 'item',
          '#markup' => '<p class="ss-onboarding-desc">' . $desc . '</p>',
        ];
      }

      $form[$section_key]['actions_row'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['ss-onboarding-upload-row']],
      ];
      $form[$section_key]['actions_row']['template'] = [
        '#type' => 'link',
        '#title' => $this->t('Download template'),
        '#url' => Url::fromRoute('ss_onboarding.template_download', ['template' => $section_key]),
        '#attributes' => ['class' => ['button', 'button--small']],
      ];
      $form[$section_key]['actions_row']['file'] = [
        '#type' => 'managed_file',
        '#title' => $this->t('CSV file'),
        '#upload_location' => 'private://onboarding-uploads',
        '#upload_validators' => [
          'FileExtension' => ['extensions' => 'csv'],
        ],
      ];

      if (!empty($section['field_reference'])) {
        $form[$section_key]['field_reference'] = [
          '#type' => 'details',
          '#title' => $this->t('Column reference'),
          '#attributes' => ['class' => ['ss-onboarding-ref']],
        ];
        $form[$section_key]['field_reference']['content'] = [
          '#markup' => $this->buildFieldReferenceMarkup($section['field_reference']),
        ];
      }
      elseif (!empty($section['columns'])) {
        $form[$section_key]['field_reference'] = [
          '#type' => 'details',
          '#title' => $this->t('Column reference'),
          '#attributes' => ['class' => ['ss-onboarding-ref']],
        ];
        $form[$section_key]['field_reference']['content'] = [
          '#markup' => $this->buildSimpleColumnReference($section['columns']),
        ];
      }
    }

    $latest = $this->runManager->loadLatestSummary();
    if ($latest) {
      $form['last_run'] = [
        '#type' => 'details',
        '#title' => $this->t('Last run (@mode, @status)', [
          '@mode' => $latest['mode'],
          '@status' => $latest['status'],
        ]),
        '#open' => ($latest['status'] ?? '') === 'failed',
      ];
      $form['last_run']['summary'] = [
        '#markup' => '<pre>' . htmlspecialchars(print_r($latest['summary'], TRUE), ENT_QUOTES, 'UTF-8') . '</pre>',
      ];
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['validate'] = [
      '#type' => 'submit',
      '#value' => $this->t('Validate'),
      '#submit' => ['::submitValidate'],
      '#button_type' => 'secondary',
    ];
    $form['actions']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Test migration'),
      '#submit' => ['::submitTest'],
    ];
    $form['actions']['onboard'] = [
      '#type' => 'submit',
      '#value' => $this->t('Onboard'),
      '#submit' => ['::submitOnboard'],
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * Inline store fields for single-store mode (replaces Store CSV).
   */
  private function buildSingleStoreFields(array &$form): void {
    $form['single_store'] = [
      '#type' => 'details',
      '#title' => OnboardingDefinition::SECTIONS['store']['label'],
      '#open' => TRUE,
      '#tree' => TRUE,
      '#attributes' => ['class' => ['ss-onboarding-section', 'ss-onboarding-single-store']],
    ];
    $form['single_store']['hint'] = [
      '#markup' => '<p class="ss-onboarding-desc">' . $this->t('This creates your one Commerce store. Use <strong>Store ID</strong> as <code>store_external_id</code> on product rows.') . '</p>',
    ];
    $form['single_store']['external_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Store ID'),
      '#default_value' => 'store_main',
      '#required' => TRUE,
      '#maxlength' => 128,
      '#description' => $this->t('Letters, numbers, underscores (e.g. store_main).'),
    ];
    $form['single_store']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Store name'),
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['single_store']['mail'] = [
      '#type' => 'email',
      '#title' => $this->t('Store email'),
      '#required' => TRUE,
    ];
    $form['single_store']['default_currency'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Default currency'),
      '#required' => TRUE,
      '#default_value' => 'USD',
      '#size' => 8,
      '#description' => $this->t('ISO 4217 code (USD, INR, EUR).'),
    ];
    $form['single_store']['timezone'] = [
      '#type' => 'select',
      '#title' => $this->t('Timezone'),
      '#options' => [
        'UTC' => 'UTC',
        'America/New_York' => 'America/New_York',
        'America/Los_Angeles' => 'America/Los_Angeles',
        'Europe/London' => 'Europe/London',
        'Asia/Kolkata' => 'Asia/Kolkata',
      ],
      '#default_value' => 'UTC',
    ];
    $form['single_store']['address'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Address (optional)'),
    ];
    $form['single_store']['address']['country_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Country code'),
      '#size' => 4,
      '#maxlength' => 2,
      '#description' => $this->t('Two-letter ISO code.'),
    ];
    $form['single_store']['address']['administrative_area'] = [
      '#type' => 'textfield',
      '#title' => $this->t('State / province'),
    ];
    $form['single_store']['address']['locality'] = [
      '#type' => 'textfield',
      '#title' => $this->t('City'),
    ];
    $form['single_store']['address']['postal_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Postal code'),
    ];
    $form['single_store']['address']['address_line1'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Address line 1'),
    ];
    $form['single_store']['address']['address_line2'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Address line 2'),
    ];
    $form['single_store']['is_default'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Default store'),
      '#default_value' => 1,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('store_mode') !== OnboardingDefinition::STORE_MODE_SINGLE) {
      return;
    }
    $external_id = trim((string) $form_state->getValue(['single_store', 'external_id']));
    if ($external_id !== '' && !preg_match('/^[a-z0-9_]+$/i', $external_id)) {
      $form_state->setErrorByName('single_store][external_id', $this->t('Store ID may only contain letters, numbers, and underscores.'));
    }
    $currency = strtoupper(trim((string) $form_state->getValue(['single_store', 'default_currency'])));
    if ($currency !== '' && strlen($currency) !== 3) {
      $form_state->setErrorByName('single_store][default_currency', $this->t('Enter a three-letter currency code.'));
    }
    $country = strtoupper(trim((string) $form_state->getValue(['single_store', 'address', 'country_code'])));
    if ($country !== '' && strlen($country) !== 2) {
      $form_state->setErrorByName('single_store][address][country_code', $this->t('Country code must be two letters.'));
    }
  }

  /**
   * @param list<array{type: string, required: string, optional: string}> $refs
   */
  private function buildFieldReferenceMarkup(array $refs): string {
    $out = '<p class="ss-onboarding-ref-intro">' . $this->t('Set <code>record_type</code> per row. Leave unused columns empty.') . '</p>';
    foreach ($refs as $ref) {
      $out .= '<div class="ss-onboarding-ref-block"><span class="ss-onboarding-ref-type">' . htmlspecialchars($ref['type'], ENT_QUOTES, 'UTF-8') . '</span>';
      $out .= '<p><span class="ss-onboarding-label">' . $this->t('Required') . ':</span> <code>' . htmlspecialchars($ref['required'], ENT_QUOTES, 'UTF-8') . '</code></p>';
      if (!empty($ref['optional'])) {
        $out .= '<p><span class="ss-onboarding-label">' . $this->t('Optional') . ':</span> <code>' . htmlspecialchars($ref['optional'], ENT_QUOTES, 'UTF-8') . '</code></p>';
      }
      $out .= '</div>';
    }
    return $out;
  }

  /**
   * @param list<array{name: string, required: bool, hint: string}> $columns
   */
  private function buildSimpleColumnReference(array $columns): string {
    $required = [];
    $optional = [];
    foreach ($columns as $col) {
      if ($col['required']) {
        $required[] = $col['name'];
      }
      else {
        $optional[] = $col['name'];
      }
    }
    $out = '';
    if ($required !== []) {
      $out .= '<p><span class="ss-onboarding-label">' . $this->t('Required') . ':</span> <code>' . htmlspecialchars(implode(', ', $required), ENT_QUOTES, 'UTF-8') . '</code></p>';
    }
    if ($optional !== []) {
      $out .= '<p><span class="ss-onboarding-label">' . $this->t('Optional') . ':</span> <code>' . htmlspecialchars(implode(', ', $optional), ENT_QUOTES, 'UTF-8') . '</code></p>';
    }
    return $out;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
  }

  public function submitValidate(array &$form, FormStateInterface $form_state): void {
    $this->runValidationPipeline($form_state, 'validate', TRUE);
  }

  public function submitTest(array &$form, FormStateInterface $form_state): void {
    if ($form_state->getValue('replace_test_data')) {
      $rollback = $this->migrationOrchestrator->rollbackTestEntities();
      if (!$rollback['complete']) {
        $this->messenger()->addError($this->t('Could not fully roll back previous test data. Test migration was not started.'));
        foreach ($rollback['errors'] as $migration_id => $message) {
          $this->messenger()->addError($this->t('@id: @msg', [
            '@id' => $migration_id,
            '@msg' => $message,
          ]));
        }
        return;
      }
    }
    $manifest = $this->runValidationPipeline($form_state, 'test', FALSE);
    if ($manifest === NULL) {
      return;
    }
    if (!$this->migrationOrchestrator->acquireImportLock()) {
      $this->messenger()->addError($this->t('Another onboarding import is already running. Wait for it to finish and try again.'));
      return;
    }
    $batch = $this->migrationOrchestrator->buildBatch((string) $form_state->get('ss_onboarding_run_id'), $manifest, [
      'limit' => self::TEST_ROW_LIMIT,
      'update' => TRUE,
      'mode' => 'test',
    ]);
    batch_set($batch);
  }

  public function submitOnboard(array &$form, FormStateInterface $form_state): void {
    $manifest = $this->runValidationPipeline($form_state, 'full', FALSE);
    if ($manifest === NULL) {
      return;
    }
    if (!$this->migrationOrchestrator->acquireImportLock()) {
      $this->messenger()->addError($this->t('Another onboarding import is already running. Wait for it to finish and try again.'));
      return;
    }
    $batch = $this->migrationOrchestrator->buildBatch((string) $form_state->get('ss_onboarding_run_id'), $manifest, [
      'update' => TRUE,
      'mode' => 'full',
    ]);
    batch_set($batch);
  }

  /**
   * @return array<string, string>|null
   */
  private function runValidationPipeline(FormStateInterface $form_state, string $run_operation, bool $validation_only): ?array {
    $store_mode = (string) $form_state->getValue('store_mode');
    $run_id     = $this->stageFiles($form_state, $run_operation, $store_mode);
    if ($run_id === NULL) {
      return NULL;
    }
    $form_state->set('ss_onboarding_run_id', $run_id);
    $run = $this->runManager->loadRun($run_id);
    if (empty($run['file_manifest'])) {
      return NULL;
    }
    $manifest = json_decode((string) $run['file_manifest'], TRUE, 512, JSON_THROW_ON_ERROR);
    $result   = $this->csvValidator->validate($manifest, $store_mode);
    $this->displayValidationResult($result);
    if ($result['errors'] !== []) {
      return NULL;
    }
    if ($validation_only) {
      $this->runManager->updateRun($run_id, ['status' => 'completed']);
    }
    return $manifest;
  }

  /**
   * @param array{errors: string[], warnings: string[]} $result
   */
  private function displayValidationResult(array $result): void {
    foreach ($result['warnings'] as $warning) {
      $this->messenger()->addWarning($warning);
    }
    if ($result['errors'] !== []) {
      foreach ($result['errors'] as $error) {
        $this->messenger()->addError($error);
      }
      $this->messenger()->addError($this->t('Validation failed. Fix the issues above and try again.'));
      return;
    }
    $this->messenger()->addStatus($this->t('All uploaded CSV files passed validation.'));
  }

  private function stageFiles(FormStateInterface $form_state, string $run_operation, string $store_mode): ?string {
    $uploads  = [];
    $has_file = FALSE;
    foreach (OnboardingDefinition::uploadSectionsForStoreMode($store_mode) as $section_key) {
      $section_values = $form_state->getValue($section_key) ?? [];
      $fid            = $section_values['actions_row']['file'][0] ?? NULL;
      $uploads[$section_key] = $fid ? (int) $fid : NULL;
      if ($fid) {
        $has_file = TRUE;
        $file = \Drupal\file\Entity\File::load((int) $fid);
        $file?->setPermanent();
        $file?->save();
      }
    }

    $single_store = NULL;
    if ($store_mode === OnboardingDefinition::STORE_MODE_SINGLE) {
      $has_file = TRUE;
      $addr = $form_state->getValue('single_store')['address'] ?? [];
      $single_store = [
        'external_id' => $form_state->getValue(['single_store', 'external_id']),
        'name' => $form_state->getValue(['single_store', 'name']),
        'mail' => $form_state->getValue(['single_store', 'mail']),
        'default_currency' => $form_state->getValue(['single_store', 'default_currency']),
        'timezone' => $form_state->getValue(['single_store', 'timezone']),
        'country_code' => $addr['country_code'] ?? '',
        'administrative_area' => $addr['administrative_area'] ?? '',
        'locality' => $addr['locality'] ?? '',
        'postal_code' => $addr['postal_code'] ?? '',
        'address_line1' => $addr['address_line1'] ?? '',
        'address_line2' => $addr['address_line2'] ?? '',
        'is_default' => $form_state->getValue(['single_store', 'is_default']),
      ];
    }

    if (!$has_file) {
      $this->messenger()->addWarning($this->t('Enter store details or upload at least one CSV file.'));
      return NULL;
    }
    $run_id = $this->runManager->createRun($run_operation, $store_mode);
    $stage  = $this->runManager->stageUploads($run_id, $uploads, $single_store);
    foreach ($stage['errors'] as $error) {
      $this->messenger()->addError($error);
    }
    if ($stage['errors'] !== [] || $stage['manifest'] === []) {
      return NULL;
    }
    return $run_id;
  }

}