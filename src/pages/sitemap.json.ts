import type { APIRoute } from 'astro';
import { getServices, getCities } from '../lib/api';
import { site as config } from '../config/site';
import { assets } from '../lib/assets';

// The fixed part of the sitemap. The backend adds blog posts and reviews and serves /sitemap.xml.

export const GET: APIRoute = async ({ site }) => {
  const [services, cities] = await Promise.all([getServices(), getCities()]);
  const urls: [string, string?][] = [
    ['/'], ['/about-us/'], ['/contact-us/'],
    ...(assets.hero || assets.gallery.length ? [['/gallery/'] as [string]] : []),
    ...(assets.certificates?.length ? [['/certificates/'] as [string]] : []),
    ...(assets.videos.length || config.youtubeVideos.length ? [['/video-gallery/'] as [string]] : []),
    ...config.contentPages.map((p): [string] => [`/${p}/`]),
    ...(services.length ? [['/services/'] as [string]] : []),
    ...services.map((s): [string, string] => [`/services/${s.slug}/`, s.updated_at]),
    ...(cities.length ? [['/locations/'] as [string]] : []),
    // A state whose only city has its name (Delhi) is left out: its page points to the city page.
    ...[...new Set(cities.map((c) => c.stateSlug))]
      .filter((s) => { const inState = cities.filter((c) => c.stateSlug === s); return !(inState.length === 1 && inState[0]!.slug === s); })
      .map((s): [string] => [`/location/${s}/`]),
    ...cities.map((c): [string, string] => [`/city/${c.slug}/`, c.updated_at]),
  ];
  return new Response(JSON.stringify({ site: site!.href.replace(/\/$/, ''), urls }));
};
