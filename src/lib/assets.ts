import data from '../generated/assets.json';
export interface Variant { src: string; width: number; height: number }
export const assets = data as {
  logo: Variant[] | null;
  hero: Variant[] | null;
  services: Record<string, Variant[]>;
  state: Record<string, Variant[]>;
  gallery: { caption: string; variants: Variant[] }[];
  videos: { caption: string; src: string }[];
  /** Small square faces of the crew, for avatar stacks. */
  crew?: string[];
  /** PDFs from assets/certificates/, listed on /certificates/. */
  certificates?: { slug: string; caption: string; src: string; size: number; preview: Variant[] | null }[];
};
