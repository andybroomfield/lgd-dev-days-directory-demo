<?php

namespace Drupal\bhcc_localgov_directories;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Adds views display for the directory channel.
 */
class DirectoriesExtraFieldDisplay implements ContainerInjectionInterface {

  const DIRECTORY_TYPES = [
    'localgov_directories_page',
    'localgov_directories_venue',
    'bhcc_directories_provider',
  ];

  use StringTranslationTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * DirectoriesExtraFieldDisplay constructor.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   Entity type manager.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager) {
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * Gets the "extra fields" for a bundle.
   *
   * @see hook_entity_extra_field_info()
   */
  public function entityExtraFieldInfo() {
    $fields = [];

    // Loop through each directory node type.
    foreach (self::DIRECTORY_TYPES as $node_type) {

      // Skip page (no geo).
      if ($node_type == 'localgov_directories_page') {
        continue;
      }

      // Add Geo address as one line.
      $fields['node'][$node_type]['display']['bhcc_directory_geo_address'] = [
        'label' => $this->t('Directory geo address'),
        'description' => $this->t('The address from a geo entity.'),
        'weight' => 0,
        'visible' => TRUE,
      ];

      // Add Geo address meta.
      $fields['node'][$node_type]['display']['bhcc_directory_geo_meta'] = [
        'label' => $this->t('Directory geo extra fields'),
        'description' => $this->t('The extra fields from the geo entity.'),
        'weight' => 0,
        'visible' => TRUE,
      ];
    }

    return $fields;
  }

  /**
   * Adds view with arguments to view render array if required.
   *
   * @see localgov_directories_node_view()
   */
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, $view_mode) {

    if ($display->getComponent('bhcc_directory_geo_address')) {
      if ($node->hasField('localgov_location') && $localgov_location = $node->localgov_location->getValue()) {
        $geo_ids = array_column($localgov_location, 'target_id');
        foreach ($geo_ids as $geo_id) {
          $geo = $this->entityTypeManager->getStorage('geo_entity')->load($geo_id);
          $view = $this->entityTypeManager->getViewBuilder('geo_entity')->view($geo, 'display_address');
          $build['bhcc_directory_geo_address'][$geo_id] = $view;
        }
      }
    }

    if ($display->getComponent('bhcc_directory_geo_meta')) {
      if ($node->hasField('localgov_location') && $localgov_location = $node->localgov_location->getValue()) {
        $geo_ids = array_column($localgov_location, 'target_id');
        foreach ($geo_ids as $geo_id) {
          $geo = $this->entityTypeManager->getStorage('geo_entity')->load($geo_id);
          $view = $this->entityTypeManager->getViewBuilder('geo_entity')->view($geo, 'display_meta');
          $build['bhcc_directory_geo_meta'][$geo_id] = $view;
        }
      }
    }

    // Replace selected fields with parent if relevant checkbox ticked.
    $fields_from_parent = [
      'bhcc_use_parent_email' => 'localgov_directory_email',
      'bhcc_use_parent_website' => 'localgov_directory_website',
      'bhcc_use_parent_telephone' => 'localgov_directory_phone',
      'bhcc_use_parent_service_link' => 'bhcc_directory_service_link',
      'bhcc_use_parent_opening_hours' => 'bhcc_directory_opening_hours',
    ];
    foreach ($fields_from_parent as $use_parent_id => $field_id) {
      if ($display->getComponent($field_id)) {
        $use_parent = $node->hasField($use_parent_id) && $node->get($use_parent_id)->value;
        $has_parent_node = $node->hasField('bhcc_parent_directory') && $parent_nid = $node->bhcc_parent_directory->target_id;
        if ($use_parent && $has_parent_node) {
          $parent_node = $this->entityTypeManager->getStorage('node')->load($parent_nid);
          if ($parent_node->hasField($field_id)) {

            // Replace the relevant field with the build array from the parent.
            $build[$field_id] = $parent_node->get($field_id)->view($view_mode);

            // Set the value of the relevant field with that of the parent on
            // the node. This only applies during the view operation and is
            // needed so templates that check for the node value get the parent
            // nodes field value.
            $node->set($field_id, $parent_node->get($field_id)->getValue());
          }
        }
      }
    }
  }

}
