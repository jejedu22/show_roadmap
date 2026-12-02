import { reactive } from 'vue'
import { get } from './api.js'

/** Carnet d'hébergements (Administration → Listes), chargé une fois, rechargé après modification. */
export const book = reactive({ entries: [], loaded: false })

let pending = null
export function loadBook(force = false) {
  if (book.loaded && !force) return Promise.resolve(book)
  pending = (!force && pending) || get('/lodging-book').then((data) => setBook(data)).finally(() => { pending = null })
  return pending
}
export function setBook(data) { Object.assign(book, { entries: data, loaded: true }); return book }

/** Comparaison sans casse, accents, tirets ni précision entre parenthèses (« Saint-Louis (Haut-Rhin) » = « saint louis ») */
export const key = (s) => (s || '').replace(/\(.*\)/g, '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[-'’]/g, ' ').replace(/\s+/g, ' ').trim()
