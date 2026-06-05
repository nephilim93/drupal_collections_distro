<?php

namespace Drupal\engineworld_core\Plugin\Block;

use Drupal\Core\Block\BlockBase;

/**
 * Provides a 'Sidebar New Listings' block.
 *
 * @Block(
 *   id = "engineworld_sidebar_new_listings",
 *   admin_label = @Translation("Sidebar New Listings Widget"),
 *   category = @Translation("EngineWorld")
 * )
 */
class SidebarNewListingsBlock extends BlockBase {

  /**
   * {@inheritdoc}
   */
  public function build() {
    $html = '
      <div class="sidebar-new-listings-organism">
        <div class="sidebar-listing-card">
          <div class="sidebar-listing-images">
            <img src="/themes/custom/engineworld/stories/assets/audi_s4_sedan.png" class="sidebar-listing-img sidebar-listing-img-large" alt="Car front" />
            <div class="sidebar-listing-images-side">
              <img src="/themes/custom/engineworld/stories/assets/audi_s4_rear.png" class="sidebar-listing-img sidebar-listing-img-small" alt="Car rear" />
              <img src="/themes/custom/engineworld/stories/assets/audi_s4_interior.png" class="sidebar-listing-img sidebar-listing-img-small" alt="Car interior" />
            </div>
          </div>
          
          <h3 class="sidebar-listing-title">2014 Audi S4 Sedan</h3>
          
          <p class="auction-card-description">
            <span class="badge badge-purple" style="margin-top: 1.5px; padding: 2px 6px;">NEW</span>
            <span>Competition and Executive Packages, Unmodified, Sakhir Orange Interior</span>
          </p>
          
          <ul class="sidebar-listing-bullets">
            <li>1 owner</li>
            <li>3LT trim</li>
            <li>Accident-free AutoCheck history report</li>
          </ul>
          
          <span class="auction-card-location">Sarasota, FL 34233</span>
        </div>

        <div class="sidebar-listing-card">
          <div class="sidebar-listing-images">
            <img src="/themes/custom/engineworld/stories/assets/audi_s4_sedan.png" class="sidebar-listing-img sidebar-listing-img-large" alt="Car front" />
            <div class="sidebar-listing-images-side">
              <img src="/themes/custom/engineworld/stories/assets/audi_s4_rear.png" class="sidebar-listing-img sidebar-listing-img-small" alt="Car rear" />
              <img src="/themes/custom/engineworld/stories/assets/audi_s4_interior.png" class="sidebar-listing-img sidebar-listing-img-small" alt="Car interior" />
            </div>
          </div>
          
          <h3 class="sidebar-listing-title">2014 Audi S4 Sedan</h3>
          
          <p class="auction-card-description">
            <span class="badge badge-blue" style="margin-top: 1.5px; padding: 2px 6px;">ND</span>
            <span>Competition and Executive Packages, Unmodified, Sakhir Orange Interior</span>
          </p>
          
          <ul class="sidebar-listing-bullets">
            <li>1 owner</li>
            <li>3LT trim</li>
            <li>Accident-free AutoCheck history report</li>
          </ul>
          
          <span class="auction-card-location">Sarasota, FL 34233</span>
        </div>
      </div>
    ';

    return [
      '#markup' => $html,
    ];
  }

}
