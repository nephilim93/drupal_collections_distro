export default {
  title: 'Molecules/TimerOverlay',
  argTypes: {
    timeLeft: { control: 'text' },
    bidAmount: { control: 'text' },
  },
};

const Template = ({ timeLeft, bidAmount }) => {
  return `
    <div style="position: relative; width: 320px; height: 200px; background-color: #334155; border-radius: 16px;">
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
  `;
};

export const ActiveBid = Template.bind({});
ActiveBid.args = {
  timeLeft: '5:05:05',
  bidAmount: '$8,200',
};
