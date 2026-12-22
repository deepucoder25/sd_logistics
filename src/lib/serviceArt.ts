// Drawings for services, shared by the service cards and the service pages (inline SVG, no icon font).

// Icon paths by service slug (24x24, stroke). An unknown slug falls back to the box icon.
export const icons: Record<string, string> = {
  'home-shifting': '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M9 20v-5h6v5"/>',
  'office-shifting': '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2M10 21v-3h4v3"/>',
  'car-transportation': '<path d="M3 16v-3l2-5h14l2 5v3"/><path d="M3 16h18"/><circle cx="7.5" cy="17" r="2"/><circle cx="16.5" cy="17" r="2"/><path d="M6 12h12"/>',
  'logistics-services': '<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><path d="M8.3 7.2 10.8 16M15.7 7.2 13.2 16M8.5 6h7"/>',
  'road-transportation': '<path d="M2 6h11v10H2z"/><path d="M13 9h4l4 4v3h-8"/><circle cx="6" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/>',
  'cargo-services': '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9M8 5.2l8 4.6"/>',
  'warehousing': '<path d="M2 9 12 4l10 5v11H2z"/><path d="M6 20v-8h12v8M6 15h12M6 18h12"/>',
  'iba-approved-packers-movers': '<path d="M3 9 12 4l9 5"/><path d="M4 20h16M5 9v8M9.5 9v8M14.5 9v8M19 9v8M3 9h18"/>',
};
export const fallback = icons['cargo-services']!;

// Drawn scenes (viewBox 0 0 320 220) for services that have no photo yet. A service with neither shows a large
// outline of its icon. Office shifting: a desk with a computer, a plant and a mug, beside a stack of cartons.
export const scenes: Record<string, string> = {
  'office-shifting': `
    <ellipse cx="160" cy="198" rx="146" ry="13" fill="#000" opacity=".2"/>
    <g opacity=".16" fill="none" stroke="#fff" stroke-width="2">
      <rect x="22" y="22" width="72" height="54" rx="4"/><path d="M58 22v54M22 49h72"/>
      <circle cx="262" cy="42" r="14"/><path d="M262 34v8l6 4"/>
    </g>
    <g class="scene-desk">
      <rect x="34" y="128" width="154" height="9" rx="2" fill="#fff"/>
      <rect x="42" y="137" width="7" height="58" rx="1" fill="#ececec"/>
      <rect x="128" y="137" width="52" height="44" rx="2" fill="#f5f5f5"/>
      <path d="M128 151h52M128 166h52" stroke="#dcdcdc" stroke-width="1.5"/>
      <path d="M149 144h10M149 159h10M149 174h10" stroke="#bdbdbd" stroke-width="2.4" stroke-linecap="round"/>
      <rect x="173" y="181" width="7" height="14" rx="1" fill="#ececec"/>
      <rect x="62" y="72" width="76" height="50" rx="4" fill="#1d1d1d"/>
      <rect class="scene-screen" x="66" y="76" width="68" height="40" rx="2" fill="#2f2f2f"/>
      <rect x="74" y="98" width="8" height="12" rx="1" fill="#ff4d5e"/>
      <rect x="86" y="91" width="8" height="19" rx="1" fill="#fff" opacity=".85"/>
      <rect x="98" y="95" width="8" height="15" rx="1" fill="#ff4d5e"/>
      <rect x="110" y="85" width="8" height="25" rx="1" fill="#fff" opacity=".85"/>
      <path d="M93 122h14l3 6H90z" fill="#1d1d1d"/>
      <rect x="141" y="122" width="36" height="6" rx="1.5" fill="#d6d6d6"/>
      <rect x="40" y="112" width="14" height="16" rx="2" fill="#f2f2f2"/>
      <path d="M47 112c-7-6-9-14-5-20 4 4 6 10 5 20zM47 112c5-8 11-11 17-10-2 6-8 10-17 10zM47 112c-2-9 0-17 5-21 3 6 1 14-5 21z" fill="#fff"/>
      <path d="M118 116h9v12h-9z" fill="#fff"/><path d="M127 119h3a2.5 2.5 0 0 1 0 5h-3" fill="none" stroke="#fff" stroke-width="2"/>
    </g>
    <g class="scene-boxes">
      <rect x="198" y="142" width="66" height="54" rx="2" fill="#e5b072"/>
      <rect x="198" y="142" width="66" height="9" fill="#d69b56"/>
      <rect x="227" y="142" width="9" height="54" fill="#d4a062" opacity=".9"/>
      <rect x="206" y="162" width="18" height="13" rx="1.5" fill="#fff"/>
      <path d="M209 166h12M209 170h8" stroke="#c9c9c9" stroke-width="1.5"/>
      <rect x="208" y="102" width="52" height="40" rx="2" fill="#efc28a"/>
      <rect x="208" y="102" width="52" height="8" fill="#dea862"/>
      <rect x="230" y="102" width="8" height="40" fill="#dba86b" opacity=".9"/>
      <path d="M244 126v-10m0 0-3 3m3-3 3 3M252 126v-10m0 0-3 3m3-3 3 3" fill="none" stroke="#8a5a2b" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
      <rect x="268" y="162" width="36" height="34" rx="2" fill="#dda566"/>
      <rect x="268" y="162" width="36" height="7" fill="#cc9150"/>
      <rect x="282" y="162" width="7" height="34" fill="#cf9a5d" opacity=".9"/>
      <rect x="272" y="175" width="8" height="12" rx="1" fill="#fff" opacity=".9"/>
    </g>`,
};
