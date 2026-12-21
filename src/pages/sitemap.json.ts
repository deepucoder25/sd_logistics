import type { APIRoute } from 'astro';
import { getServices } from '../lib/api';
import { site as config } from '../config/site';
import { assets } from '../lib/assets';

// The fixed part of the sitemap. The backend adds blog posts and reviews and serves /sitemap.xml.

export const GET: APIRoute = async ({ site }) => {
  const services = await getServices();
  const urls: [string, string?][] = [
    ['/'], ['/about-us/'], ['/contact-us/'],
    ...(assets.hero || assets.gallery.length ? [['/gallery/'] as [string]] : []),
    ...(assets.videos.length || config.youtubeVideos.length ? [['/video-gallery/'] as [string]] : []),
    ...config.contentPages.map((p): [string] => [`/${p}/`]),
    ...(services.length ? [['/services/'] as [string]] : []),
    ...services.map((s): [string, string] => [`/services/${s.slug}/`, s.updated_at]),
  ];
  return new Response(JSON.stringify({ site: site!.href.replace(/\/$/, ''), urls }));
};
