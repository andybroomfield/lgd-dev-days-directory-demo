<?php

declare(strict_types=1);

namespace Drupal\bhcc_localgov_directories\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Security\TrustedCallbackInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Contains form hook implementations for bhcc_localgov_directories.
 */
class FormHooks implements TrustedCallbackInterface {

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  public static function trustedCallbacks() {
    return [
      'directoriesMapExposedFormAfterBuild',
    ];
  }

  /**
   * Implements hook_FORM_ID_form_alter().
   */
  #[Hook('form_views_exposed_form_alter')]
  public function viewsExposedFormAlter(&$form, FormStateInterface $form_state): void {

    if ($form['#id'] === 'views-exposed-form-localgov-directory-channel-embed-map') {
      $form['#after_build'][] = [static::class, 'directoriesMapExposedFormAfterBuild'];
      $form['f']['#title'] = $this->t('Filters');
      $form['f']['#title_display'] = 'invisible';
    }

    if ($form['#id'] === 'views-exposed-form-localgov-directory-channel-node-embed') {
      $form['f']['#title'] = $this->t('Filters');
      $form['f']['#title_display'] = 'invisible';
    }
  }

  /**
   * After build callback for directories map exposed form.
   *
   * @param array $form
   *   Form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state object.
   *
   * @return array
   *   Modified form array.
   */
  public static function directoriesMapExposedFormAfterBuild($form, FormStateInterface $form_state): array {

    $directory_helper = \Drupal::service('bhcc_localgov_directories.directories_helper');
    $channel = $directory_helper->channelFromRoute();

    // If this is a valid channel, check for the proximity search config.
    // If so return form unaltered.
    if (!is_null($channel) && $directory_helper->proximityEnabled($channel)) {
      return $form;
    }

    // Remove the proximity configuration from the exposed form.
    unset($form['localgov_location_wrapper']);
    unset($form['#info']['filter-localgov_location']);
    return $form;
  }

}
