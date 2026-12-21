import { defineConfig } from 'astro/config';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  site: process.env.SITE_URL || 'http://localhost:4321',
  // Plain files. Blog, reviews, sitemap and "page not found" are filled in by the PHP backend.
  output: 'static',
  trailingSlash: 'always',
  // The security policy blocks data: URLs for fonts, so small font files must stay as files.
  vite: { plugins: [tailwindcss()], build: { assetsInlineLimit: 0 } },
});
