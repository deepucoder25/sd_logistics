# Website Framework

A starter for business websites: an Astro website, a PHP (CodeIgniter 4) backend and an admin panel. The live server needs only PHP; Node.js is used on your computer to build the website.

What you get out of the box: home page, about, services (one page per service), how it works, why choose us, FAQs, contact form, blog, reviews (customers can write one, you approve it), photo and video gallery, privacy and terms pages, sitemap, search-engine data, and an admin panel for enquiries, blog, media, reviews and contact details.

## Naya website kaise banaye (quick start)

1. Is poore folder ko copy karein aur naye naam se rakhein, jaise `C:\xampp\htdocs\my-new-site`.
2. Company details badlein: `app/Config/Site.php` (naam, phone, WhatsApp, address, menu, tagline).
3. Text badlein: `content/pages/*.md` (har page ka text) aur `content/services/*.md` (har service ki ek file).
4. Photos daalein: logo `assets/img/logo/`, service photos `assets/img/services/<service-slug>.jpg`, gallery `assets/img/gallery/` (dekhein `assets/img/README.md`).
5. Rang aur font badlein: `src/styles/global.css` (brand colours `--color-brand-*`, `--color-accent`, `--color-navy`).
6. Project folder me terminal kholkar chalayein:

```sh
npm run setup                                   # first time only
C:\xampp\php\php.exe spark app seed             # loads the text from content/ into the database
C:\xampp\php\php.exe spark app service publish all
npm run build
npm start                                       # http://localhost:4321  (admin: /admin/)
```

Admin user banane ke liye (password kam se kam 12 characters):

```sh
$env:ADMIN_PASSWORD="your-strong-password"; C:\xampp\php\php.exe spark app admin create yourname owner
```

Run these commands from the project folder: they use the database set in `.env`, the same one `npm start` uses. Start MySQL in the XAMPP control panel first.

**Note for this laptop:** Windows Smart App Control blocks the native Rollup file that the build uses. This copy's `node_modules` already holds the WASM version, so `npm run build` works. If you run `npm run setup` again, the native version comes back and the build is blocked. Either copy `node_modules` from a working project, or add `"rollup": "npm:@rollup/wasm-node@^4.71.1"` to `overrides` in `package.json` before `npm run setup`.

## Folders

```
assets/img/   Your logo and photos (see assets/img/README.md)
app/          PHP backend (CodeIgniter 4)
src/          Website and admin panel (Astro)
public/       index.php, favicon, prepared images
content/      Text of pages, services and starter blog posts
release/      Made by "npm run build": exactly what is uploaded to the server
docs/         Uploading, backup and restore
```

The live address is `SITE_URL` in `.env`. If the site sits in a folder of a domain (`https://example.com/folder/`), put the folder in that address: the build adds it to every link, and `npm start` then serves the site at `http://localhost:4321/folder/`. Build and upload again whenever the address changes.

## Where things are

```
app/Config/Site.php   company name, phone, address, tagline, ratings, menu: change them here only
app/Modules/          PHP, one folder per module (Auth, Blog, Contacts, Dashboard, Gallery, Pages, Reviews, Services, Settings)
app/Database/schema.sql   the database tables
src/modules/Template  header, footer, page layout used by every page
src/modules/Home      the home page, one file per section
src/modules/...       sections belonging to Blog, Contacts, Reviews, Services
src/pages/            one file per address: prepares the data and lists the sections
src/styles/global.css colours, fonts and shared styles
```

## Run on your computer

Needs Node.js 20.18 or newer and PHP 8.2 or newer (XAMPP's PHP is found automatically; otherwise set `PHP_BIN`).

```sh
npm run setup     # first time, or when packages change
npm run build     # after code or content changes
npm run uploaded  # after uploading; the next build puts only changed files in "update"
npm start         # http://localhost:4321  (admin: /admin/). Another port: set WEB_PORT
npm run dev       # for editing pages: Astro on 4321, PHP API on 3000
```

`npm start` serves the `release` folder, so build again to see changes. There is no need to restart it after a build.
In `npm run dev`, the blog, article and review pages show placeholders such as `__VP_TITLE__`: PHP fills them only in a built site.

PHP packages are in `vendor`. To change them you need Composer: `composer update --no-dev`.

## Database and admins

Locally the data is in the MySQL database `sd_logistics`, with XAMPP's user `root` and no password. If yours differs, add `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` or `DB_PASSWORD` to `.env`. `migrate` makes the database and its tables if they are missing. On the live server the setup page asks for the database. Commands, run in the project folder:

```sh
php spark app migrate
php spark app seed                      # loads page text; new services start as drafts
php spark app service publish all       # or: service publish <slug>
php spark app admin create yourname owner      # password from the ADMIN_PASSWORD variable, 12+ characters
php spark app admin password yourname
php spark app backup
```

Run `php spark app` alone to see every command.

Each new enquiry is saved in the database and emailed with the settings in `mailsetup.php`, only to the address in `mailTo`. That file is not in git, so keep a copy of it. If the email fails, the enquiry is still saved and the reason is in `writable/logs`. After changing the mailbox password, change it in `mailsetup.php`, build and upload again.

| Role | Modules |
| --- | --- |
| owner | Everything |
| operations | Enquiries |
| editor | Blog, media, reviews |

## Editing content

| What | How | Appears |
| --- | --- | --- |
| Blog posts | Admin | `/blog/` at once, home page after a rebuild and upload |
| Reviews | Admin (approved only) | `/reviews/` at once; the newest 5-star reviews also slide on the home page |
| Page and service text | Edit `content/*.md`, `php spark app seed` | After a rebuild |
| Mobile, WhatsApp, email, address, social links | Admin → Settings | At once; search engines see it after the next build and upload |
| Menu and other company details | `app/Config/Site.php` (desktop menu: `src/modules/Template/Header.astro`) | After a rebuild |
| Publish or hide a service | `php spark app service publish\|unpublish <slug>` | After a rebuild |
| Redirect an old address | `php spark app redirect add /old/ /new/` | At once, only for addresses with no page |

### Content files

Every file in `content/` starts with a header, then `---`, then the text in Markdown:

```
title: Page heading
metaTitle: Title shown in Google and the browser tab
metaDescription: One or two sentences shown in Google
---
Intro paragraph.

## A section heading

Section text.

## FAQ

### A question?

The answer.
```

- Service files also take `summary:` (one line for the services list) and `order:` (1, 2, 3 ... their place in lists). The file name is the address: `content/services/web-design.md` becomes `/services/web-design/`.
- `{{company}}`, `{{phone}}`, `{{address}}`, `{{city}}` and `{{year}}` are replaced with the values from `app/Config/Site.php`.
- A new simple page: add `content/pages/<name>.md`, add `<name>` to `contentPages` in `app/Config/Site.php`, seed and build. It appears at `/<name>/`.
- On `/how-it-works/`, sections whose heading starts with a number (`## 1. Enquiry`) are shown as a timeline.

### Adding a new section or page

- A home page section: make a file in `src/modules/Home/`, then add it to `src/pages/index.astro` where it should appear.
- A page with its own design: make `src/pages/<name>.astro` (copy `about-us.astro` as a start) and add it to the menu and to `src/pages/sitemap.json.ts`.
- A field on the enquiry form: add it to `src/modules/Contacts/BookingForm.astro`, to `app/Modules/Contacts/Controllers/Contacts.php` (the `$row` list) and as a column in `app/Database/schema.sql` (and `Schema::ADDED_COLUMNS` for a site that is already live).

## Checks

```sh
npm test                                 # API tests against PHP, on a throwaway database
node scripts/check-site.mjs              # links, titles, images, JSON-LD (with npm start running)
```

## Before going live

- Replace every placeholder in `app/Config/Site.php` and `content/`, including the privacy policy and terms (have them checked for your business).
- Rename, rewrite or delete the three sample services in `content/services/` and the sample blog post in `content/blogs/`.
- Add your logo and photos, then `npm run build`.
- Set `SITE_URL` in `.env` to the live address and build again. See `docs/DEPLOYMENT.md` for uploading.
