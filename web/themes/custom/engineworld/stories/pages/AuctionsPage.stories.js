import sedanImg from '../assets/audi_s4_sedan.png';
import rearImg from '../assets/audi_s4_rear.png';
import interiorImg from '../assets/audi_s4_interior.png';

export default {
  title: 'Pages/AuctionsPage',
  argTypes: {},
};

const Template = () => {
  // Mock data for 9 cards in the grid
  const cards = [
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' },
    { title: '2014 Audi S4 Sedan', badge: 'NO', desc: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior', loc: 'Sarasota, FL 34233', time: '5:05:05', bid: '$8,200' }
  ];

  const cardHtml = cards.map(c => `
    <div class="auction-card-organism">
      <div class="car-image-container" style="aspect-ratio: 16 / 10; height: auto;">
        <img src="${sedanImg}" alt="${c.title}" class="car-image" />
        <div class="timer-overlay">
          <div class="timer-overlay-clock">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
              <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 18c-4.4 0-8-3.6-8-8s3.6-8 8-8 8 3.6 8 8-3.6 8-8 8zm.5-13H11v6l5.2 3.1.8-1.3-4.5-2.7V7z"/>
            </svg>
            <span>${c.time}</span>
          </div>
          <div class="timer-overlay-bid">
            Bid ${c.bid}
          </div>
        </div>
      </div>
      
      <div class="auction-card-content">
        <h3 class="auction-card-title">${c.title}</h3>
        <p class="auction-card-description">
          <span class="badge badge-blue" style="margin-top: 1.5px; padding: 2px 6px;">${c.badge}</span>
          <span>${c.desc}</span>
        </p>
        <span class="auction-card-location">${c.loc}</span>
      </div>
    </div>
  `).join('');

  return `
    <div class="path-car-search" style="background-color: var(--bg-primary); min-height: 100vh;">
      <!-- Header Organism -->
      <header class="header-organism">
        <div class="logo-container">
          <span style="font-size: 1.6rem; display: flex; align-items: center;">🚗</span>
          <span class="logo-text-car">Car</span><span class="logo-text-auctions">Auctions</span>
        </div>
        
        <nav class="header-nav">
          <a href="#" class="header-nav-link active">Auctions</a>
          <a href="#" class="header-nav-link" style="display: inline-flex; align-items: center; gap: 4px;">
            <span class="badge badge-green" style="padding: 2px 6px; font-size: 0.65rem;">Sell a Car</span>
          </a>
          <a href="#" class="header-nav-link">What's Auction Car?</a>
          <a href="#" class="header-nav-link">Daily Email</a>
        </nav>
        
        <div class="search-bar" style="max-width: 320px;">
          <div class="search-bar-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16">
              <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/>
            </svg>
          </div>
          <input type="text" class="input-text" placeholder="Search for cars (ex. BMW, Audi, Ford)" style="padding-top: 8px; padding-bottom: 8px;" />
        </div>
        
        <div class="header-actions">
          <button class="button button-primary">Sign Up</button>
        </div>
      </header>

      <!-- Page Content -->
      <div class="page-container">
        <h1 class="page-title">Auctions</h1>

        <!-- FilterBar Organism -->
        <div class="filter-bar-organism">
          <div class="filter-bar-dropdowns">
            <div class="filter-dropdown">
              <button class="filter-dropdown-button">
                <span>Years</span>
                <svg class="filter-dropdown-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                  <path d="M7 10l5 5 5-5H7z"/>
                </svg>
              </button>
            </div>
            <div class="filter-dropdown">
              <button class="filter-dropdown-button">
                <span>Transmission</span>
                <svg class="filter-dropdown-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                  <path d="M7 10l5 5 5-5H7z"/>
                </svg>
              </button>
            </div>
            <div class="filter-dropdown">
              <button class="filter-dropdown-button">
                <span>Body Style</span>
                <svg class="filter-dropdown-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
                  <path d="M7 10l5 5 5-5H7z"/>
                </svg>
              </button>
            </div>
          </div>
          
          <div class="filter-bar-tabs">
            <a class="filter-bar-tab-link active">Ending soon</a>
            <a class="filter-bar-tab-link">Newly listed</a>
            <a class="filter-bar-tab-link">No reserve</a>
            <a class="filter-bar-tab-link">Lowest mileage</a>
            <a class="filter-bar-tab-link">Closest to me</a>
          </div>
        </div>

        <!-- Two Column Main Layout -->
        <div class="sidebar-grid grid-full">
          <!-- Left Column: Grid of Cards -->
          <main role="main" class="site-main">
            <div class="auction-grid">
              ${cardHtml}
            </div>
          </main>

          <!-- Right Column: Sidebar -->
          <aside class="region region--sidebar">
            <!-- Sidebar Video Widget -->
            <div class="card-glass" style="padding: 16px;">
              <div class="sidebar-video-organism">
                <div class="sidebar-video-player">
                  <img src="${sedanImg}" class="sidebar-video-thumbnail" alt="Video thumbnail" />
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
            </div>

            <!-- New Listings Widget -->
            <div class="card-glass" style="padding: 16px;">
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
          </aside>
        </div>
      </div>
    </div>
  `;
};

export const DefaultAuctionsPage = Template.bind({});
DefaultAuctionsPage.args = {};
