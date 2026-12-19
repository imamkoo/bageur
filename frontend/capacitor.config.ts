import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'id.followtheline.gemma449',
  appName: 'GEMMA449',
  webDir: 'dist',
  plugins: {
    CapacitorHttp: {
      enabled: true,
    },
    // Edge-to-edge Android 15+: index.html memakai viewport-fit=cover, jadi
    // beri tahu SystemBars sejak awal agar inset diserahkan ke CSS
    // (--safe-area-inset-*) tanpa pergeseran layout saat aplikasi dibuka.
    SystemBars: {
      style: 'LIGHT',
      initialViewportFitValueHint: 'cover',
    },
  },
};

export default config;
