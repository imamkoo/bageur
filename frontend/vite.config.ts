import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    tailwindcss(),
    // React Compiler via API resmi plugin React v6 (oxc-transform-react),
    // bukan @rolldown/plugin-babel yang tidak kompatibel dengan ESM preset.
    react({ compiler: true }),
    VitePWA({
      registerType: 'prompt',
      injectRegister: false,
      includeAssets: [
        'favicon-32.png',
        'favicon-192.png',
        'apple-touch-icon.png',
        'icons/icon-192.png',
        'icons/icon-512.png',
        'icons/maskable-512.png',
        'assets/images/logos/logo-bageur.png',
      ],
      manifest: {
        name: 'BAGEUR — Gerakan Menulis Al-Qur\'an Bandung',
        short_name: 'BAGEUR',
        description: 'BAGEUR — Gerakan Menulis Al-Qur\'an Bandung. Pendaftaran mushaf dan kontribusi nyata untuk Kota Bandung.',
        lang: 'id',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        background_color: '#fff8ef',
        theme_color: '#fff8ef',
        orientation: 'portrait',
        categories: ['social', 'lifestyle', 'productivity'],
        icons: [
          { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/icons/maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      workbox: {
        navigateFallback: '/index.html',
        // Livewire 3 memakai prefix "livewire", Livewire 4 memakai prefix
        // ber-hash dari APP_KEY ("livewire-bf2eb73d"). Keduanya harus
        // dikecualikan dari fallback SPA, kalau tidak rute backend dilayani
        // index.html dan panel admin tidak bisa submit.
        navigateFallbackDenylist: [
          /^\/api(\/|$)/,
          /^\/admin(\/|$)/,
          /^\/livewire(-\w+)?(\/|$)/,
          /^\/up$/,
        ],
        // Gambar tidak di-precache saat install; di-cache on-demand lewat runtimeCaching.
        globPatterns: ['**/*.{js,css,html,svg,woff2}'],
        globIgnores: ['**/icons/icon-1024.png'],
        cleanupOutdatedCaches: true,
        clientsClaim: true,
        runtimeCaching: [
          {
            urlPattern: ({ url }) => /\/api\/(districts|batches|universities)/.test(url.pathname),
            handler: 'StaleWhileRevalidate',
            options: {
              cacheName: 'bageur-catalog',
              expiration: { maxEntries: 60, maxAgeSeconds: 60 * 60 * 24 * 7 },
              cacheableResponse: { statuses: [0, 200] },
            },
          },
          {
            // Harga bisa diubah admin kapan saja — jangan sajikan cache 7 hari.
            // NetworkFirst: selalu ambil harga terbaru saat online, cache hanya untuk offline.
            urlPattern: ({ url }) => /\/api\/price-categories/.test(url.pathname),
            handler: 'NetworkFirst',
            options: {
              cacheName: 'bageur-prices',
              networkTimeoutSeconds: 3,
              expiration: { maxEntries: 10, maxAgeSeconds: 60 * 60 * 24 },
              cacheableResponse: { statuses: [0, 200] },
            },
          },
          {
            urlPattern: ({ url }) => /\/api\/school-options(\/?$|\?)/.test(url.pathname + url.search),
            handler: 'NetworkFirst',
            options: {
              cacheName: 'bageur-schools',
              networkTimeoutSeconds: 4,
              expiration: { maxEntries: 60, maxAgeSeconds: 60 * 60 * 24 },
              cacheableResponse: { statuses: [0, 200] },
            },
          },
          {
            urlPattern: /\/assets\/images\/.*\.(png|svg|webp|jpg|jpeg)$/,
            handler: 'CacheFirst',
            options: {
              cacheName: 'bageur-images',
              expiration: { maxEntries: 80, maxAgeSeconds: 60 * 60 * 24 * 30 },
              cacheableResponse: { statuses: [0, 200] },
            },
          },
          {
            urlPattern: ({ url }) => /\/api\/(register|midtrans|registrations\/status|school-options\/match)/.test(url.pathname),
            handler: 'NetworkOnly',
          },
        ],
      },
      devOptions: { enabled: false },
    }),
  ],
})
