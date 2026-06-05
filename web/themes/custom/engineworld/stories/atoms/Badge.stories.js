export default {
  title: 'Atoms/Badge',
  argTypes: {
    label: { control: 'text' },
    type: {
      control: { type: 'select' },
      options: ['green', 'blue', 'purple', 'grey'],
    },
  },
};

const Template = ({ label, type }) => {
  const classMap = {
    green: 'badge-green',
    blue: 'badge-blue',
    purple: 'badge-purple',
    grey: 'badge-grey',
  };
  const className = classMap[type] || 'badge-grey';
  return `<span class="badge ${className}">${label}</span>`;
};

export const Green = Template.bind({});
Green.args = {
  label: 'Sell a Car',
  type: 'green',
};

export const Blue = Template.bind({});
Blue.args = {
  label: 'NO',
  type: 'blue',
};

export const Purple = Template.bind({});
Purple.args = {
  label: 'NEW',
  type: 'purple',
};

export const Grey = Template.bind({});
Grey.args = {
  label: '5:05:05',
  type: 'grey',
};
