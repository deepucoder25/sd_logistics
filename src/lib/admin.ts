// Admin client. Every value from the server is inserted as text, never as HTML.
import { socialIcon } from './social';
import { editor } from './editor';

const API: string = import.meta.env.PUBLIC_API_URL || '/api/v1';
/** The website's own address, with the folder it sits in. */
const SITE = new URL(API.replace(/api\/v1\/?$/, ''), location.href).href;

type Role = 'owner' | 'operations' | 'editor';
let user: { username: string; role: Role; csrfToken: string };

type Child = Node | string | number | null | undefined | false;
function h<K extends keyof HTMLElementTagNameMap>(tag: K, props: Record<string, any> = {}, ...children: (Child | Child[])[]) {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(props)) {
    if (value === undefined || value === null || value === false) continue;
    if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
    else if (key === 'class') node.className = value;
    else if (key === 'value' || key === 'checked') (node as any)[key] = value;
    else node.setAttribute(key, value === true ? '' : String(value));
  }
  for (const c of children.flat()) if (c !== null && c !== undefined && c !== false) node.append(c instanceof Node ? c : String(c));
  return node;
}

/* ---------- Server, messages and waiting ---------- */
// A thin bar along the top shows that something is being fetched or saved.
const progress = h('div', { class: 'adm-progress', role: 'progressbar', 'aria-label': 'Working', hidden: true });
let waiting = 0;
const working = (change: number) => { waiting += change; progress.hidden = waiting === 0; };

async function api(path: string, method = 'GET', body?: unknown): Promise<any> {
  const form = body instanceof FormData;
  working(1);
  try {
    const res = await fetch(API + path, {
      method,
      credentials: 'include',
      headers: {
        ...(user ? { 'X-CSRF-Token': user.csrfToken } : {}),
        ...(body && !form ? { 'Content-Type': 'application/json' } : {}),
      },
      body: form ? body : body ? JSON.stringify(body) : undefined,
    });
    if (res.status === 401 && user) { user = undefined as any; showLogin('Please sign in again.'); }
    if (res.status === 204) return null;
    const data = res.headers.get('content-type')?.includes('json') ? await res.json() : await res.text();
    if (!res.ok) throw Object.assign(new Error([data?.message].flat().join('. ') || 'Request failed'), { status: res.status });
    return data;
  } finally {
    working(-1);
  }
}

const app = document.getElementById('app')!;
const toast = h('p', { class: 'adm-toast', role: 'status', hidden: true });
let timer: number;
function notify(message: string, error = false) {
  toast.replaceChildren(h('b', { 'aria-hidden': 'true' }, error ? '!' : '✓'), h('span', {}, message));
  toast.classList.toggle('bad', error);
  toast.hidden = true;
  void toast.offsetWidth; // starts the entrance again for a second message
  toast.hidden = false;
  clearTimeout(timer);
  timer = window.setTimeout(() => (toast.hidden = true), error ? 6000 : 3500);
}
/** Runs an action and reports any failure to the user. */
const run = (fn: () => Promise<unknown>, done?: string) => async () => {
  try {
    await fn();
    if (done) notify(done);
  } catch (e) {
    notify((e as Error).message, true);
  }
};

/** Shows a spinner on a button until the work is over, and stops a second press. */
async function busy(node: HTMLElement, work: unknown) {
  if (!(work instanceof Promise)) return;
  node.classList.add('busy');
  node.setAttribute('aria-busy', 'true');
  try { await work; } finally {
    node.classList.remove('busy');
    node.removeAttribute('aria-busy');
  }
}

/* ---------- Small pieces ---------- */
// Line icons, drawn here so the panel needs nothing from outside.
const ICONS = {
  bookings: '<rect x="3" y="4.5" width="18" height="16" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4M7.5 13.5h2M11 13.5h2M14.5 13.5h2M7.5 17h2M11 17h2"/>',
  brand: '<path d="M4 21V8l8-5 8 5v13"/><path d="M9 21v-6h6v6"/>',
  blog: '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 12h7M9 16h7"/>',
  media: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M4 18l5-5 4 4 3-3 4 4"/>',
  reviews: '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-2.9-5.6 2.9 1.1-6.2L3 9.6l6.2-.9z"/>',
  settings: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>',
  dashboard: '<rect x="3" y="3" width="8" height="10" rx="2"/><rect x="13" y="3" width="8" height="6" rx="2"/><rect x="13" y="11" width="8" height="10" rx="2"/><rect x="3" y="15" width="8" height="6" rx="2"/>',
  logout: '<path d="M14 4H5v16h9M10 12h11M17 8l4 4-4 4"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  filter: '<path d="M4 5h16l-6 7v6l-4 2v-8z"/>',
  download: '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
  phone: '<path d="M6 3h3l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v3a3 3 0 0 1-3 3A15 15 0 0 1 3 6a3 3 0 0 1 3-3z"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  share: '<circle cx="6" cy="12" r="3"/><circle cx="18" cy="6" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8.6 10.5l6.8-3M8.6 13.5l6.8 3"/>',
  globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/>',
  key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3"/>',
};
type Icon = keyof typeof ICONS;
function fromMarkup(markup: string): Node {
  const holder = document.createElement('template');
  holder.innerHTML = markup;
  return holder.content.firstChild!;
}
// Only fixed text from the list above, never anything from the server.
const icon = (name: Icon) => fromMarkup(`<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`);

const button = (label: string, onclick: () => unknown, kind = '', name?: Icon) =>
  h('button', { type: 'button', class: `btn ${kind}`, onclick: (e: Event) => { busy(e.currentTarget as HTMLElement, onclick()); } },
    name && icon(name), label && h('span', {}, label));

const TONES: Record<string, string> = { new: 'green', approved: 'green', published: 'green', completed: 'green', delivered: 'green', contacted: 'blue', quoted: 'blue', confirmed: 'blue', pending: 'amber', draft: 'amber', cancelled: 'red', rejected: 'red', spam: 'red' };
const pill = (status: string) => h('span', { class: `adm-pill ${TONES[status.toLowerCase()] ?? 'blue'}` }, status);
const phoneLink = (number: string) => h('a', { class: 'adm-phone', href: `tel:${number}`, onclick: (e: Event) => e.stopPropagation() }, icon('phone'), number);
const fmt = (iso?: string | null) => iso ? new Date(iso).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' }) : '';
const day = (iso?: string | null) => iso ? new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: '2-digit' }) : '';
const stars = (n: number) => h('span', { class: 'adm-stars', role: 'img', 'aria-label': `${n} out of 5` }, '★'.repeat(n), h('i', {}, '★'.repeat(5 - n)));
const query = (o: Record<string, unknown>) =>
  new URLSearchParams(Object.entries(o).filter(([, v]) => v !== '' && v !== undefined).map(([k, v]) => [k, String(v)])).toString();

/* ---------- Forms ---------- */
interface Field { name: string; label: string; type?: string; options?: (string | [string | number, string])[]; value?: unknown; required?: boolean; max?: number; rows?: number; wide?: boolean; placeholder?: string; autocomplete?: string }
let fieldId = 0;
function field(f: Field): HTMLElement {
  const id = `af-${++fieldId}`;
  const common = { id, name: f.name, class: 'field', required: f.required, maxlength: f.max, placeholder: f.placeholder, autocomplete: f.autocomplete };
  let control: HTMLElement;
  if (f.options) {
    control = h('select', common, f.options.map((o) => {
      const [value, label] = Array.isArray(o) ? o : [o, o];
      return h('option', { value, selected: String(value) === String(f.value ?? '') }, label);
    }));
  } else if (f.type === 'textarea') {
    control = h('textarea', { ...common, rows: f.rows ?? 3, value: f.value ?? '' });
  } else {
    control = h('input', { ...common, type: f.type ?? 'text', value: f.value ?? '' });
  }
  return h('div', { class: f.wide ? 'wide' : '' }, h('label', { class: 'label', for: id }, f.label), control);
}

type Submit = (data: Record<string, string>, el: HTMLFormElement) => Promise<unknown>;
function form(fields: (Field | HTMLElement)[], submitLabel: string, onSubmit: Submit, done?: string) {
  const el = h('form', { class: 'adm-form' }, fields.map((f) => (f instanceof HTMLElement ? f : field(f))),
    h('div', { class: 'adm-actions' }, h('button', { class: 'btn', type: 'submit' }, submitLabel)));
  el.addEventListener('submit', (e) => {
    e.preventDefault();
    const submit = el.querySelector<HTMLButtonElement>('[type=submit]')!;
    if (submit.classList.contains('busy')) return;
    busy(submit, run(() => onSubmit(Object.fromEntries(new FormData(el)) as Record<string, string>, el), done)());
  });
  return el;
}

/* ---------- The window ---------- */
let dialog: HTMLDialogElement | null = null;
let listChanged = false;
/** Reads the list on screen again. Each module sets it. */
let refresh: () => Promise<unknown> = async () => {};
const mayClose = () => !(dialog?.dataset.guard && dialog.dataset.dirty) || confirm('Close without saving your changes?');

/** A window over the page. Calling it again while open replaces what is inside. */
function openModal(title: Child[], body: Child[], { wide = false, guard = false } = {}) {
  // Showing the same record again after saving keeps the place and the opened parts.
  const key = String(title[0]);
  const kept = dialog?.isConnected && dialog.dataset.key === key
    ? { top: dialog.scrollTop, open: [...dialog.querySelectorAll('details')].map((d) => d.open) } : null;
  if (!dialog?.isConnected) {
    const node = h('dialog', { class: 'adm-modal', 'aria-labelledby': 'adm-modal-title' },
      h('button', { type: 'button', class: 'adm-x', 'aria-label': 'Close', onclick: () => mayClose() && node.close() }, '×'),
      h('h2', { id: 'adm-modal-title' }),
      h('div', { class: 'adm-modal-body' }));
    // A press outside the window lands on the dialog itself.
    node.addEventListener('mousedown', (e) => { if (e.target === node && mayClose()) node.close(); });
    node.addEventListener('cancel', (e) => { if (!mayClose()) e.preventDefault(); });
    node.addEventListener('input', () => { node.dataset.dirty = 'yes'; });
    node.addEventListener('close', () => {
      app.append(toast, progress);
      node.remove();
      dialog = null;
      // The list behind shows old values until it is read again.
      if (listChanged) run(refresh)();
      listChanged = false;
    });
    app.querySelector('.adm')!.append(node);
    dialog = node;
    node.showModal();
    // Messages must sit inside the window, or it would cover them.
    node.append(toast, progress);
  }
  dialog.classList.toggle('wide', wide);
  dialog.dataset.guard = guard ? 'yes' : '';
  dialog.dataset.dirty = '';
  dialog.querySelector('h2')!.replaceChildren(...(title.filter(Boolean) as (Node | string)[]));
  dialog.querySelector('.adm-modal-body')!.replaceChildren(...(body.filter(Boolean) as Node[]));
  dialog.dataset.key = key;
  dialog.classList.toggle('again', !!kept);
  if (kept) {
    dialog.querySelectorAll('details').forEach((d, i) => { d.open = !!kept.open[i]; });
    dialog.scrollTop = kept.top;
  }
}
const closeModal = () => dialog?.close();
/** After saving in the window: show it again. If it was closed while saving, only the list is read again. */
async function again(open: () => unknown) {
  if (!dialog?.open) return void (await refresh());
  listChanged = true;
  await open();
}
/** Ends an action done in the window: close it and read the list again. */
const finished = () => again(() => closeModal());

const part = (title: string, ...children: (Child | Child[])[]) => h('section', {}, h('h3', {}, title), ...children);
const fold = (title: string, ...children: (Child | Child[])[]) => h('details', {}, h('summary', {}, title), ...children);
const facts = (rows: [string, Child][]) => h('dl', {}, rows.filter(([, v]) => v).map(([k, v]) => h('div', {}, h('dt', {}, k), h('dd', {}, v))));
const actions = (...nodes: Child[]) => h('div', { class: 'adm-actions' }, ...nodes);

/* ---------- Pages and cards ---------- */
let view: HTMLElement;
let turn = 0;
/** For a list that takes a while: is its tab still the one on screen? A late answer must not replace another tab. */
const onThisTab = () => { const at = turn; return () => at === turn; };
/** Remembers the record a card was made from, so an unchanged card can be left alone. */
const keyed = <T extends HTMLElement>(node: T, record: unknown) => Object.assign(node, { sig: JSON.stringify(record) });
const same = (a: any, b: any) => a.sig === b.sig && a.outerHTML === b.outerHTML;

/** Puts a module on screen. Drawing the same module again keeps what has not changed, so nothing flashes or jumps. */
function show(...parts: (Node | null | false)[]) {
  const nodes = parts.filter(Boolean) as HTMLElement[];
  const page = String(turn);
  if (view.dataset.page !== page) {
    view.dataset.page = page;
    view.replaceChildren(...nodes);
    return;
  }
  const old = [...view.children] as any[];
  view.replaceChildren(...nodes.map((next, i) => {
    const before = old[i];
    if (before?.matches('.adm-grid') && next.matches('.adm-grid')) {
      const cards = [...before.children] as any[];
      before.replaceChildren(...[...next.children].map((card: any) => cards.find((c) => same(c, card)) ?? (card.classList.add('fresh'), card)));
      return before;
    }
    return before && same(before, next) ? before : next;
  }));
}

const bar = (title: string, total: number | null, ...buttons: Child[]) => h('div', { class: 'adm-bar' },
  h('h2', {}, title, total !== null && h('span', {}, total)), h('div', {}, ...buttons));

/** A card that opens its details when pressed. */
function tile(open: () => unknown, ...children: (Child | Child[])[]) {
  const node = h('div', { class: 'adm-tile', role: 'button', tabindex: 0 }, ...children);
  const press = () => { busy(node, open()); };
  node.addEventListener('click', press);
  node.addEventListener('keydown', (e) => {
    if (e.target === node && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); press(); }
  });
  return node;
}
const grid = (tiles: HTMLElement[], empty = 'Nothing here yet') =>
  tiles.length ? h('div', { class: 'adm-grid' }, tiles) : h('p', { class: 'adm-empty' }, empty);

function pager(data: { page: number; limit: number; total: number }, go: (page: number) => Promise<unknown>) {
  const pages = Math.max(1, Math.ceil(data.total / data.limit));
  if (pages === 1) return null;
  const step = (label: string, to: number) => {
    const node = button(label, run(() => go(to)), 'btn-light');
    node.disabled = to < 1 || to > pages;
    return node;
  };
  return h('div', { class: 'adm-pager' }, step('‹ Previous', data.page - 1), h('span', {}, `${data.page} / ${pages}`), step('Next ›', data.page + 1));
}

/** Search and filters in one row. On a phone they stay folded behind a button. */
function filterBar(fields: Field[], values: Record<string, any>, apply: (data: Record<string, string>) => Promise<unknown>) {
  const el = form(fields, 'Apply', apply);
  el.classList.add('adm-filters');
  const toggle = button('Filter', () => { el.classList.toggle('open'); }, 'btn-light adm-filter-toggle', 'filter');
  if (Object.values(values).some(Boolean)) toggle.classList.add('on');
  return { el, toggle };
}

/* ---------- Enquiries (the "bookings" table) ---------- */
// Keep this list the same as STATUSES in app/Modules/Contacts/Controllers/Contacts.php.
const BOOKING_STATUSES = ['new', 'contacted', 'quoted', 'confirmed', 'completed', 'cancelled', 'spam'];
let bookingFilters: Record<string, any> = {};
async function bookings(page = 1) {
  const here = onThisTab();
  const data = await api(`/admin/bookings?${query({ ...bookingFilters, page })}`);
  if (!here()) return;
  refresh = () => bookings(page);
  const filter = filterBar([
    { name: 'q', label: 'Search', placeholder: 'Name, phone, email, reference', value: bookingFilters.q },
    { name: 'status', label: 'Status', options: [['', 'All'], ...BOOKING_STATUSES.map((s): [string, string] => [s, s])], value: bookingFilters.status },
    { name: 'service', label: 'Service', options: [['', 'All'], ...data.services.map((s: string): [string, string] => [s, s])], value: bookingFilters.service },
    { name: 'from', label: 'From', type: 'date', value: bookingFilters.from },
    { name: 'to', label: 'To', type: 'date', value: bookingFilters.to },
  ], bookingFilters, async (f) => { bookingFilters = f; await bookings(); });
  const exportCsv = run(async () => {
    const csv = await api(`/admin/bookings/export.csv?${query(bookingFilters)}`);
    const link = h('a', { href: URL.createObjectURL(new Blob([csv], { type: 'text/csv' })), download: 'enquiries.csv' });
    link.click();
    URL.revokeObjectURL(link.href);
  });
  show(
    bar('Enquiries', data.total, filter.toggle, button('CSV', exportCsv, 'btn-light', 'download')),
    filter.el,
    grid(data.items.map((b: any) => keyed(tile(run(() => booking(b.id)),
      h('div', { class: 'row' }, pill(b.status), h('small', {}, day(b.created_at))),
      h('strong', {}, b.name),
      phoneLink(b.phone),
      h('p', {}, b.service_type || 'Enquiry'),
      h('small', {}, b.reference)), b)), 'No enquiries yet'),
    pager(data, bookings),
  );
}

async function booking(id: number) {
  const b = await api(`/admin/bookings/${id}`);
  const reload = () => again(() => booking(id));
  openModal([b.name, pill(b.status)], [
    facts([
      ['Phone', b.phone && phoneLink(b.phone)], ['Email', b.email], ['Service', b.service_type],
      ['Preferred date', b.preferred_date], ['Message', b.requirements], ['Source', b.source],
      ['Reference', b.reference], ['Received', fmt(b.created_at)],
    ]),
    inline(form([{ name: 'status', label: 'Enquiry status', options: BOOKING_STATUSES, value: b.status }],
      'Update', async (f) => { await api(`/admin/bookings/${id}`, 'PATCH', f); await reload(); }, 'Status updated')),
    part('Internal notes',
      h('ul', {}, b.notes.map((n: any) => h('li', {}, h('small', {}, `${n.username}, ${fmt(n.created_at)}: `), n.note))),
      inline(form([{ name: 'note', label: 'Add a note (never shown to customers)', required: true, max: 2000 }],
        'Add', async (f) => { await api(`/admin/bookings/${id}/notes`, 'POST', f); await reload(); }))),
    fold('History', h('ul', {}, b.history.map((x: any) =>
      h('li', {}, `${fmt(x.created_at)}: ${x.username ?? 'system'}, ${x.action} ${x.details ?? ''}`)))),
  ]);
}
const inline = (el: HTMLElement) => { el.classList.add('adm-inline'); return el; };

/* ---------- Blog ---------- */
const fileUrl = (name: string) => new URL(`${API}/media/file/${name}`, location.href).href;
const thumb = (file: string) => fileUrl(file.replace('.webp', '-480.webp'));

async function categoryList() {
  const categories = await api('/admin/blogs/categories');
  openModal(['Categories'], [
    h('div', { class: 'adm-chips' }, categories.map((c: any) => button(`${c.name} ✕`, run(async () => {
      if (!confirm(`Remove category "${c.name}"?`)) return;
      await api(`/admin/blogs/categories/${c.id}`, 'DELETE');
      await again(categoryList);
    }), 'btn-light'))),
    inline(form([{ name: 'name', label: 'New category', required: true, max: 60 }], 'Add',
      async (f) => { await api('/admin/blogs/categories', 'POST', f); await again(categoryList); })),
  ]);
}

async function blogs() {
  const here = onThisTab();
  const posts = await api('/admin/blogs');
  if (!here()) return;
  refresh = blogs;
  show(
    bar('Blog', posts.length, button('Categories', run(categoryList), 'btn-light'), button('New post', run(() => editPost()), '', 'plus')),
    grid(posts.map((p: any) => keyed(tile(run(() => editPost(p)),
      p.image ? h('img', { class: 'cover', src: thumb(p.image), alt: '', loading: 'lazy' }) : h('span', { class: 'cover' }, icon('blog')),
      h('strong', { class: 'two' }, p.title),
      h('div', { class: 'row' }, pill(p.status), h('small', {}, day(p.updated_at)))), p)), 'No posts yet'),
  );
}

/** Opens the file chooser, uploads the picture and gives back the new library item. */
function pickImage(description: () => string): Promise<any> {
  return new Promise((resolve) => {
    const input = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' });
    input.addEventListener('cancel', () => resolve(null));
    input.addEventListener('change', async () => {
      const file = input.files?.[0];
      if (!file) return resolve(null);
      const data = new FormData();
      data.append('file', file);
      data.append('alt', (description() || file.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ')).slice(0, 200));
      try {
        resolve(await api('/admin/media/upload', 'POST', data));
      } catch (e) {
        notify((e as Error).message, true);
        resolve(null);
      }
    });
    input.click();
  });
}

/** The picture shown with a post: upload one, choose from the library, or remove it. */
function coverPicker(library: any[], chosen: number | null, title: () => string) {
  const value = h('input', { type: 'hidden', name: 'featuredMediaId', value: chosen ?? '' });
  const preview = h('div', { class: 'preview-box' });
  const list = h('select', { class: 'field', 'aria-label': 'Choose from the library' });
  const changed = () => { value.dispatchEvent(new Event('input', { bubbles: true })); draw(); };
  const draw = () => {
    const item = library.find((m) => String(m.id) === value.value);
    preview.replaceChildren(item ? h('img', { src: thumb(item.filename), alt: item.alt }) : h('span', {}, icon('media'), 'Upload a picture'));
    preview.classList.toggle('filled', !!item);
    list.replaceChildren(h('option', { value: '' }, 'No picture'), ...library.map((m) => h('option', { value: m.id, selected: String(m.id) === value.value }, m.alt || m.filename)));
    remove.hidden = !item;
  };
  const upload = button('Upload', async () => {
    const item = await pickImage(title);
    if (!item) return;
    library.unshift(item);
    value.value = String(item.id);
    changed();
    notify('Picture uploaded');
  }, '', 'plus');
  const remove = button('Remove', () => { value.value = ''; changed(); }, 'btn-danger');
  preview.addEventListener('click', () => upload.click());
  list.addEventListener('change', () => { value.value = list.value; changed(); });
  draw();
  return h('div', { class: 'wide adm-cover' }, h('span', { class: 'label' }, 'Post picture'), preview, h('div', { class: 'adm-actions' }, upload, remove, list), value);
}

async function editPost(p?: any) {
  const [categories, media, rendered] = await Promise.all([api('/admin/blogs/categories'), api('/admin/media'),
    api('/admin/blogs/render', 'POST', { body: p?.body_md ?? '' })]);
  const library = media.filter((m: any) => m.kind === 'image');
  const title = () => el.querySelector<HTMLInputElement>('[name=title]')!.value;
  const text = editor({
    html: rendered.html,
    markdown: p?.body_md ?? '',
    folder: new URL(SITE).pathname.replace(/\/$/, ''),
    changed: () => { if (dialog) dialog.dataset.dirty = 'yes'; },
    uploadImage: async () => {
      const item = await pickImage(title);
      if (!item) return null;
      library.unshift(item);
      return { src: `${API}/media/file/${item.filename}`, alt: item.alt };
    },
  });
  const el = form([
    { name: 'title', label: 'Title', value: p?.title, required: true, max: 150, wide: true },
    coverPicker(library, p?.featured_media_id ?? null, () => title()),
    { name: 'status', label: 'Status', options: ['draft', 'published'], value: p?.status ?? 'draft' },
    { name: 'categoryId', label: 'Category', options: [['', 'None'], ...categories.map((c: any): [number, string] => [c.id, c.name])], value: p?.category_id },
    h('div', { class: 'wide' }, h('span', { class: 'label' }, 'Article'), text.node),
    { name: 'excerpt', label: 'Short summary', type: 'textarea', rows: 2, value: p?.excerpt, max: 300, wide: true },
    h('details', { class: 'wide' }, h('summary', {}, 'Google and address settings'), h('div', { class: 'adm-form' },
      field({ name: 'slug', label: 'Page address (empty: from the title)', value: p?.slug, max: 90, wide: true }),
      field({ name: 'metaTitle', label: 'Google title (up to 70 characters)', value: p?.meta_title, max: 70, wide: true }),
      field({ name: 'metaDescription', label: 'Google description (up to 170)', type: 'textarea', rows: 2, value: p?.meta_description, max: 170, wide: true }))),
  ], 'Save post', async (f) => {
    const body = text.value().trim();
    if (!body) throw new Error('Write the article first');
    await api(p ? `/admin/blogs/${p.id}` : '/admin/blogs', p ? 'PUT' : 'POST', {
      ...f, body, categoryId: f.categoryId ? Number(f.categoryId) : null, featuredMediaId: f.featuredMediaId ? Number(f.featuredMediaId) : null,
    });
    notify('Post saved');
    await finished();
  });
  openModal([p ? 'Edit post' : 'New post'], [
    p && h('div', { class: 'line' },
      p.status === 'published' && h('a', { class: 'btn btn-light', href: `${SITE}blog/${p.slug}/`, target: '_blank', rel: 'noopener' }, 'View on website'),
      button('Delete post', run(async () => {
        if (!confirm(`Delete "${p.title}"? This cannot be undone.`)) return;
        await api(`/admin/blogs/${p.id}`, 'DELETE');
        notify('Post deleted');
        await finished();
      }), 'btn-danger')),
    el,
  ], { wide: true, guard: true });
}

/* ---------- Media ---------- */
function uploadFile() {
  openModal(['Upload a photo or video'], [form([
    { name: 'file', label: 'Image (JPEG, PNG, WebP) or video (MP4, WebM)', type: 'file', required: true, wide: true },
    { name: 'alt', label: 'Describe it (required for images)', max: 200, wide: true },
    { name: 'caption', label: 'Caption', max: 300, wide: true },
  ], 'Upload', async (_, el) => {
    await api('/admin/media/upload', 'POST', new FormData(el));
    notify('Uploaded');
    finished();
  })]);
}
function videoLink() {
  openModal(['Add a video link'], [form([
    { name: 'url', label: 'YouTube or Vimeo address', required: true, wide: true },
    { name: 'alt', label: 'Description', max: 200, wide: true },
    { name: 'caption', label: 'Caption', max: 300, wide: true },
  ], 'Add link', async (f) => { await api('/admin/media/video-link', 'POST', f); notify('Link added'); finished(); })]);
}

function mediaItem(m: any) {
  const code = m.kind === 'image' ? `![${m.alt.replace(/[[\]]/g, '')}](${fileUrl(m.filename)})`
    : m.kind === 'video' ? `<video src="${fileUrl(m.filename)}" controls preload="none"></video>`
    : `[${m.caption || 'Watch the video'}](${m.url})`;
  openModal([m.kind === 'image' ? 'Photo' : 'Video'], [
    m.kind === 'image' ? h('img', { class: 'preview', src: thumb(m.filename), alt: m.alt })
      : m.kind === 'video' ? h('video', { class: 'preview', src: fileUrl(m.filename), controls: true, preload: 'metadata' })
      : h('a', { href: m.url, target: '_blank', rel: 'noopener', class: 'break-all underline' }, m.url),
    h('p', {}, h('small', {}, m.usedBy.length ? `Used on: ${m.usedBy.join(', ')}` : 'Not used on published pages')),
    form([{ name: 'alt', label: 'Description', value: m.alt, max: 200, wide: true }, { name: 'caption', label: 'Caption', value: m.caption, max: 300, wide: true }],
      'Save', async (f) => { await api(`/admin/media/${m.id}`, 'PATCH', f); notify('Saved'); finished(); }),
    actions(
      button('Copy blog code', run(() => navigator.clipboard.writeText(code), 'Copied'), 'btn-light'),
      button('Delete', run(async () => {
        if (!confirm('Delete this item?')) return;
        try {
          await api(`/admin/media/${m.id}`, 'DELETE');
        } catch (e: any) {
          if (e.status !== 409 || !confirm(`${e.message}. Delete anyway? Those pages will lose it.`)) throw e;
          await api(`/admin/media/${m.id}?force=true`, 'DELETE');
        }
        finished();
      }), 'btn-danger')),
  ]);
}

async function media() {
  const here = onThisTab();
  const items = await api('/admin/media');
  if (!here()) return;
  refresh = media;
  show(
    bar('Media', items.length, button('Video link', videoLink, 'btn-light', 'plus'), button('Upload', uploadFile, '', 'plus')),
    grid(items.map((m: any) => keyed(tile(() => mediaItem(m),
      m.kind === 'image' ? h('img', { class: 'cover', src: thumb(m.filename), alt: m.alt, loading: 'lazy' })
        : h('span', { class: 'cover' }, '▶'),
      h('small', { class: 'one' }, m.alt || m.caption || (m.kind === 'video_link' ? m.url : 'No description'))), m)), 'No photos or videos yet'),
  );
}

/* ---------- Reviews ---------- */
const reviewPayload = (r: any, status: string) => ({
  author: r.author, rating: Number(r.rating), body: r.body, source: r.source, reviewDate: r.review_date ?? r.reviewDate ?? '', status,
});

function editReview(editing?: any) {
  openModal([editing ? 'Edit review' : 'Add a review'], [
    !editing && h('p', {}, h('small', {}, 'Only reviews a real customer gave, in their own words, with where each came from.')),
    form([
      { name: 'author', label: 'Customer name', value: editing?.author, required: true, max: 80 },
      { name: 'rating', label: 'Rating', options: [['5', '★★★★★'], ['4', '★★★★'], ['3', '★★★'], ['2', '★★'], ['1', '★']], value: editing?.rating ?? 5 },
      { name: 'source', label: 'Source', placeholder: 'Google, written feedback', value: editing?.source, required: true, max: 100 },
      { name: 'reviewDate', label: 'Review date', type: 'date', value: editing?.review_date },
      { name: 'status', label: 'Status', options: ['pending', 'approved', 'rejected'], value: editing?.status ?? 'pending' },
      { name: 'body', label: 'Review text', type: 'textarea', rows: 4, value: editing?.body, required: true, max: 2000, wide: true },
    ], 'Save review', async (f) => {
      await api(editing ? `/admin/reviews/${editing.id}` : '/admin/reviews', editing ? 'PUT' : 'POST', reviewPayload(f, f.status!));
      notify('Review saved');
      finished();
    }),
  ], { guard: true });
}

function reviewItem(r: any) {
  const set = (status: string) => run(async () => { await api(`/admin/reviews/${r.id}`, 'PUT', reviewPayload(r, status)); finished(); }, `Review ${status}`);
  openModal([r.author, pill(r.status)], [
    stars(Number(r.rating)),
    h('p', { class: 'adm-quote' }, r.body),
    r.photo && h('a', { href: fileUrl(r.photo), target: '_blank', rel: 'noopener' }, h('img', { class: 'preview', src: fileUrl(r.photo), alt: 'Photo sent with the review' })),
    facts([['City', r.city], ['Email', r.email], ['Source', r.source], ['Date', r.review_date]]),
    actions(
      r.status !== 'approved' && button('Approve', set('approved')),
      r.status !== 'rejected' && button('Reject', set('rejected'), 'btn-light'),
      button('Edit', () => editReview(r), 'btn-light'),
      button('Delete', run(async () => {
        if (!confirm('Delete this review?')) return;
        await api(`/admin/reviews/${r.id}`, 'DELETE');
        finished();
      }), 'btn-danger')),
  ]);
}

async function reviews() {
  const here = onThisTab();
  const items = await api('/admin/reviews');
  if (!here()) return;
  refresh = reviews;
  show(
    bar('Reviews', items.length, button('Add', () => editReview(), '', 'plus')),
    grid(items.map((r: any) => keyed(tile(() => reviewItem(r),
      h('div', { class: 'row' }, stars(Number(r.rating)), pill(r.status)),
      h('strong', {}, r.author),
      h('p', { class: 'three' }, r.body),
      h('small', {}, [r.source, r.review_date].filter(Boolean).join(' · '))), r)), 'No reviews yet'),
  );
}

/* ---------- Settings ---------- */
async function contactDetails() {
  const s = await api('/admin/settings');
  openModal(['Contact details'], [
    form([
      { name: 'phone', label: 'Mobile number', type: 'tel', value: s.phone, required: true, max: 20 },
      { name: 'whatsapp', label: 'WhatsApp (empty hides it)', type: 'tel', value: s.whatsapp, max: 20 },
      { name: 'mail', label: 'Email (empty hides it)', type: 'email', value: s.mail, max: 120, wide: true },
      { name: 'address', label: 'Office address', type: 'textarea', rows: 2, value: s.address, required: true, max: 200, wide: true },
    ], 'Save', async (f) => { await api('/admin/settings', 'PUT', f); notify('Saved. The website shows it now.'); closeModal(); }),
  ], { guard: true });
}

const NETWORKS = ['Facebook', 'Instagram', 'YouTube', 'X', 'LinkedIn', 'WhatsApp channel', 'Google Business', 'Other'];
async function socialLinks() {
  const s = await api('/admin/settings');
  const list = h('div', { class: 'adm-social' });
  const add = (link: { name: string; url: string; visible: boolean }) => {
    const mark = h('span', { class: 'mark' });
    const name = h('input', { class: 'field', value: link.name, 'aria-label': 'Name', placeholder: 'Name', maxlength: 40 });
    const url = h('input', { class: 'field url', value: link.url, 'aria-label': 'Address', placeholder: 'https://…', maxlength: 300, type: 'url' });
    const visible = h('input', { type: 'checkbox', checked: link.visible });
    const redraw = () => mark.replaceChildren(fromMarkup(socialIcon({ name: name.value, url: url.value })));
    name.addEventListener('input', redraw);
    url.addEventListener('input', redraw);
    redraw();
    const row = h('div', { class: 'item' }, mark, name,
      h('label', { class: 'switch', title: 'Show on the website' }, visible, h('span', {}), h('em', { class: 'sr-only' }, 'Show on the website')),
      h('button', { type: 'button', class: 'adm-del', 'aria-label': 'Delete', onclick: () => { row.remove(); dialog!.dataset.dirty = 'yes'; } }, '×'),
      url);
    list.append(row);
  };
  s.social.forEach(add);

  const choose = h('select', { class: 'field', 'aria-label': 'Add a social media link' },
    h('option', { value: '' }, '+ Add a link…'), NETWORKS.map((n) => h('option', { value: n }, n)));
  choose.addEventListener('change', () => {
    add({ name: choose.value === 'Other' ? '' : choose.value, url: '', visible: true });
    choose.value = '';
    list.lastElementChild!.querySelector<HTMLInputElement>('.url')!.focus();
  });

  openModal(['Social media'], [
    h('p', {}, h('small', {}, 'The switch shows or hides a link. Links without an address are not saved.')),
    list,
    choose,
    actions(button('Save', run(async () => {
      const social = [...list.children].map((row) => {
        const [name, visible, url] = row.querySelectorAll('input');
        return { name: name!.value.trim(), url: url!.value.trim(), visible: visible!.checked };
      }).filter((l) => l.url);
      await api('/admin/settings', 'PUT', { social });
      notify('Saved. The website shows it now.');
      closeModal();
    }))),
  ], { guard: true });
}

async function sitemap() {
  const s = await api('/admin/settings');
  const address = `${SITE}sitemap.xml`;
  openModal(['Sitemap'], [
    h('p', {}, h('small', {}, `Made automatically with ${s.sitemap.length} pages. New blog posts are added at once. Give this address to Google Search Console.`)),
    h('input', { class: 'field', readonly: true, value: address, 'aria-label': 'Sitemap address' }),
    actions(
      button('Copy address', run(() => navigator.clipboard.writeText(address), 'Copied')),
      h('a', { class: 'btn btn-light', href: address, target: '_blank', rel: 'noopener' }, 'Open'),
      h('a', { class: 'btn btn-light', href: address, download: 'sitemap.xml' }, 'Download')),
    fold(`Pages in it (${s.sitemap.length})`, h('ul', { class: 'adm-urls' }, s.sitemap.map((path: string) =>
      h('li', {}, h('a', { href: SITE + path.slice(1), target: '_blank', rel: 'noopener' }, path))))),
  ]);
}

function account() {
  openModal(['My account'], [
    form([
      { name: 'username', label: 'Username', value: user.username, required: true, max: 60, wide: true, autocomplete: 'username' },
      { name: 'currentPassword', label: 'Current password', type: 'password', required: true, wide: true, autocomplete: 'current-password' },
      { name: 'newPassword', label: 'New password (12+, empty: keep)', type: 'password', autocomplete: 'new-password' },
      { name: 'again', label: 'New password again', type: 'password', autocomplete: 'new-password' },
    ], 'Save', async ({ again, ...f }) => {
      if (f.newPassword !== again) throw new Error('The two new passwords are not the same');
      user = await api('/auth/account', 'POST', f);
      app.querySelectorAll('[data-username]').forEach((node) => (node.textContent = user.username));
      notify('Account saved');
      closeModal();
    }),
  ], { guard: true });
}

async function settings() {
  refresh = settings;
  const item = (name: Icon, title: string, text: string, open: () => unknown) =>
    tile(open, h('span', { class: 'cover' }, icon(name)), h('strong', {}, title), h('small', {}, text));
  const owner = user.role === 'owner';
  show(
    bar('Settings', null),
    grid([
      owner && item('phone', 'Contact details', 'Mobile, WhatsApp, email, address', run(contactDetails)),
      owner && item('share', 'Social media', 'Add, hide or delete links', run(socialLinks)),
      owner && item('globe', 'Sitemap', 'For Google Search', run(sitemap)),
      item('key', 'My account', 'Username and password', account),
    ].filter(Boolean) as HTMLElement[]),
  );
}

/* ---------- Dashboard ---------- */
const openTab = (id: string) => app.querySelector<HTMLElement>(`.adm-nav[data-tab="${id}"]`)?.click();

async function dashboard() {
  const here = onThisTab();
  const d = await api('/admin/dashboard');
  if (!here()) return;
  refresh = dashboard;
  const stat = (name: Icon, label: string, value: number | undefined, note: string, tab: string, tone: string) =>
    value === undefined ? null : keyed(tile(() => openTab(tab),
      h('span', { class: `chip ${tone}` }, icon(name)), h('b', {}, value), h('strong', {}, label), h('small', {}, note)), [value, note]);
  const most = Math.max(1, ...(d.days ?? []).map((x: any) => x.count));
  const total = Math.max(1, d.bookings ?? 0);
  show(
    bar(`Hello, ${user.username}`, null),
    h('div', { class: 'adm-grid adm-stats' }, [
      stat('bookings', 'Enquiries', d.bookings, `${d.newBookings} new`, 'bookings', 'blue'),
      stat('reviews', 'Reviews', d.reviews, `${d.pendingReviews} waiting`, 'reviews', 'amber'),
      stat('blog', 'Blog posts', d.posts, `${d.drafts} drafts`, 'blog', 'green'),
      stat('media', 'Media', d.media, 'photos and videos', 'media', 'rose'),
    ].filter(Boolean) as HTMLElement[]),
    d.days ? h('div', { class: 'adm-panels' },
      h('section', { class: 'adm-panel' }, h('h3', {}, 'Enquiries in the last 7 days'),
        h('ul', { class: 'adm-chart' }, d.days.map((x: any) => {
          const date = new Date(`${x.date}T00:00:00`);
          return h('li', { title: `${day(x.date)}: ${x.count} enquiries` },
            h('b', {}, x.count), h('span', { style: `height:${(x.count / most) * 100}%` }),
            h('small', {}, date.toLocaleDateString('en-IN', { weekday: 'short' })));
        }))),
      h('section', { class: 'adm-panel' }, h('h3', {}, 'Enquiries by status'),
        d.statuses.length ? h('ul', { class: 'adm-meter' }, d.statuses.map((x: any) =>
          h('li', {}, pill(x.status), h('span', {}, h('i', { style: `width:${(Number(x.n) / total) * 100}%` })), h('b', {}, x.n))))
          : h('p', {}, 'No enquiries yet'))) : null,
    d.recent ? h('h3', { class: 'adm-sub' }, 'Latest enquiries') : null,
    d.recent ? grid(d.recent.map((b: any) => keyed(tile(run(() => booking(b.id)),
      h('div', { class: 'row' }, pill(b.status), h('small', {}, day(b.created_at))),
      h('strong', {}, b.name), phoneLink(b.phone), h('small', {}, b.service_type || 'Enquiry')), b)), 'No enquiries yet') : null,
  );
}

/* ---------- Shell ---------- */
const MODULES: { id: Icon; label: string; roles: Role[]; open: () => Promise<unknown> }[] = [
  { id: 'dashboard', label: 'Home', roles: ['owner', 'operations', 'editor'], open: () => dashboard() },
  { id: 'bookings', label: 'Enquiries', roles: ['owner', 'operations'], open: () => bookings() },
  { id: 'blog', label: 'Blog', roles: ['owner', 'editor'], open: () => blogs() },
  { id: 'media', label: 'Media', roles: ['owner', 'editor'], open: () => media() },
  { id: 'reviews', label: 'Reviews', roles: ['owner', 'editor'], open: () => reviews() },
  { id: 'settings', label: 'Settings', roles: ['owner', 'operations', 'editor'], open: () => settings() },
];

function showShell() {
  view = h('main', { class: 'adm-main' });
  const signOut = run(async () => { await api('/auth/logout', 'POST'); user = undefined as any; showLogin(); });
  const tabs = MODULES.filter((m) => m.roles.includes(user.role)).map((m) => h('button', {
    type: 'button', class: 'adm-nav', 'data-tab': m.id,
    onclick: (e: Event) => {
      tabs.forEach((t) => t.removeAttribute('aria-current'));
      (e.currentTarget as HTMLElement).setAttribute('aria-current', 'page');
      turn++;
      view.replaceChildren(h('p', { class: 'adm-loading', role: 'status' }, 'Loading…'));
      run(m.open)();
    },
  }, icon(m.id), h('span', {}, m.label)));
  const shell: HTMLElement = h('div', { class: 'adm' },
    h('aside', { class: 'adm-side' },
      h('h1', { class: 'adm-brand' }, icon('brand'), 'Admin Panel'),
      h('nav', { 'aria-label': 'Modules' }, tabs)),
    h('div', { class: 'adm-body' },
      h('header', { class: 'adm-top' },
        button('', () => { shell.classList.toggle('is-closed'); }, 'adm-menu', 'menu'),
        h('strong', { class: 'adm-name' }, 'Admin Panel'),
        h('span', { class: 'adm-who' }, h('strong', { 'data-username': true }, user.username), h('small', {}, user.role)),
        button('Sign out', signOut, 'btn-light', 'logout')),
      view));
  shell.querySelector('.adm-menu')!.setAttribute('aria-label', 'Show or hide the menu');
  app.replaceChildren(shell, toast, progress);
  tabs[0]?.click();
}

function showLogin(message = '') {
  dialog = null;
  app.replaceChildren(h('div', { class: 'adm adm-login' }, h('section', {},
    h('h2', {}, 'Admin sign in'),
    message && h('p', { role: 'alert' }, message),
    form([
      { name: 'username', label: 'Username', required: true, wide: true, autocomplete: 'username' },
      { name: 'password', label: 'Password', type: 'password', required: true, wide: true, autocomplete: 'current-password' },
    ], 'Sign in', async (f) => { user = await api('/auth/login', 'POST', f); showShell(); }))), toast, progress);
}

api('/auth/me').then((me) => { user = me; showShell(); }, () => showLogin());
