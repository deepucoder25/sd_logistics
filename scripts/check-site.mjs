// Crawls a running site and checks links, metadata, headings, images and structured data.
// Usage: node scripts/check-site.mjs [base-url]
const base = new URL(process.argv[2] ?? 'http://127.0.0.1:4321');
// The folder the site sits in, such as "/mysite". Pages are listed below without it.
const folder = base.pathname.replace(/\/+$/, '');
const at = (path) => new URL(folder + path, base);
const inside = (path) => (folder && path.startsWith(folder + '/') ? path.slice(folder.length) : path);
const problems = [];
const pages = new Map();
const queue = ['/'];
const seen = new Set(queue);
const enqueue = (path) => { if (!seen.has(path)) { seen.add(path); queue.push(path); } };

const sitemap = await (await fetch(at('/sitemap.xml'))).text();
const listed = [...sitemap.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => inside(new URL(m[1]).pathname));
listed.forEach(enqueue);

const attr = (tag, name) => tag.match(new RegExp(`\\s${name}="([^"]*)"`))?.[1];

while (queue.length) {
  const path = queue.shift();
  const res = await fetch(at(path), { redirect: 'manual' });
  if (res.status !== 200) { problems.push(`${path}: status ${res.status}`); continue; }
  if (!res.headers.get('content-type')?.includes('html')) continue;
  const html = await res.text();
  const noindex = /<meta name="robots" content="noindex/.test(html);
  if (path === '/admin/') { if (!noindex) problems.push('/admin/ must be noindex'); continue; }

  for (const [tag] of html.matchAll(/<a\s[^>]*>/g)) {
    const href = attr(tag, 'href');
    if (!href?.startsWith('/') && !href?.startsWith('#')) continue;
    if (href.startsWith('#')) {
      if (!html.includes(`id="${href.slice(1)}"`)) problems.push(`${path}: missing anchor ${href}`);
      continue;
    }
    if (folder && !href.startsWith(folder + '/')) problems.push(`${path}: link outside the site folder ${href}`);
    const target = inside(href.split(/[?#]/)[0]);
    if (/\.(webp|jpe?g|png|svg|mp4|pdf)$/i.test(target)) continue; // a file, not a page
    if (!target.endsWith('/')) problems.push(`${path}: link without trailing slash ${href}`);
    enqueue(target);
  }
  for (const [tag] of html.matchAll(/<img\s[^>]*>/g)) {
    for (const name of ['alt', 'width', 'height']) {
      if (attr(tag, name) === undefined) problems.push(`${path}: image without ${name}`);
    }
    const src = attr(tag, 'src');
    if (src?.startsWith('/') && !(await fetch(new URL(src, base))).ok) problems.push(`${path}: missing image ${src}`);
  }
  const title = html.match(/<title>([^<]*)<\/title>/)?.[1];
  const description = html.match(/<meta name="description" content="([^"]*)"/)?.[1];
  const canonical = html.match(/<link rel="canonical" href="([^"]*)"/)?.[1];
  const h1 = (html.match(/<h1[\s>]/g) ?? []).length;
  if (!title) problems.push(`${path}: no title`);
  if (!description) problems.push(`${path}: no description`);
  if (h1 !== 1) problems.push(`${path}: ${h1} h1 elements`);
  if (!noindex && (!canonical || inside(new URL(canonical).pathname) !== path)) problems.push(`${path}: canonical is ${canonical}`);
  if (/\{\{|\bundefined\b|\[object Object\]/.test(html.replace(/<script[\s\S]*?<\/script>/g, ''))) problems.push(`${path}: unrendered value`);
  for (const [, json] of html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)) {
    try {
      const data = JSON.parse(json);
      if (data['@context'] !== 'https://schema.org' || !data['@graph']?.every((n) => n['@type'])) throw new Error();
    } catch { problems.push(`${path}: invalid JSON-LD`); }
  }
  const main = html.match(/<main[^>]*>([\s\S]*)<\/main>/)?.[1] ?? '';
  const words = main.replace(/<(script|style|form|svg|booking-form)[\s\S]*?<\/\1>/g, ' ').replace(/<[^>]+>/g, ' ')
    .split(/\s+/).filter((w) => /[a-z0-9]/i.test(w)).length;
  pages.set(path, { title, description, noindex, words });
}

for (const field of ['title', 'description']) {
  const by = new Map();
  for (const [path, p] of pages) if (!p.noindex) by.set(p[field], [...(by.get(p[field]) ?? []), path]);
  for (const paths of by.values()) if (paths.length > 1) problems.push(`duplicate ${field}: ${paths.join(', ')}`);
}
for (const path of listed) if (pages.get(path)?.noindex) problems.push(`${path}: noindex page listed in sitemap`);
const robots = await (await fetch(at('/robots.txt'))).text();
if (!robots.includes('Sitemap:')) problems.push('robots.txt has no sitemap line');
if ((await fetch(at('/no-such-page/'))).status !== 404) problems.push('unknown address does not return 404');
if ((await fetch(at('/about-us'), { redirect: 'manual' })).status !== 301) problems.push('no trailing-slash redirect');

console.table([...pages].map(([path, p]) => ({ path, words: p.words, indexed: !p.noindex })));
console.log(`${pages.size} pages checked, ${listed.length} in sitemap.`);
if (problems.length) { console.log(problems.join('\n')); process.exitCode = 1; }
else console.log('No problems found.');
