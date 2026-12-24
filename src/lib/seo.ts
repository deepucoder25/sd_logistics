import { site } from '../config/site';
import { assets } from './assets';
import type { PageContent } from './api';

export interface Crumb { name: string; href: string }

/** The values that {{tokens}} in stored content stand for. */
export const fillValues = (): Record<string, string> => ({
  company: site.name,
  phone: site.phone,
  address: site.addressText,
  year: String(site.established ?? ''),
  city: site.homeCity,
});

/** Replaces {{tokens}} in stored content with values from the central configuration. */
export function fill(text: string): string {
  const values = fillValues();
  return text.replace(/\{\{(\w+)\}\}/g, (_, key) => values[key] ?? '');
}

export function fillPage(page: PageContent): PageContent {
  return JSON.parse(JSON.stringify(page), (_, v) => (typeof v === 'string' ? fill(v) : v));
}

export const absolute = (path: string, base: URL | undefined) => new URL(path, base).href;

export function breadcrumbLd(crumbs: Crumb[], base: URL | undefined) {
  return {
    '@type': 'BreadcrumbList',
    itemListElement: crumbs.map((c, i) => ({
      '@type': 'ListItem', position: i + 1, name: c.name, item: absolute(c.href, base),
    })),
  };
}

export function businessLd(base: URL | undefined) {
  return {
    '@type': site.schemaType,
    '@id': absolute('/#business', base),
    name: site.name,
    url: absolute('/', base),
    telephone: site.phoneIntl,
    ...(site.priceRange ? { priceRange: site.priceRange } : {}),
    ...(assets.logo ? { logo: absolute(assets.logo[0]!.src, base) } : {}),
    ...(assets.hero ? { image: absolute(assets.hero[1]!.src, base) } : {}),
    ...(site.email ? { email: site.email } : {}),
    ...(site.established ? { foundingDate: String(site.established) } : {}),
    ...(site.gstin ? { taxID: site.gstin } : {}),
    address: {
      '@type': 'PostalAddress',
      streetAddress: site.address.street,
      addressLocality: site.address.locality,
      addressRegion: site.address.region,
      postalCode: site.address.postalCode,
      addressCountry: site.address.country,
    },
  };
}

/** A service offered by the business; pages that use it include businessLd, which the provider points to. */
export const serviceLd = (name: string, url: string, base: URL | undefined, areaServed: object) =>
  ({ '@type': 'Service', name, serviceType: name, url, areaServed, provider: { '@id': absolute('/#business', base) } });

export const faqLd = (faqs: { question: string; answerText: string }[]) => (faqs.length === 0 ? [] : [{
  '@type': 'FAQPage',
  mainEntity: faqs.map((f) => ({ '@type': 'Question', name: f.question, acceptedAnswer: { '@type': 'Answer', text: f.answerText } })),
}]);
