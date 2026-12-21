// Icons for social media links. The one shown is chosen from the link's address, then its name.
export interface Social { name: string; url: string }

const PATHS: [RegExp, string][] = [
  [/facebook|fb\.com/i, '<path d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v7h4v-7h3l1-4h-4V8z"/>'],
  [/instagram/i, '<rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17 7h.01"/>'],
  [/youtu/i, '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="M10 9l5 3-5 3z"/>'],
  [/linkedin/i, '<path d="M5 9v11M5 5h.01M10 20V9M10 13c1-5 9-5 9 1v6"/>'],
  [/twitter|\/\/x\.com|^x$/i, '<path d="M4 4l16 16M20 4L4 20"/>'],
  [/whatsapp|wa\.me/i, '<path d="M3 21l1.7-4.8A8.5 8.5 0 1 1 8 19.4zM9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.8-2.3-1.1-1 1c-1.2-.5-2.3-1.6-2.8-2.8l1-1L10.3 7z"/>'],
  [/google|g\.page|maps/i, '<path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'],
];
const LINK = '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>';

export function socialIcon({ name, url }: Social): string {
  const path = (PATHS.find(([match]) => match.test(url)) ?? PATHS.find(([match]) => match.test(name)))?.[1] ?? LINK;
  return `<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${path}</svg>`;
}
