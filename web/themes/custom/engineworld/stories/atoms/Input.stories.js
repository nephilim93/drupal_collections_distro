export default {
  title: 'Atoms/Input',
  argTypes: {
    placeholder: { control: 'text' },
    value: { control: 'text' },
    type: { control: 'text' },
  },
};

const Template = ({ placeholder, value, type = 'text' }) => {
  return `<input type="${type}" class="input-text" placeholder="${placeholder}" value="${value || ''}" />`;
};

export const SearchInput = Template.bind({});
SearchInput.args = {
  placeholder: 'Search for cars (ex. BMW, Audi, Ford)',
  value: '',
};

export const DefaultInput = Template.bind({});
DefaultInput.args = {
  placeholder: 'Enter text...',
  value: '',
};
