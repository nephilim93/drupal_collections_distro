import sedanImg from '../assets/audi_s4_sedan.png';
import rearImg from '../assets/audi_s4_rear.png';
import interiorImg from '../assets/audi_s4_interior.png';

export default {
  title: 'Organisms/SidebarListingCard',
  argTypes: {},
};

const Template = () => {
  return `
    <div class="card-glass" style="max-width: 340px; padding: 16px;">
      <h2 style="font-size: 1.2rem; font-weight: 800; margin-bottom: 12px; color: var(--text-primary);">New Listings</h2>
      
      <div class="sidebar-listing-card">
        <div class="sidebar-listing-images">
          <img src="${sedanImg}" class="sidebar-listing-img sidebar-listing-img-large" alt="Car front" />
          <div class="sidebar-listing-images-side">
            <img src="${rearImg}" class="sidebar-listing-img sidebar-listing-img-small" alt="Car rear" />
            <img src="${interiorImg}" class="sidebar-listing-img sidebar-listing-img-small" alt="Car interior" />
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
          <img src="${sedanImg}" class="sidebar-listing-img sidebar-listing-img-large" alt="Car front" />
          <div class="sidebar-listing-images-side">
            <img src="${rearImg}" class="sidebar-listing-img sidebar-listing-img-small" alt="Car rear" />
            <img src="${interiorImg}" class="sidebar-listing-img sidebar-listing-img-small" alt="Car interior" />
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
  `;
};

export const DefaultSidebarListings = Template.bind({});
DefaultSidebarListings.args = {};
