<?php

namespace Drupal\bhcc_localgov_directories\Plugin\Field\FieldWidget;

use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\localgov_directories\Plugin\Field\FieldWidget\ChannelFieldWidget;

/**
 * Plugin to display directory channels.
 *
 * @FieldWidget(
 *   id = "bhcc_localgov_directories_unified_channel_selector",
 *   module = "bhcc_localgov_directories",
 *   label = @Translation("Directory channels (Unified)"),
 *   field_types = {
 *     "entity_reference"
 *   },
 *   multiple_values = TRUE
 * )
 */
class UnifiedChannelFieldWidget extends ChannelFieldWidget {

  /**
   * {@inheritdoc}
   */
  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    $element = parent::formElement($items, $delta, $element, $form, $form_state);

    // Unset the primary widget, but leave a default value of 0.
    // This is to ensure compatability with the localgov_directories provided
    // dynamic facet update.
    unset($element['primary']);
    $element['primary'] = [
      '#type' => 'value',
      '#value' => 0,
    ];

    // Make sure all options are avalible on secondary widget.
    // This is so the secondary widget is the actual only widget used.
    $element['secondary']['#default_value'] = $this->getSelectedOptions($items);
    foreach ($element['secondary']['#options'] as $key => $value) {
      unset($element['secondary'][$key]['#states']['invisible']);
    }

    // Merge the title and description to the secondary element,
    // so it appears as on element.
    $element['secondary']['#title'] = $element['#title'];
    $element['secondary']['#description'] = $element['#description'];
    unset($element['#title']);

    return $element;
  }

}
