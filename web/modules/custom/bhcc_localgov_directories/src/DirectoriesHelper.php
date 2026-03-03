<?php

declare(strict_types=1);

namespace Drupal\bhcc_localgov_directories;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Directories helper service class.
 */
final class DirectoriesHelper {

  /**
   * Constructs a DirectoriesHelper object.
   */
  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly RequestStack $requestStack,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Determine the directory channel from a route.
   *
   * This will check the current route for a directory channel, or if it is
   * an ajax view that is part of a directory channel.
   *
   * @note directory entry (provider etc...) are not supported here as they can
   * return multiple channels.
   *
   * @return \Drupal\node\NodeInterface|null
   *   Channel node if found.
   */
  public function channelFromRoute(): ?NodeInterface {

    // Check the route to determine if this is a channel node.
    // Has to account for ajax views.
    $route_name = $this->routeMatch->getRouteName();
    $node = match($route_name) {

      // Embdeded on a page.
      'entity.node.canonical' => $this->routeMatch->getParameter('node'),

      // Handle views ajax request.
      'views.ajax' => call_user_func(function () {
        $query_str = $this->requestStack->getCurrentRequest()->getQueryString();
        parse_str($query_str, $query);
        if ($query['view_name'] == 'localgov_directory_channel' && $nid = intval($query['view_args'])) {
          return $this->entityTypeManager->getStorage('node')->load($nid);
        }
        return NULL;
      }),

      // No valid channel found.
      default => NULL,
    };

    // Only return the node if it is a valid directory channel.
    if (!is_null($node)
      && $node instanceof NodeInterface
      && $node->bundle() == 'localgov_directory'
    ) {
      return $node;
    }
    return NULL;
  }

  /**
   * Does channel have proximity search enabled.
   *
   * @param \Drupal\node\NodeInterface\NodeInterface $channel
   *   Directory channel node.
   *
   * @return bool
   *   TRUE if proximity settings are shown.
   */
  public function proximityEnabled(NodeInterface $channel): bool {
    if ($channel instanceof NodeInterface
      && $channel->bundle() == 'localgov_directory'
      && $channel->hasField('localgov_proximity_search_cfg')
      && $channel->localgov_proximity_search_cfg->value
    ) {
      return TRUE;
    }
    return FALSE;
  }

}
