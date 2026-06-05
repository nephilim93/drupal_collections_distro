export default {
  title: 'Atoms/Button',
  argTypes: {
    label: { control: 'text' },
    type: {
      control: { type: 'select' },
      options: ['primary', 'secondary', 'outline'],
    },
    disabled: { control: 'boolean' },
  },
};

const Template = ({ label, type, disabled }) => {
  const classMap = {
    primary: 'button-primary',
    secondary: 'button-secondary',
    outline: 'button-outline',
  };
  const className = classMap[type] || 'button-primary';
  const disabledAttr = disabled ? 'disabled' : '';
  return `<button class="button ${className}" ${disabledAttr}>${label}</button>`;
};

export const Primary = Template.bind({});
Primary.args = {
  label: 'More about us',
  type: 'primary',
  disabled: false,
};

export const Secondary = Template.bind({});
Secondary.args = {
  label: 'Sign Up',
  type: 'secondary',
  disabled: false,
};

export const Outline = Template.bind({});
Outline.args = {
  label: 'Years',
  type: 'outline',
  disabled: false,
};
