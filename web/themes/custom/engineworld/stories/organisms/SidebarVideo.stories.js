import sedanImg from '../assets/audi_s4_sedan.png';

export default {
  title: 'Organisms/SidebarVideo',
  argTypes: {},
};

const Template = () => {
  return `
    <div class="card-glass" style="max-width: 340px; padding: 16px;">
      <div class="sidebar-video-organism">
        <div class="sidebar-video-player">
          <img src="${sedanImg}" class="sidebar-video-thumbnail" alt="Video thumbnail" />
          <div class="sidebar-video-overlay">
            <div class="sidebar-video-title">GoPro HERO5 + K...</div>
            <div class="sidebar-video-play-btn">
              <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                <path d="M8 5v14l11-7z"/>
              </svg>
            </div>
          </div>
        </div>
        
        <p class="sidebar-video-desc">
          Auction Cars is the best marketplace for modern enthusiast cars.
        </p>
        
        <button class="button button-primary" style="width: 100%; padding: 10px 14px;">
          More about us
        </button>
      </div>
    </div>
  `;
};

export const DefaultVideoWidget = Template.bind({});
DefaultVideoWidget.args = {};
