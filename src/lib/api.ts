// Server-side API access, used at build time and by server-rendered pages.
const BASE = process.env.API_URL || import.meta.env.API_URL || 'http://127.0.0.1:3000/api/v1';

export interface PageContent {
  key: string;
  title: string;
  metaTitle: string;
  metaDescription: string;
  updatedAt: string;
  intro: string;
  sections: { heading: string; html: string }[];
  faqs: { question: string; answerText: string; html: string }[];
}
export interface City { name: string; slug: string; state: string; stateSlug: string; hasOffice: number; updated_at: string }
export interface ServiceSummary { name: string; slug: string; summary: string; updated_at: string }

export async function get<T>(path: string): Promise<T | null> {
  const key = process.env.INTERNAL_API_KEY;
  const res = await fetch(BASE + path, key ? { headers: { 'X-Internal-Key': key } } : undefined);
  if (res.status === 404) return null;
  if (!res.ok) throw new Error(`API ${path} returned ${res.status}`);
  return res.json() as Promise<T>;
}

/** For content a page cannot be built without. Fails the build instead of publishing an empty page. */
export async function need<T>(path: string): Promise<T> {
  const data = await get<T>(path);
  if (data === null) throw new Error(`Missing content at ${path}. Run "npm run seed" in the backend.`);
  return data;
}

// Cached briefly so a static build asks once, while the running server still picks up changes.
const cache = new Map<string, { at: number; value: Promise<unknown> }>();
function cached<T>(path: string): Promise<T> {
  const hit = cache.get(path);
  if (hit && Date.now() - hit.at < 60_000) return hit.value as Promise<T>;
  const value = need<T>(path);
  cache.set(path, { at: Date.now(), value });
  value.catch(() => cache.delete(path));
  return value;
}
export const getServices = () => cached<ServiceSummary[]>('/services');
/** Published cities, in their set order. */
export const getCities = () => cached<City[]>('/cities');
/** The states that have published cities, each with its cities, in the cities' order. */
export const getStates = async () => {
  const cities = await getCities();
  return [...new Map(cities.map((c) => [c.stateSlug, c.state]))].map(([slug, name]) => ({ slug, name, cities: cities.filter((c) => c.stateSlug === slug) }));
};
