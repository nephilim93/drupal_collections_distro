export default {
  title: 'Molecules/FilterDropdown',
  argTypes: {
    label: { control: 'text' },
  },
};

const Template = ({ label }) => {
  return `
    <div class="filter-dropdown">
      <button class="filter-dropdown-button">
        <span>${label}</span>
        <svg class="filter-dropdown-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
          <path d="M7 10l5 5 5-5H7z"/>
        </svg>
      </button>
    </div>
  `;
};

export const Years = Template.bind({});
Years.args = {
  label: 'Years',
};

export const Transmission = Template.bind({});
Transmission.args = {
  label: 'Transmission',
};

export const BodyStyle = Template.bind({});
BodyStyle.args = {
  label: 'Body Style',
};
