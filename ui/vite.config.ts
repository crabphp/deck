import react from '@vitejs/plugin-react';
import { defineConfig } from 'vitest/config';

export default defineConfig({
  plugins: [react()],
  // The panel may be at any path: the page's <base> says which, and everything is asked for beneath it.
  base: './',
  // PHP puts each request's own number here; see ShowApp.
  html: { cspNonce: '%DECK_NONCE%' },
  build: {
    outDir: '../resources/dist',
    emptyOutDir: true,
    // Everything is a file of its own: the page's policy allows nothing inline.
    assetsInlineLimit: 0,
    modulePreload: false,
  },
  test: { environment: 'jsdom', include: ['tests/**/*.test.{ts,tsx}'] },
});
