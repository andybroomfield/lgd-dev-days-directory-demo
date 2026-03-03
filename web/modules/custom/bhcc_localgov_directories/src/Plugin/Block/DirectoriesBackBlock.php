<?php

namespace Drupal\bhcc_localgov_directories\Plugin\Block;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Entity\EntityTypeManager;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides a directories map link block.
 *
 * @Block(
 *   id = "bhcc_localgov_directories_back_link",
 *   admin_label = @Translation("Directories back link"),
 *   category = @Translation("BHCC"),
 * )
 */
class DirectoriesBackBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Request stack service.
   *
   * @var Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * Service node instance.
   *
   * @var \Drupal\node\Entity\Node
   */
  protected $node = FALSE;

  /**
   * Entity Type Manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManager
   */
  protected $entityTypeManager;

  /**
   * Route match service.
   *
   * @var \Drupal\Core\Routing\CurrentRouteMatch
   */
  protected $routeMatch;

  /**
   * Renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * NewsBannerBlock constructor.
   *
   * @param array $configuration
   *   The configuration to use.
   * @param string $plugin_id
   *   The plugin id.
   * @param array $plugin_definition
   *   The plugin definition.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The route match service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack service.
   * @param \Drupal\Core\Entity\EntityTypeManager $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   The renderer.
   */
  public function __construct(array $configuration, $plugin_id, array $plugin_definition, RouteMatchInterface $route_match, RequestStack $request_stack, EntityTypeManager $entity_type_manager, RendererInterface $renderer) {

    parent::__construct($configuration, $plugin_id, $plugin_definition);

    $this->routeMatch = $route_match;
    // $this->entityTypeManager = $entity_type_manager;
    if ($this->routeMatch->getParameter('node')) {
      $this->node = $this->routeMatch->getParameter('node');
      if (!$this->node instanceof NodeInterface) {
        $node_storage = $this->entityTypeManager->getStorage('node');
        $this->node = $node_storage->load($this->node);
      }
    }

    $this->requestStack = $request_stack;
    $this->entityTypeManager = $entity_type_manager;
    $this->renderer = $renderer;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('current_route_match'),
      $container->get('request_stack'),
      $container->get('entity_type.manager'),
      $container->get('renderer')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account) {

    // Prevent access if this isn't a node page.
    if (!$this->node instanceof NodeInterface) {
      return AccessResult::forbidden();
    }

    $request = $this->requestStack->getCurrentRequest();

    if (empty($request->get('origin_node'))) {
      return AccessResult::forbidden();
    }

    return parent::blockAccess($account);
  }

  /**
   * {@inheritdoc}
   */
  public function build() {

    $request = $this->requestStack->getCurrentRequest();

    $view = $request->get('view');
    $query = $request->query->all();
    $origin_node_id = $query['origin_node'];
    $original_query = $query['original_query'] ?? [];
    $origin_node = $this->entityTypeManager->getStorage('node')->load($origin_node_id);

    // Return empty block if origin node does not exist.
    // @todo check if the origin node is a valid origin node.
    if (!$origin_node instanceof NodeInterface) {
      return [];
    }

    // Add arrow icon to start button.
    $icon_render_array = [
      '#type' => 'html_tag',
      '#tag' => 'svg',
      '#attributes' => [
        'class' => [
          'w:0',
          'h:0',
          'fill:current',
          'color:blue',
          'mar-r:-3',
          'hover-parent:color:white',
          'focus-parent:color:black',
        ],
        'xmlns' => 'http://www.w3.org/2000/svg',
        'viewBox' => '0 0 13 22',
        'width' => '13',
        'height' => '22',
        'aria-hidden' => 'true',
        'focusable' => 'false',
      ],
      'child' => [
        '#type' => 'html_tag',
        '#tag' => 'use',
        '#attributes' => [
          'xmlns' => 'http://www.w3.org/1999/xlink',
          'xlink:href' => '#arrow-left',
        ],
      ],
    ];

    $icon_html = $this->renderer->renderInIsolation($icon_render_array);
    $link_title = Markup::create($icon_html . $this->t('Back to @title', [
      '@title' => $origin_node->label(),
    ]));

    $url_options = [
      'attributes' => [
        'class' => [
          'flex',
          'align-items:center',
          'bg:white',
          'shadow:default',
          'pad:-1',
          'pad-r:4',
          'font:bold',
          'color:blue',
          'hover:bg:green-700',
          'hover:color:white',
          'focus:background',
        ],
      ],
    ];

    // Build the query parameters to pass back to listing page.
    $query = [];

    // Include the view (map or listing).
    if (!empty($view)) {
      $query['view'] = $view;
    }

    // Include any original filters.
    if (!empty($original_query)) {

      // The original query comes to us as an array of parameters.
      foreach ($original_query as $key => $value) {
        $query[$key] = $value;
      }
    }

    if (!empty($query)) {
      $url_options['query'] = $query;
    }

    $build['link'] = Link::fromTextAndUrl($link_title, Url::fromRoute('entity.node.canonical', ['node' => $origin_node_id], $url_options))->toRenderable();

    // Add cache tags and context to back link block.
    $build['#cache']['tags'][] = 'origin_node_id:' . $origin_node_id;
    $build['#cache']['contexts'][] = 'url';

    return $build;
  }

}
