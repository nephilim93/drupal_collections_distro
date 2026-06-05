import sedanImg from '../assets/audi_s4_sedan.png';

export default {
  title: 'Organisms/AuctionCard',
  argTypes: {
    title: { control: 'text' },
    badgeText: { control: 'text' },
    description: { control: 'text' },
    location: { control: 'text' },
    timeLeft: { control: 'text' },
    bidAmount: { control: 'text' },
  },
};

const Template = ({ title, badgeText, description, location, timeLeft, bidAmount }) => {
  return `
    <div class="auction-card-organism" style="max-width: 360px;">
      <div class="car-image-container" style="aspect-ratio: 16 / 10; height: auto;">
        <img src="${sedanImg}" alt="${title}" class="car-image" />
        <div class="timer-overlay">
          <div class="timer-overlay-clock">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
              <path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 18c-4.4 0-8-3.6-8-8s3.6-8 8-8 8 3.6 8 8-3.6 8-8 8zm.5-13H11v6l5.2 3.1.8-1.3-4.5-2.7V7z"/>
            </svg>
            <span>${timeLeft}</span>
          </div>
          <div class="timer-overlay-bid">
            Bid ${bidAmount}
          </div>
        </div>
      </div>
      
      <div class="auction-card-content">
        <h3 class="auction-card-title">${title}</h3>
        <p class="auction-card-description">
          <span class="badge badge-blue" style="margin-top: 1.5px; padding: 2px 6px;">${badgeText}</span>
          <span>${description}</span>
        </p>
        <span class="auction-card-location">${location}</span>
      </div>
    </div>
  `;
};

export const DefaultCard = Template.bind({});
DefaultCard.args = {
  title: '2014 Audi S4 Sedan',
  badgeText: 'NO',
  description: 'Competition and Executive Packages, Unmodified, Sakhir Orange Interior',
  location: 'Sarasota, FL 34233',
  timeLeft: '5:05:05',
  bidAmount: '$8,200',
};
