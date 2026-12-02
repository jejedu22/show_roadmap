/**
 * Mise en forme des blocs de la feuille de route. Enregistré : HTML à classes (c-*, hl-*, f-*, s-*), filtré par le serveur.
 * Dans l'éditeur : la forme produite par execCommand (<font color|face|size>, <span style="background-color">),
 * pour que gras, couleurs, « Effacer la mise en forme » et l'annulation fonctionnent nativement.
 */
export const COLORS = [['c-ink', '#1b1b3a', 'Encre'], ['c-red', '#c8102e', 'Rouge'], ['c-orange', '#c25400', 'Orange'], ['c-green', '#00796b', 'Vert'],
  ['c-blue', '#1f5fbf', 'Bleu'], ['c-violet', '#6a1b9a', 'Violet'], ['c-grey', '#6b6b80', 'Gris']]
export const HIGHLIGHTS = [['hl-yellow', '#ffe98a', 'Jaune'], ['hl-green', '#c8f2dc', 'Vert'], ['hl-pink', '#ffd3e0', 'Rose'], ['hl-blue', '#d4e6ff', 'Bleu']]
export const FONTS = [['', 'sans-serif', 'Sans empattement'], ['f-serif', 'serif', 'Avec empattement'], ['f-mono', 'monospace', 'Machine à écrire']]
export const SIZES = [['s-small', '2', 'Petit'], ['', '3', 'Normal'], ['s-large', '5', 'Grand']]

const rgb = (hex) => { const n = parseInt(hex.slice(1), 16); return `rgb(${n >> 16}, ${(n >> 8) & 255}, ${n & 255})` }
const norm = (c) => (c || '').replace(/\s+/g, '').toLowerCase()
const byColor = (list, value) => list.find(([, hex]) => norm(value) === hex || norm(value) === norm(rgb(hex)))?.[0]

/** HTML enregistré → éditeur */
export function toNative(html) {
  const t = document.createElement('template')
  t.innerHTML = html || ''
  t.content.querySelectorAll('span[class]').forEach((span) => {
    let node = document.createDocumentFragment()
    while (span.firstChild) node.appendChild(span.firstChild)
    const wrap = (el) => { el.appendChild(node); node = el }
    for (const c of span.classList) {
      const color = COLORS.find(([k]) => k === c); const hl = HIGHLIGHTS.find(([k]) => k === c)
      const font = FONTS.find(([k]) => k && k === c); const size = SIZES.find(([k]) => k && k === c)
      if (color) { const f = document.createElement('font'); f.setAttribute('color', color[1]); wrap(f) }
      if (hl) { const s = document.createElement('span'); s.style.backgroundColor = hl[1]; wrap(s) }
      if (font) { const f = document.createElement('font'); f.setAttribute('face', font[1]); wrap(f) }
      if (size) { const f = document.createElement('font'); f.setAttribute('size', size[1]); wrap(f) }
    }
    span.replaceWith(node)
  })
  return t.innerHTML
}

/** Éditeur → HTML à enregistrer (le serveur retire tout ce qui n'est pas autorisé) */
export function toStored(root) {
  const t = document.createElement('template')
  t.innerHTML = root.innerHTML
  // Style posé par le navigateur sur une autre balise (<b style="background-color">) : reporté sur un span intérieur
  t.content.querySelectorAll('[style]:not(span):not(font)').forEach((el) => {
    const span = document.createElement('span')
    span.setAttribute('style', el.getAttribute('style'))
    while (el.firstChild) span.appendChild(el.firstChild)
    el.appendChild(span)
    el.removeAttribute('style')
  })
  t.content.querySelectorAll('font, span[style]').forEach((el) => {
    const cls = []
    const color = el.getAttribute('color') || el.style?.color
    const bg = el.style?.backgroundColor
    const face = (el.getAttribute('face') || el.style?.fontFamily || '').replace(/["']/g, '')
    const size = el.getAttribute('size')
    if (color) cls.push(byColor(COLORS, color))
    if (bg) cls.push(byColor(HIGHLIGHTS, bg))
    if (face) cls.push(FONTS.find(([k, f]) => k && face.includes(f))?.[0])
    if (size) cls.push(Number(size) <= 2 ? 's-small' : Number(size) >= 4 ? 's-large' : '')
    const span = document.createElement('span')
    const keep = cls.filter(Boolean)
    if (keep.length) span.className = keep.join(' ')
    while (el.firstChild) span.appendChild(el.firstChild)
    el.replaceWith(keep.length ? span : span.childNodes.length ? fragmentOf(span) : '')
  })
  return t.innerHTML
}
const fragmentOf = (el) => { const f = document.createDocumentFragment(); while (el.firstChild) f.appendChild(el.firstChild); return f }
