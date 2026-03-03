<?php

declare(strict_types=1);

namespace Drupal\bhcc_localgov_directories\Hook;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\bhcc_localgov_directories\DirectoriesHelper;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Theme and preprocess hooks for bhcc_localgov_directories.
 */
class ThemeHooks {

  use StringTranslationTrait;

  /**
   * Constructs a new localgov_directories hook definitions.
   *
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The Request Stack service.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   Current route match.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\bhcc_localgov_directories\DirectoriesHelper $directoryHelper
   *   The directory helper.
   */
  public function __construct(
    private readonly RequestStack $requestStack,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly DirectoriesHelper $directoryHelper,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme() {
    // Re use the directories facet template for the map facets.
    return [
      'facets_item_list__links__bhcc_directories_facets_map' => [
        'base hook' => 'facets_item_list',
        'template' => 'facets-item-list--links--localgov-directories-facets',
      ],
      'facets_item_list__checkbox__bhcc_directories_facets_map' => [
        'base hook' => 'facets_item_list',
        'template' => 'facets-item-list--links--localgov-directories-facets',
      ],
      'facets_item_list__dropdown__bhcc_directories_facets_map' => [
        'base hook' => 'facets_item_list',
        'template' => 'facets-item-list--dropdown--localgov-directories-facets',
      ],
    ];
  }

  /**
   * Implements hook_preprocess_node().
   */
  #[Hook('preprocess_node')]
  public function preprocessNode(&$variables) {
    // Temp add some extra url parameters for linking child directory to parent.
    // @todo Move these to psudeo field or block.
    $node = $variables['node'];
    $bundle = $node->bundle();
    $view_mode = $variables['view_mode'];
    // Temp use only the provider directory.
    if ($bundle == 'bhcc_directories_provider') {
      // Add a directory_link parameter.
      // @todo check also contact card.
      if ($view_mode == 'listing' || $view_mode == 'popup') {

        // Determine if the page this entity is being displayed in is a
        // directory channel via the directory helper service which includes
        // support for when the view is an ajax view.
        // Fall back to the route match service for when item is embeded in a
        // node such as via paragraphs.
        $page_node = $this->directoryHelper->channelFromRoute();
        if (is_null($page_node) && $this->routeMatch->getParameters()->has('node')) {
          $page_node = $this->routeMatch->getParameter('node');
        }

        // Add an origin node and query parameters for linking back to a
        // parent directory channel or embeded node.
        if ($page_node instanceof NodeInterface) {
          $page_node_id = $page_node->id();
          $query = $this->requestStack->getCurrentRequest()->query->all();
          $node_url = $node->toUrl();
          $origin_query = [
            'origin_node' => $page_node_id,
          ];
          if (!empty($query)) {
            if ($view_mode == 'popup') {
              $origin_query['view'] = 'map';
            }
            else {
              // If the user comes back to the map, but then switches to list,
              // don't send them back to the map again.
              unset($query['view']);
            }
            $origin_query['original_query'] = $query;
          }
          $node_url->setOption('query', $origin_query);
          $variables['url'] = $node_url->toString();
          $variables['#cache']['tags'][] = 'node:' . $page_node_id;
        }
      }

      // Add a back link parameter.
      if ($view_mode == 'full') {
        $query = $this->requestStack->getCurrentRequest()->query->all();
        $origin_node_id = $query['origin_node'] ?? NULL;
        // Original query is an array,
        // which query->get won't support, so use get.
        // @see https://symfony.com/doc/current/components/http_foundation.html
        // @src https://github.com/symfony/symfony/blob/7ebd0827166284711dd43158db832616101a02cb/src/Symfony/Component/HttpFoundation/Request.php#L686
        $original_query = $query['original_query'] ?? [];
        if ($origin_node_id) {

          $origin_node = $this->entityTypeManager->getStorage('node')->load($origin_node_id);
          if ($origin_node instanceof NodeInterface) {
            $origin_node_url = $origin_node->toUrl();
            $origin_node_url->setOption('query', $original_query);
            $variables['origin_directory_url'] = $origin_node_url;
            $variables['origin_directory_title'] = $origin_node->label();
            $variables['#cache']['tags'][] = 'origin_node_id:' . $origin_node_id;
          }
        }
      }
      $variables['#cache']['contexts'][] = 'url';
    }
  }

  /**
   * Implements hook_preprocess_HOOK().
   */
  #[Hook('preprocess_form_element')]
  public function preprocessFormElement(array &$variables) {

    $form_element = $variables['element'];

    // Take name of channel out of the search label.
    if (!empty($form_element['#name']) && $form_element['#name'] == 'search_api_fulltext') {
      if (isset($form_element['#search_id']) && $form_element['#search_id'] == 'localgov_directory_channel') {
        $variables['label']['#title'] = $this->t('Search');
      }
    }
  }

  /**
   * Implements hook_preprocess_HOOK().
   */
  #[Hook('preprocess_views_view')]
  public function preprocessViewsView(&$variables) {
    $view = $variables['view'];
    if ($this->moduleHandler->moduleExists('views_ajax_history')) {
      $display_extenders = $view->getDisplay()->getExtenders();
      $ajax_history = $display_extenders['ajax_history'];
      if (empty($ajax_history->options['enable_history'])) {
        $variables['#attached']['library'][] = 'bhcc_localgov_directories/fix_views_ajax_url';
      }
    }
  }

}
