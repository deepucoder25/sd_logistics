// A small text editor for articles. What is typed looks as it will on the website;
// it is saved in the same simple markup (Markdown) as before, so old articles keep working.

const escapeText = (t: string) => t.replace(/[\\`*_[\]<>|~]/g, '\\$&');
/** A line that starts like a list, heading or quote must stay ordinary text. */
const escapeStart = (t: string) => t.replace(/^(\s*)([#+-])/, '$1\\$2').replace(/^(\s*\d+)([.)])/, '$1\\$2');

function inline(node: Node): string {
  if (node.nodeType === Node.TEXT_NODE) return escapeText(node.textContent!.replace(/\s+/g, ' '));
  if (!(node instanceof HTMLElement)) return '';
  const inner = () => [...node.childNodes].map(inline).join('');
  // Spaces inside ** ** would stop it working, so they are moved outside.
  const wrap = (mark: string) => {
    const [, before, text, after] = inner().match(/^(\s*)([\s\S]*?)(\s*)$/)!;
    return text ? `${before}${mark}${text}${mark}${after}` : before! + after!;
  };
  switch (node.tagName) {
    case 'STRONG': case 'B': return wrap('**');
    case 'EM': case 'I': return wrap('*');
    case 'S': case 'DEL': case 'STRIKE': return wrap('~~');
    case 'CODE': return `\`${node.textContent}\``;
    case 'BR': return '\\\n';
    case 'A': return node.getAttribute('href') ? `[${inner()}](${node.getAttribute('href')!.replace(/[()\s]/g, encodeURIComponent)})` : inner();
    case 'IMG': return `![${escapeText(node.getAttribute('alt') ?? '')}](${node.getAttribute('src')})`;
    // The only raw tag the website lets through.
    case 'VIDEO': return `<video src="${node.getAttribute('src')}" controls preload="none"></video>`;
    default: return inner();
  }
}

const isBlock = (n: Node) => n instanceof HTMLElement && /^(P|DIV|H[1-6]|UL|OL|BLOCKQUOTE|TABLE|PRE|HR)$/.test(n.tagName);

function blocks(parent: Node): string[] {
  const out: string[] = [];
  let loose = '';
  const flush = () => {
    const text = loose.replace(/^\s+|(\\\n|\s)+$/g, '');
    if (text) out.push(escapeStart(text));
    loose = '';
  };
  for (const node of parent.childNodes) {
    if (!isBlock(node)) { loose += inline(node); continue; }
    flush();
    const el = node as HTMLElement;
    const tag = el.tagName;
    const line = () => [...el.childNodes].map(inline).join('').replace(/^\s+|(\\\n|\s)+$/g, '');
    if (/^H[1-6]$/.test(tag)) {
      if (line()) out.push(`${'#'.repeat(Math.min(Math.max(Number(tag[1]), 2), 4))} ${line()}`);
    } else if (tag === 'UL' || tag === 'OL') {
      const items = [...el.children].map((li, i) => {
        const mark = tag === 'UL' ? '- ' : `${i + 1}. `;
        return mark + blocks(li).join('\n').replace(/\n/g, `\n${' '.repeat(mark.length)}`);
      });
      if (items.length) out.push(items.join('\n'));
    } else if (tag === 'BLOCKQUOTE') {
      out.push(blocks(el).join('\n\n').replace(/^/gm, '> '));
    } else if (tag === 'TABLE') {
      const rows = [...el.querySelectorAll('tr')].map((tr) => `| ${[...tr.children].map((c) => [...c.childNodes].map(inline).join('').trim()).join(' | ')} |`);
      if (rows.length) out.push([rows[0], `|${' --- |'.repeat(el.querySelector('tr')!.children.length)}`, ...rows.slice(1)].join('\n'));
    } else if (tag === 'PRE') {
      out.push(`\`\`\`\n${el.textContent!.replace(/\n$/, '')}\n\`\`\``);
    } else if (tag === 'HR') {
      out.push('---');
    } else if ([...el.childNodes].some(isBlock)) {
      out.push(...blocks(el));
    } else if (line()) {
      out.push(escapeStart(line()));
    }
  }
  flush();
  return out;
}

/** Pictures are stored without the site's folder, so articles still work if the site is moved. */
export function toMarkdown(root: HTMLElement, folder = '') {
  const copy = root.cloneNode(true) as HTMLElement;
  if (folder) for (const img of copy.querySelectorAll('img')) {
    const src = img.getAttribute('src') ?? '';
    if (src.startsWith(`${folder}/`)) img.setAttribute('src', src.slice(folder.length));
  }
  return blocks(copy).join('\n\n');
}

const SHAPES: Record<string, string> = {
  bullets: '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
  numbers: '<path d="M10 6h10M10 12h10M10 18h10M4 5l1.5-1v5M4 14h2.5l-2.5 4h3"/>',
  quote: '<path d="M6 17c3-1 4-3 4-6V7H5v5h3M15 17c3-1 4-3 4-6V7h-5v5h3"/>',
  link: '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
  image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M4 18l5-5 4 4 3-3 4 4"/>',
  undo: '<path d="M9 7L4 12l5 5M4 12h10a6 6 0 0 1 6 6"/>',
};

interface Options {
  /** The article as it is now, already turned into HTML by the server. */
  html: string;
  markdown: string;
  /** Asks for a picture, uploads it and gives back its address, or null if none was chosen. */
  uploadImage: () => Promise<{ src: string; alt: string } | null>;
  changed: () => void;
  /** The folder the website sits in, such as /mysite, or nothing. */
  folder: string;
}

export function editor({ html, markdown, uploadImage, changed, folder }: Options) {
  const area = document.createElement('div');
  area.className = 'ed-area';
  area.contentEditable = 'true';
  area.setAttribute('role', 'textbox');
  area.setAttribute('aria-multiline', 'true');
  area.setAttribute('aria-label', 'Article');
  // Made by our own server from the stored text, with any raw tags already shown as text.
  area.innerHTML = html;
  for (const img of area.querySelectorAll('img')) {
    const src = img.getAttribute('src') ?? '';
    if (folder && src.startsWith('/') && !src.startsWith(`${folder}/`)) img.setAttribute('src', folder + src);
  }
  let touched = false;
  const mark = () => { touched = true; changed(); };
  area.addEventListener('input', mark);
  // Pasted text comes without the fonts and colours of the page it was copied from.
  area.addEventListener('paste', (e) => {
    e.preventDefault();
    document.execCommand('insertText', false, e.clipboardData?.getData('text/plain') ?? '');
  });

  let range: Range | null = null;
  const remember = () => {
    const sel = getSelection();
    if (sel?.rangeCount && area.contains(sel.anchorNode)) range = sel.getRangeAt(0).cloneRange();
  };
  area.addEventListener('keyup', remember);
  area.addEventListener('mouseup', remember);
  area.addEventListener('blur', remember);
  const restore = () => {
    // Setting the selection again would forget that bold or italic was just switched off.
    if (document.activeElement === area || !range) return area.focus();
    area.focus();
    const sel = getSelection()!;
    sel.removeAllRanges();
    sel.addRange(range);
  };
  const command = (name: string, value?: string) => { restore(); document.execCommand(name, false, value); remember(); mark(); };

  const tool = (label: string, content: string, run: () => void) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.title = label;
    b.setAttribute('aria-label', label);
    if (SHAPES[content]) b.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${SHAPES[content]}</svg>`;
    else b.textContent = content;
    // Keeps the selection in the text while the button is pressed.
    b.addEventListener('mousedown', (e) => e.preventDefault());
    b.addEventListener('click', run);
    return b;
  };

  const bar = document.createElement('div');
  bar.className = 'ed-bar';
  bar.setAttribute('role', 'toolbar');
  bar.append(
    tool('Heading', 'H2', () => command('formatBlock', 'h2')),
    tool('Smaller heading', 'H3', () => command('formatBlock', 'h3')),
    tool('Normal text', '¶', () => command('formatBlock', 'p')),
    tool('Bold', 'B', () => command('bold')),
    tool('Italic', 'I', () => command('italic')),
    tool('Bullet list', 'bullets', () => command('insertUnorderedList')),
    tool('Numbered list', 'numbers', () => command('insertOrderedList')),
    tool('Quote', 'quote', () => command('formatBlock', 'blockquote')),
    tool('Link', 'link', () => {
      remember();
      const url = prompt('Web address (https://… or /page/)');
      if (url && /^(https?:\/\/|tel:|mailto:|\/(?!\/))/i.test(url)) command('createLink', url);
    }),
    tool('Add a picture', 'image', async () => {
      remember();
      const image = await uploadImage();
      if (!image) return;
      const img = document.createElement('img');
      img.src = image.src;
      img.alt = image.alt;
      command('insertHTML', `<p>${img.outerHTML}</p><p><br></p>`);
    }),
    tool('Undo', 'undo', () => command('undo')),
  );

  const node = document.createElement('div');
  node.className = 'ed';
  node.append(bar, area);
  // An article nobody touched is saved exactly as it was.
  return { node, value: () => (touched ? toMarkdown(area, folder) : markdown) };
}
