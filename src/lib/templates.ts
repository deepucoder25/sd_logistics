// Stand-in values used in the templates that the backend fills in (see backend/app/Libraries/Template.php).
import type { Post } from '../modules/Blog/BlogCard.astro';

export const templatePost: Post = {
  slug: '__VP_SLUG__', title: '__VP_TITLE__', excerpt: '__VP_EXCERPT__', published_at: '__VP_PUBLISHED__',
  date_label: '__VP_DATE__', image: '__VP_IMAGE__.webp', image_alt: '__VP_IMAGE_ALT__',
};
