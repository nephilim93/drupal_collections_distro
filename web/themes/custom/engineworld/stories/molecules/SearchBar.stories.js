export default {
  title: 'Molecules/SearchBar',
  argTypes: {
    placeholder: { control: 'text' },
  },
};

const Template = ({ placeholder }) => {
  return `
    <div class="search-bar">
      <div class="search-bar-icon">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="width: 16px; height: 16px;">
          <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/>
        </svg>
      </div>
      <input type="text" class="input-text" placeholder="${placeholder}" />
    </div>
  `;
};

export const DefaultSearchBar = Template.bind({});
DefaultSearchBar.args = {
  placeholder: 'Search for cars (ex. BMW, Audi, Ford)',
};
