export default {
  title: 'Molecules/Logo',
  argTypes: {
    carText: { control: 'text' },
    auctionsText: { control: 'text' },
  },
};

const Template = ({ carText, auctionsText }) => {
  return `
    <div class="logo-container">
      <span style="font-size: 1.6rem; display: flex; align-items: center;">🚗</span>
      <span class="logo-text-car">${carText}</span><span class="logo-text-auctions">${auctionsText}</span>
    </div>
  `;
};

export const DefaultLogo = Template.bind({});
DefaultLogo.args = {
  carText: 'Car',
  auctionsText: 'Auctions',
};
