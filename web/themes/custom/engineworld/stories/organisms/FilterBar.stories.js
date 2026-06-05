export default {
  title: 'Organisms/FilterBar',
  argTypes: {},
};

const Template = () => {
  return `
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
  `;
};

export const DefaultFilterBar = Template.bind({});
DefaultFilterBar.args = {};
