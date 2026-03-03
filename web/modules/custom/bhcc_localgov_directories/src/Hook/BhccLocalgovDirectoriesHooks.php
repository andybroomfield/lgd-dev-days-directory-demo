<?php

namespace Drupal\bhcc_localgov_directories\Hook;

use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\Order;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\bhcc_localgov_directories\ChildParentRelationship;
use Drupal\bhcc_localgov_directories\DirectoriesExtraFieldDisplay;
use Drupal\node\NodeInterface;
use Drupal\pathauto\Entity\PathautoPattern;

/**
 * Hook implementations for bhcc_localgov_directories.
 */
class BhccLocalgovDirectoriesHooks {

  use StringTranslationTrait;

  /**
   * Constructs a new localgov_directories hook definitions.
   *
   * @param \Drupal\Core\DependencyInjection\ClassResolverInterface $classResolver
   *   The class resolver.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   */
  public function __construct(
    private readonly ClassResolverInterface $classResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Implements hook_entity_extra_field_info().
   */
  #[Hook('entity_extra_field_info')]
  public function entityExtraFieldInfo() {
    return $this->classResolver->getInstanceFromDefinition(DirectoriesExtraFieldDisplay::class)->entityExtraFieldInfo();
  }

  /**
   * Implements hook_ENTITY_TYPE_view().
   */
  #[Hook('node_view')]
  public function nodeView(array &$build, NodeInterface $node, EntityViewDisplayInterface $display, $view_mode) {
    return $this->classResolver->getInstanceFromDefinition(DirectoriesExtraFieldDisplay::class)->nodeView($build, $node, $display, $view_mode);
  }

  /**
   * Implements hook_pathauto_pattern_alter().
   */
  #[Hook('pathauto_pattern_alter', order: Order::Last)]
  public function pathautoPatternAlter(PathautoPattern $pattern, array $context) {
    // If pathauto isn't set to include this entity into services hierarchy, but
    // it has opt-ed in with the field add the (optional) parent to the path.
    $entity = reset($context['data']);
    assert($entity instanceof ContentEntityInterface);
    // Alter provider path, and skip later alterations.
    // This is due to provider entries using a global alias pattern.
    $provider_type = 'bhcc_directories_provider';
    if ($entity->bundle() === $provider_type) {
      // If directory is marked as sensative, add /s/ to the pattern.
      $sensative_entry = $entity->hasField('bhcc_sensitive_content') && $entity->bhcc_sensitive_content->value;
      if ($sensative_entry && strpos($pattern->getPattern(), 'directory-entry/[node:title]') === 0) {
        $pattern->setPattern('directory-entry/s/[node:title]');
      }
      // Don't do any further alterations.
      return;
    }
    // Set the alias to primary channel, but only if it has one.
    // @see localgov_directories.module.
    if ($entity->hasField('localgov_directory_channels') && strpos($pattern->getPattern(), '[node:localgov_directory_channels:0:entity:url:path]') === FALSE) {
      $pattern->setPattern('[node:localgov_directory_channels:0:entity:url:path]/' . $pattern->getPattern());
    }
    // Rewrite the channel alais if it has a services parent,
    // so it appears under it.
    if ($entity->bundle() === 'localgov_directory' && $entity->hasField('localgov_services_parent') && $entity->localgov_services_parent->target_id && strpos($pattern->getPattern(), '[node:localgov_services_parent:entity:url:path]') === FALSE) {
      // Since the main directory pattern adds /directories to the begining,
      // if that is still set it should be stripped out before adding to the
      // services hireacy.
      $root_pattern = $pattern->getPattern();
      if (substr($root_pattern, 0, 12) === 'directories/') {
        $root_pattern = substr($root_pattern, 12);
      }
      $pattern->setPattern('[node:localgov_services_parent:entity:url:path]/' . $root_pattern);
    }
  }

  /**
   * Implements hook_views_data_alter().
   */
  #[Hook('views_data_alter')]
  public function viewsDataAlter(array &$data) {
    $data['node_field_data']['dashboard_directory'] = [
      'title' => $this->t('Directory (Dashboard)'),
      'filter' => [
        'label' => $this->t('Directory (Dashboard)'),
        'field' => 'localgov_directory_channels',
        'id' => 'node_dashboard_directory',
      ],
    ];
  }

  /**
   * Implements hook_facets_search_api_query_type_mapping_alter().
   */
  #[Hook('facets_search_api_query_type_mapping_alter')]
  public function facetsSearchApiQueryTypeMappingAlter($backend_plugin_id, array &$query_types) {
    $query_types['bhcc_localgov_directories'] = 'bhcc_localgov_directories_query_type';
  }

  /**
   * Implements hook_node_presave().
   */
  #[Hook('node_presave')]
  public function nodePresave(NodeInterface $node) {
    if ($node->bundle() === 'bhcc_directories_provider') {
      // Make sure parent directory relationship is updated.
      $this->classResolver->getInstanceFromDefinition(ChildParentRelationship::class)->relatedProviderCheck($node);
      // If directory entry is set to use the parents location,
      // fetch that and use
      // it as this directories location.
      $use_parent_location = $node->hasField('bhcc_use_parent_location') && $node->bhcc_use_parent_location->value;
      $has_parent_node = $node->hasField('bhcc_parent_directory') && ($parent_nid = $node->bhcc_parent_directory->target_id);
      if ($use_parent_location && $has_parent_node) {
        $parent_node = $this->entityTypeManager->getStorage('node')->load($parent_nid);
        if ($parent_node->hasField('localgov_location')) {
          $node->localgov_location = $parent_node->localgov_location;
        }
      }
    }
  }

  /**
   * Implements hook_node_insert().
   */
  #[Hook('node_insert')]
  public function nodeInsert(NodeInterface $node) {
    if ($node->bundle() == 'bhcc_directories_provider') {
      // Keep parent directory in sync with child parent.
      $this->classResolver->getInstanceFromDefinition(ChildParentRelationship::class)->providerUpdateParent($node);
    }
  }

  /**
   * Implements hook_node_update().
   */
  #[Hook('node_update')]
  public function nodeUpdate(NodeInterface $node) {
    if ($node->bundle() === 'bhcc_directories_provider') {
      // Keep parent directory in sync with child parent.
      $this->classResolver->getInstanceFromDefinition(ChildParentRelationship::class)->providerUpdateParent($node);
      // Find and update child directories location fields.
      // Should only need to do this on the update hook, not insert.
      $child_nids = $this->entityTypeManager->getStorage('node')->getQuery()->condition('type', 'bhcc_directories_provider')->condition('bhcc_use_parent_location', 1)->condition('bhcc_parent_directory', $node->id())->accessCheck(FALSE)->execute();
      $child_nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($child_nids);
      foreach ($child_nodes as $child_node) {
        $child_node->localgov_location = $node->localgov_location;
        $child_node->save();
      }
    }
  }

  /**
   * Implements hook_node_prepare_form().
   *
   * Check back-reference fields before editing overview.
   */
  #[Hook('node_prepare_form')]
  public function nodePrepareForm(NodeInterface $node, $operation, FormStateInterface $form) {
    if ($node->bundle() == 'bhcc_directories_provider') {
      return $this->classResolver->getInstanceFromDefinition(ChildParentRelationship::class)->relatedProviderCheck($node);
    }
  }

}
