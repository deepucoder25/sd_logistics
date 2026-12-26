// Runs the whole project from one place. PHP serves the site and API; Node is only needed here to build it.
//   npm run build   make the "release" folder: exactly what goes on the server by FTP
//                   and "update": only the files that changed since the last upload
//   npm run uploaded  run after uploading, so the next "update" starts from there
//   npm start       serve that folder on this computer, at http://localhost:4321
//   npm run dev     Astro dev server with the PHP API, for editing pages
//   npm run setup   install the packages the website build needs
const { spawn, spawnSync } = require('node:child_process');
const { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, renameSync, rmSync, rmdirSync, writeFileSync } = require('node:fs');
const { createHash, randomBytes } = require('node:crypto');
const { dirname, join, relative } = require('node:path');

// PHP is in app/, the Astro website in src/, and what both serve in public/.
const root = __dirname;
const release = join(__dirname, 'release');
const php = process.env.PHP_BIN || (existsSync('C:/xampp/php/php.exe') ? 'C:/xampp/php/php.exe' : 'php');

const envFile = () => (existsSync(join(root, '.env')) ? readFileSync(join(root, '.env'), 'utf8') : '');

// The MySQL database on this computer, as XAMPP sets it up. A DB_ line in .env replaces a value.
const database = Object.fromEntries(Object.entries({ DB_HOST: '127.0.0.1', DB_PORT: '3306', DB_NAME: 'sd_logistics', DB_USER: 'root', DB_PASSWORD: '' })
  .map(([name, value]) => [name, process.env[name] || envFile().match(new RegExp(`^${name}=(.*)$`, 'm'))?.[1].trim() || value]));

// The database and uploads on this computer are the same, whichever folder serves them.
const localData = {
  ...database,
  APP_PRODUCTION: '0',
  UPLOAD_DIR: join(root, 'storage', 'uploads'),
  BACKUP_DIR: join(root, 'backups'),
};

const servePhp = (port, folder, env = {}, stdio = 'inherit') =>
  spawn(php, ['-S', `127.0.0.1:${port}`, '-t', folder, join(folder, 'index.php')], { env: { ...process.env, ...localData, ...env }, stdio });

function run(command, cwd, env = process.env) {
  const result = spawnSync(command, { cwd, env, stdio: 'inherit', shell: true });
  if (result.status !== 0) throw new Error(`"${command}" failed in ${cwd}`);
}

// The live address. A path in it (https://host/folder/) means the site sits in that folder of the server.
const siteUrl = () => new URL(process.env.SITE_URL || envFile().match(/^SITE_URL=(.+)$/m)?.[1].trim() || 'http://localhost:4321');
const basePath = () => siteUrl().pathname.replace(/\/+$/, '');

// The pages are written for the top of a domain. For a folder, the folder name is added to every address.
function moveInto(folder, base) {
  const origin = siteUrl().origin;
  const inside = base.slice(1) + '/';
  for (const entry of readdirSync(folder, { withFileTypes: true, recursive: true })) {
    const file = join(entry.parentPath, entry.name);
    const type = entry.name.match(/\.(html|css|js|txt)$/)?.[1];
    if (!entry.isFile() || !type) continue;
    let text = readFileSync(file, 'utf8');
    text = text.split(`${origin}/`).map((part, i) => (i && !part.startsWith(inside) ? inside + part : part)).join(`${origin}/`);
    if (type === 'html') {
      text = text.replace(/(\s(?:href|src|action|poster|data-[a-z-]+)=")\/(?!\/)/g, `$1${base}/`)
        .replace(/(\ssrcset=")([^"]*)/g, (all, start, list) => start + list.replace(/(^|,\s*)\/(?!\/)/g, `$1${base}/`));
    }
    if (type === 'html' || type === 'css') text = text.replace(/(url\(\s*["']?)\/(?!\/)/g, `$1${base}/`);
    // In scripts only files and the API: other strings starting with "/" are API routes, added to the API address.
    if (type === 'html' || type === 'js') text = text.replace(/(["'`])\/(api\/v1|_astro\/|img\/|videos\/)/g, `$1${base}/$2`);
    writeFileSync(file, text);
  }
}

// Company details from app/Config/Site.php, for the Astro pages.
// Contact details and social links saved in the live admin panel are built into the pages too.
async function writeSiteDetails() {
  run(`"${php}" spark app site`, root);
  const url = siteUrl();
  if (/^(localhost|127\.0\.0\.1)$/.test(url.hostname)) return;
  const saved = await fetch(new URL('api/v1/site', url.href.replace(/\/?$/, '/')), { signal: AbortSignal.timeout(15000) })
    .then((r) => (r.ok ? r.json() : null), () => null);
  if (!saved) return console.log('Could not read the details saved in the live admin panel; app/Config/Site.php is used.');
  const file = join(root, 'src', 'generated', 'site.json');
  const comp = JSON.parse(readFileSync(file, 'utf8'));
  for (const key of ['phone', 'whatsapp', 'mail', 'address', 'social']) if (saved[key] !== undefined) comp[key] = saved[key];
  if (saved.phone) comp.phoneIntl = `+91${saved.phone}`;
  // The street line is the start of the address, up to the city.
  if (saved.address) comp.address1 = saved.address.split(new RegExp(`,?\\s*${comp.city}`, 'i'))[0];
  writeFileSync(file, JSON.stringify(comp, null, 2));
}

async function build() {
  await writeSiteDetails();
  run(`"${php}" spark app migrate`, root, { ...process.env, ...localData });
  // The website reads its content from the API while building.
  const port = Number(process.env.BUILD_API_PORT || 3999);
  const url = `http://127.0.0.1:${port}/api/v1`;
  const key = randomBytes(24).toString('hex');
  const api = servePhp(port, join(root, 'public'), { INTERNAL_API_KEY: key }, 'ignore');
  try {
    let up = false;
    for (let i = 0; i < 60 && !up; i++) {
      up = await fetch(`${url}/health`).then((r) => r.ok, () => false);
      if (!up) await new Promise((r) => setTimeout(r, 500));
    }
    if (!up) throw new Error(`The PHP API did not start. Check that PHP 8.2+ is at "${php}" and port ${port} is free.`);
    // On the server the website and API share one address, so browsers use a path, not a host name.
    run('npm run assets && npx astro build', root, { ...process.env, SITE_URL: siteUrl().href, API_URL: url, PUBLIC_API_URL: '/api/v1', INTERNAL_API_KEY: key });
  } finally {
    api.kill();
  }
  assemble();
}

function assemble() {
  const dist = join(root, 'dist');
  const app = join(release, 'site-app');
  rmSync(release, { recursive: true, force: true });
  cpSync(dist, release, { recursive: true });

  const base = basePath();
  if (base) moveInto(release, base);

  // Pages the backend fills in are moved out of the web folder.
  mkdirSync(join(app, 'templates'), { recursive: true });
  for (const [from, to] of [
    ['blog/index.html', 'blog-list.html'], ['blog/__VP_SLUG__/index.html', 'blog-post.html'],
    ['reviews/index.html', 'reviews.html'], ['404.html', '404.html'], ['sitemap.json', 'sitemap.json'],
  ]) renameSync(join(release, from), join(app, 'templates', to));
  // An empty folder left behind would be served instead of the page.
  for (const folder of ['blog/__VP_SLUG__', 'blog', 'reviews']) rmdirSync(join(release, folder));

  for (const folder of ['app', 'vendor', 'content']) cpSync(join(root, folder), join(app, folder), { recursive: true });
  for (const folder of ['cache', 'logs', 'session']) {
    mkdirSync(join(app, 'writable', folder), { recursive: true });
    writeFileSync(join(app, 'writable', folder, 'index.html'), '');
  }
  writeFileSync(join(app, 'base.php'), `<?php return '${base}';\n`);
  // public/index.php is already in the release: Astro copies everything in public/.
  const extra = join(root, 'deploy', 'release-files');
  cpSync(join(extra, 'htaccess'), join(release, '.htaccess'));
  cpSync(join(extra, 'htaccess-deny'), join(app, '.htaccess'));

  // One setup key for this project, kept out of git. The server's setup page asks for it.
  const keyFile = join(root, 'deploy', 'setup-key.txt');
  if (!existsSync(keyFile)) writeFileSync(keyFile, randomBytes(12).toString('hex') + '\n');
  writeFileSync(join(app, 'install-key.php'), `<?php return '${readFileSync(keyFile, 'utf8').trim()}';\n`);

  // The mailbox that sends enquiries. The web server never shows this file.
  if (existsSync(join(root, 'mailsetup.php'))) cpSync(join(root, 'mailsetup.php'), join(app, 'mailsetup.php'));
  else console.log('No mailsetup.php: enquiries are saved but not emailed.');

  const site = siteUrl().href;
  console.log(`\nReady: ${release}\nBuilt for the address ${site}`);
  if (/localhost|127\.0\.0\.1/.test(site)) console.log('Before uploading, set SITE_URL in .env to the live address and build again.');
  collectChanges();
}

// What is on the server, as noted by "npm run uploaded": a fingerprint for every file.
const record = join(root, 'deploy', 'uploaded.json');
const fingerprints = () => Object.fromEntries(readdirSync(release, { withFileTypes: true, recursive: true })
  .filter((entry) => entry.isFile())
  .map((entry) => join(entry.parentPath, entry.name))
  .map((file) => [relative(release, file).replaceAll('\\', '/'), createHash('sha1').update(readFileSync(file)).digest('hex')]));

function collectChanges() {
  const update = join(root, 'update');
  rmSync(update, { recursive: true, force: true });
  if (!existsSync(record)) {
    console.log('Upload the whole "release" folder, then run: npm run uploaded');
    return;
  }
  const before = JSON.parse(readFileSync(record, 'utf8'));
  const changed = Object.entries(fingerprints()).filter(([file, print]) => before[file] !== print).map(([file]) => file);
  for (const file of changed) {
    mkdirSync(dirname(join(update, file)), { recursive: true });
    cpSync(join(release, file), join(update, file));
  }
  console.log(changed.length
    ? `Changed since the last upload: ${changed.length} files, in "update". Upload what is inside it, then run: npm run uploaded`
    : 'Nothing has changed since the last upload.');
}

function uploaded() {
  if (!existsSync(join(release, 'index.php'))) throw new Error('The project is not built yet. Run: npm run build');
  writeFileSync(record, JSON.stringify(fingerprints()));
  rmSync(join(root, 'update'), { recursive: true, force: true });
  console.log('Noted. The next build puts only newer changes in "update".');
}

function start() {
  if (!existsSync(join(release, 'index.php'))) {
    console.error('The project is not built yet. Run: npm run build');
    process.exit(1);
  }
  const port = Number(process.env.WEB_PORT || 4321);
  const local = `http://localhost:${port}${basePath()}`;
  console.log(`Website: ${local}/   Admin: ${local}/admin/   (Ctrl+C to stop)`);
  servePhp(port, release).on('exit', (code) => { process.exitCode = code ?? 1; });
}

async function dev() {
  await writeSiteDetails();
  const api = servePhp(3000, join(root, 'public'));
  const web = spawn('npm run assets && npx astro dev', { cwd: root, stdio: 'inherit', shell: true,
    env: { ...process.env, API_URL: 'http://127.0.0.1:3000/api/v1', PUBLIC_API_URL: 'http://localhost:3000/api/v1' } });
  web.on('exit', () => api.kill());
}

const task = { build, start, dev, uploaded, setup: () => run('npm ci', root) }[process.argv[2] || 'start'];
Promise.resolve()
  .then(task)
  .catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
  });
