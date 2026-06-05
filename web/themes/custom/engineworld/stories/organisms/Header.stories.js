export default {
  title: 'Organisms/Header',
  argTypes: {},
};

const Template = () => {
  return `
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
  `;
};

export const DefaultHeader = Template.bind({});
DefaultHeader.args = {};
