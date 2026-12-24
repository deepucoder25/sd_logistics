// Optimises the images in ../assets/img into public/img and records what exists.
// Components only render an image that appears in the manifest, so missing files are never referenced.
import { copyFileSync, existsSync, mkdirSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { dirname, extname, join, parse } from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const source = join(root, 'assets', 'img');
const out = join(root, 'public', 'img');
const IMAGE = /\.(png|jpe?g|webp|avif|svg)$/i;

const list = (dir) =>
  existsSync(dir) ? readdirSync(dir).filter((f) => IMAGE.test(f) && extname(f)).sort() : [];
const slug = (name) => parse(name).name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

async function image(file, folder, name, widths, quality = 74) {
  mkdirSync(join(out, folder), { recursive: true });
  const variants = [];
  // A photo is never enlarged, so widths past the original would only repeat the largest file: make it once.
  const meta = await sharp(file).metadata();
  const original = (meta.orientation ?? 1) >= 5 ? meta.height : meta.width; // phone photos turned on their side
  const usable = widths.filter((w) => w < original);
  if (usable.length < widths.length) usable.push(widths.find((w) => w >= original));
  for (const width of usable) {
    const target = `${name}-${width}.webp`;
    // Keep each file under its size limit (about 50 KB on phones, 100 KB on desktop) by lowering quality a little at a time.
    const limit = (width <= 768 ? 50 : 100) * 1024;
    let info;
    for (let q = quality; q >= 20; q -= 6) {
      info = await sharp(file).rotate().resize({ width, withoutEnlargement: true }).webp({ quality: q, effort: 6 })
        .toFile(join(out, folder, target));
      if (info.size <= limit) break;
    }
    variants.push({ src: `/img/${folder}/${target}`, width: info.width, height: info.height });
  }
  return variants;
}

rmSync(out, { recursive: true, force: true });
const manifest = { logo: null, hero: null, services: {}, gallery: [], videos: [], crew: [] };

// Logo: the first image in assets/img/logo/ (icon.* in the same folder, if present, is used only for the favicon).
const logos = list(join(source, 'logo'));
const logo = logos.find((f) => slug(f) !== 'icon');
if (logo) {
  const file = join(source, 'logo', logo);
  manifest.logo = await image(await sharp(file).trim().png().toBuffer(), 'brand', slug(logo), [640]);

  // Favicons: icon.* if there is one, otherwise the whole logo, centred on a white square.
  const iconFile = join(source, 'logo', logos.find((f) => slug(f) === 'icon') ?? logo);
  const emblem = await sharp(await sharp(iconFile).flatten({ background: '#ffffff' }).png().toBuffer())
    .resize(256, 256, { fit: 'contain', background: '#ffffff', kernel: 'lanczos3' }).png().toBuffer();
  const icon = (size) => sharp(emblem).resize(size, size).png().toBuffer();
  const pub = join(root, 'public');
  writeFileSync(join(pub, 'favicon.png'), await icon(192));
  writeFileSync(join(pub, 'apple-touch-icon.png'), await sharp(await icon(180)).flatten({ background: '#ffffff' }).png().toBuffer());
  // An .ico file is a small header followed here by one 48px PNG.
  const png = await icon(48);
  const head = Buffer.alloc(22);
  head.writeUInt16LE(1, 2); head.writeUInt16LE(1, 4); head[6] = 48; head[7] = 48;
  head.writeUInt16LE(1, 10); head.writeUInt16LE(32, 12); head.writeUInt32LE(png.length, 14); head.writeUInt32LE(22, 18);
  writeFileSync(join(pub, 'favicon.ico'), Buffer.concat([head, png]));
}

// The home page photo may sit in assets/ or assets/img/, with a name starting with hero (hero.jpg, hero-packed-goods.jpg).
const hero = [source, join(source, '..')]
  .flatMap((dir) => list(dir).filter((f) => /^hero(-|$)/.test(slug(f))).map((f) => join(dir, f)))[0];
if (hero) manifest.hero = await image(hero, 'site', slug(parse(hero).base), [768, 1280, 1920], 50);

// One photo per service, named after the service: assets/img/services/<service-slug>.jpg
for (const f of list(join(source, 'services'))) {
  manifest.services[slug(f)] = await image(join(source, 'services', f), 'services', slug(f), [480, 960]);
}

// Gallery files are captioned from their file names.
const caption = (name) => slug(name).replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase());
for (const f of list(join(source, 'gallery'))) {
  manifest.gallery.push({ caption: caption(f), variants: await image(join(source, 'gallery', f), 'gallery', slug(f), [480, 960, 1600], 68) });
}

// Up to three small round faces for the "happy customers" badge: assets/img/faces/*.jpg
for (const [i, f] of list(join(source, 'faces')).slice(0, 3).entries()) {
  mkdirSync(join(out, 'site'), { recursive: true });
  const name = `face-${i + 1}.webp`;
  await sharp(join(source, 'faces', f)).rotate().resize(96, 96, { fit: 'cover' }).webp({ quality: 80 }).toFile(join(out, 'site', name));
  manifest.crew.push(`/img/site/${name}`);
}

const videos = join(source, '..', 'video');
const videoOut = join(root, 'public', 'videos');
rmSync(videoOut, { recursive: true, force: true });
for (const f of existsSync(videos) ? readdirSync(videos).filter((n) => /\.mp4$/i.test(n)).sort() : []) {
  mkdirSync(videoOut, { recursive: true });
  copyFileSync(join(videos, f), join(videoOut, `${slug(f)}.mp4`));
  manifest.videos.push({ caption: caption(f), src: `/videos/${slug(f)}.mp4` });
}

// Certificates (.pdf) go in assets/certificates/ and are listed on /certificates/. The file name becomes the title.
// An image with the same name (gst-registration-certificate.jpg) is shown as the preview of that PDF.
const certs = join(source, '..', 'certificates');
const certOut = join(root, 'public', 'certificates');
rmSync(certOut, { recursive: true, force: true });
manifest.certificates = [];
for (const f of existsSync(certs) ? readdirSync(certs).filter((n) => /\.pdf$/i.test(n)).sort() : []) {
  mkdirSync(certOut, { recursive: true });
  copyFileSync(join(certs, f), join(certOut, `${slug(f)}.pdf`));
  const pic = list(certs).find((n) => slug(n) === slug(f));
  manifest.certificates.push({
    slug: slug(f), caption: caption(f), src: `/certificates/${slug(f)}.pdf`, size: statSync(join(certs, f)).size,
    preview: pic ? await image(join(certs, pic), 'certificates', slug(f), [480, 800], 70) : null,
  });
}
mkdirSync(join(root, 'src', 'generated'), { recursive: true });
writeFileSync(join(root, 'src', 'generated', 'assets.json'), JSON.stringify(manifest, null, 2));
const found = [logo && 'logo', hero && 'hero', ...Object.keys(manifest.services)].filter(Boolean);
console.log(found.length ? `Prepared images: ${found.join(', ')}` : 'No images in assets/img. Pages will render without photos.');
