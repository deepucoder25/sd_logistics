# Site images

Add files here, then run `npm run build`. A missing image is simply not shown.

| Path | Used for |
| --- | --- |
| `logo/` (first image) | Header and footer logo. Also the favicon, unless `logo/icon.png` (a square icon) is there too. |
| `hero-*.jpg` | Home page hero background, also used for social-media previews. Any name starting with `hero`, e.g. `hero-packed-household-goods-in-truck.jpg`. |
| `services/<service-slug>.jpg` | Photo on that service page, for example `services/web-design.jpg`. |
| `gallery/` | The photo gallery. The file name becomes the caption, so keep it descriptive. |
| `faces/` | Up to three small customer or team photos for the "Happy customers" badge on the home page. |

Videos (`.mp4`) go in `assets/video/` and appear on the video gallery page.

Certificates (`.pdf`) go in `assets/certificates/` and appear on `/certificates/` (About Us menu). The file name becomes the title, e.g. `gst-registration-certificate.pdf`.

Use lowercase, hyphenated names. Images are resized and converted to WebP by the build, kept under 100 KB on desktop and 50 KB on phones.
