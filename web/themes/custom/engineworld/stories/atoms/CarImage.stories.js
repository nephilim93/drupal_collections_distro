import sedanImg from '../assets/audi_s4_sedan.png';
import rearImg from '../assets/audi_s4_rear.png';
import interiorImg from '../assets/audi_s4_interior.png';

export default {
  title: 'Atoms/CarImage',
  argTypes: {
    src: {
      control: { type: 'select' },
      options: [sedanImg, rearImg, interiorImg],
    },
    alt: { control: 'text' },
    ratio: {
      control: { type: 'select' },
      options: ['video', 'square', 'wide'],
    },
  },
};

const Template = ({ src, alt, ratio = 'video' }) => {
  const ratioStyles = {
    video: 'aspect-ratio: 16 / 10; height: auto;',
    square: 'aspect-ratio: 1 / 1; height: auto;',
    wide: 'aspect-ratio: 21 / 9; height: auto;',
  };
  const style = ratioStyles[ratio] || ratioStyles.video;
  return `
    <div class="car-image-container" style="${style}">
      <img src="${src}" alt="${alt}" class="car-image" />
    </div>
  `;
};

export const Sedan = Template.bind({});
Sedan.args = {
  src: sedanImg,
  alt: '2014 Audi S4 Sedan',
  ratio: 'video',
};

export const Rear = Template.bind({});
Rear.args = {
  src: rearImg,
  alt: '2014 Audi S4 Sedan Rear',
  ratio: 'square',
};

export const Interior = Template.bind({});
Interior.args = {
  src: interiorImg,
  alt: '2014 Audi S4 Sedan Interior',
  ratio: 'video',
};
