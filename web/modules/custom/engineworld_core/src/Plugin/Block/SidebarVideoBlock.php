<?php

namespace Drupal\engineworld_core\Plugin\Block;

use Drupal\Core\Block\BlockBase;

/**
 * Provides a 'Sidebar Video' block.
 *
 * @Block(
 *   id = "engineworld_sidebar_video",
 *   admin_label = @Translation("Sidebar Video Widget"),
 *   category = @Translation("EngineWorld")
 * )
 */
class SidebarVideoBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    $html = '
      <div class="sidebar-video-organism">
        <div class="sidebar-video-player">
          <img src="/themes/custom/engineworld/stories/assets/audi_s4_sedan.png" class="sidebar-video-thumbnail" alt="Video thumbnail" />
          <div class="sidebar-video-overlay">
            <div class="sidebar-video-title">GoPro HERO5 + K...</div>
            <div class="sidebar-video-play-btn">
              <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" style="width: 18px; height: 18px; fill: currentColor; margin-left: 2px;">
                <path d="M8 5v14l11-7z"/>
              </svg>
            </div>
          </div>
        </div>
        
        <p class="sidebar-video-desc">
          Auction Cars is the best marketplace for modern enthusiast cars.
        </p>
        
        <button class="button button-primary" style="width: 100%; padding: 10px 14px;">
          More about us
        </button>
      </div>
    ';

    return [
      '#markup' => $html,
    ];
  }

}
