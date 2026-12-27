<script setup>
import { computed, inject, reactive, ref, watch } from 'vue'
import { can, post, put, del, toast, showError } from '../../api.js'
import { fdate } from '../../format.js'
import { book, key, loadBook, setBook } from '../../lodgingBook.js'
import Icon from '../../components/Icon.vue'

const { ev, apply, allowed } = inject('event')
const GRIDS = [['night', 'Nuitées', 1, 'Nuit du jour au lendemain'], ['meals', 'Repas', 2, 'Midi + soir : 0 à 2 par jour'], ['breakfast', 'Petits-déjeuners', 1, '']]
const grid = reactive({})
const lodgings = reactive({})
const kind = ref('night')
const blankLodging = () => ({ name: '', address: '', phone: '', website: '', details: '' })
const fresh = ref(blankLodging())
const editing = ref(null)

watch(ev, (e) => {
  for (const p of e.participations) {
    grid[p.id] = {}
    for (const d of e.dates) grid[p.id][d] = { night: 0, meals: 0, breakfast: 0, ...(p.days[d] || {}) }
  }
  for (const l of e.lodgings) lodgings[l.id] = { ...l }
}, { immediate: true })

const rowTotal = (pid, k) => ev.value.dates.reduce((s, d) => s + Number(grid[pid][d][k] || 0), 0)
const colTotal = (d, k) => ev.value.participations.reduce((s, p) => s + Number(grid[p.id][d][k] || 0), 0)
const total = (k) => ev.value.participations.reduce((s, p) => s + rowTotal(p.id, k), 0)
const guests = (l) => ev.value.participations.filter((p) => p.lodgingId === l.id).map((p) => p.person.firstName || p.person.lastName)
const homeless = () => ev.value.participations.filter((p) => !p.lodgingId && !p.selfLodged && Object.values(p.days).some((d) => d.night))
const autonomous = computed(() => ev.value.participations.filter((p) => p.selfLodged))

// Carnet d'hébergements : pré-remplir un nouvel hébergement, ou y ajouter un hébergement de la date (« Gérer les listes »)
loadBook().catch(() => {})
const canBook = computed(() => can('lists.manage'))
const inBook = (l) => book.entries.some((b) => key(b.name) === key(l.name) && (!b.city || !ev.value.city || key(b.city) === key(ev.value.city)))
const fromBook = ref('')
function pickFromBook() {
  const b = book.entries.find((x) => x.id === Number(fromBook.value))
  if (b) fresh.value = { name: b.name, address: [b.address, b.city && !key(b.address).includes(key(b.city)) ? b.city : ''].filter(Boolean).join(', '), phone: b.phone, website: b.website, details: b.details }
  fromBook.value = ''
}
async function addToBook(l) {
  const update = inBook(l)
  try {
    setBook(await post('/admin/lodging-book', { name: l.name, city: ev.value.city, address: l.address, phone: l.phone, website: l.website, details: l.details }))
    toast(update ? `${l.name} mis à jour dans le carnet` : `${l.name} ajouté au carnet`)
  } catch (e) { showError(e) }
}

async function save() { if (await apply(put(`/events/${ev.value.id}/days`, { days: grid }))) toast('Grilles enregistrées') }
const reset = () => confirm('Recalculer toutes les grilles d\'après les voyages (ou, sans voyage, les dates d\'arrivée et de départ) ? Les modifications faites à la main seront remplacées.') && apply(post(`/events/${ev.value.id}/days/reset`))
async function saveLodging(l) { if (await apply(put(`/events/${ev.value.id}/items/lodging/${l.id}`, lodgings[l.id]))) { editing.value = null; toast('Hébergement enregistré') } }
const removeLodging = (l) => confirm(`Supprimer ${l.name} ?`) && apply(del(`/events/${ev.value.id}/items/lodging/${l.id}`))
async function addLodging() { if (await apply(post(`/events/${ev.value.id}/items/lodging`, fresh.value))) { toast(`${fresh.value.name} ajouté`); fresh.value = blankLodging() } }
</script>

<template>
  <div class="two-cols">
    <div class="main-col">
      <section class="card">
        <div class="card-head">
          <h2>Présence jour par jour</h2>
          <div class="filters" role="group" aria-label="Grille affichée">
            <button v-for="[k, label] in GRIDS" :key="k" type="button" :aria-pressed="kind === k" @click="kind = k">{{ label }} · {{ total(k) }}</button>
          </div>
        </div>
        <p v-if="!ev.participations.length" class="empty">Ajoutez d'abord des personnes à l'étape Équipe.</p>
        <form v-else @submit.prevent="save"><fieldset :disabled="!allowed('events.edit')" style="border:0;padding:0;margin:0;min-width:0">
          <p class="muted small" style="margin:0 0 8px">Pré-remplies d'après les voyages : arrivée après 12h00, dîner seulement ; départ après 12h00, déjeuner compté.
            {{ GRIDS.find((g) => g[0] === kind)[3] }}</p>
          <div class="table-wrap">
            <table class="table">
              <thead><tr><th>Nom</th><th v-for="d in ev.dates" :key="d" class="c">{{ fdate(d, true) }}</th><th class="r">Total</th></tr></thead>
              <tbody>
                <tr v-for="p in ev.participations" :key="p.id">
                  <td style="white-space:nowrap"><b>{{ p.person.firstName || p.person.lastName }}</b></td>
                  <td v-for="d in ev.dates" :key="d" class="c">
                    <input v-model.number="grid[p.id][d][kind]" class="grid-input" type="number" min="0" :max="GRIDS.find((g) => g[0] === kind)[2]"
                      :aria-label="`${p.person.fullName}, ${fdate(d)}`"></td>
                  <td class="r"><b>{{ rowTotal(p.id, kind) }}</b></td>
                </tr>
              </tbody>
              <tfoot><tr><td>Total</td><td v-for="d in ev.dates" :key="d" class="c">{{ colTotal(d, kind) }}</td><td class="r">{{ total(kind) }}</td></tr></tfoot>
            </table>
          </div>
          <div class="actions" style="margin-top:14px">
            <button v-if="allowed('events.edit')" class="btn btn-primary">Enregistrer les grilles</button>
            <button v-if="allowed('events.edit')" type="button" class="btn" @click="reset">Recalculer depuis les voyages</button>
            <RouterLink class="btn btn-ghost" :to="`/events/${ev.id}/print/rooming`" target="_blank">Rooming-list PDF</RouterLink>
            <RouterLink v-if="allowed('finance.view')" class="btn btn-ghost" :to="`/events/${ev.id}/print/perdiem`" target="_blank">Défraiements PDF</RouterLink>
          </div>
        </fieldset></form>
      </section>
    </div>

    <aside class="side-col">
      <h2>Hébergements</h2>
      <p v-if="homeless().length" class="alert" style="margin:0">Sans hébergement : {{ homeless().map((p) => p.person.firstName || p.person.lastName).join(', ') }}.
        <RouterLink :to="`/events/${ev.id}/team`">Attribuer</RouterLink></p>
      <article v-if="autonomous.length" class="card autonomous">
        <h3 style="margin-bottom:4px">Autonomes</h3>
        <p class="muted small" style="margin:0 0 6px">Se logent par leurs propres moyens : sans chambre dans la rooming-list, nuits non comptées au devis.</p>
        <p class="small" style="margin:0"><b>{{ autonomous.map((p) => (p.person.firstName || p.person.lastName) + (p.lodgingNote ? ` (${p.lodgingNote})` : '')).join(', ') }}</b></p>
      </article>
      <article v-for="l in ev.lodgings" :key="l.id" class="card">
        <form v-if="editing === l.id" style="display:flex;flex-direction:column;gap:10px" @submit.prevent="saveLodging(l)">
          <label class="field">Nom<input v-model="lodgings[l.id].name" required></label>
          <label class="field">Adresse<input v-model="lodgings[l.id].address"></label>
          <label class="field">Téléphone<input v-model="lodgings[l.id].phone" type="tel"></label>
          <label class="field">Site web<input v-model="lodgings[l.id].website" type="url" placeholder="https://…"></label>
          <label class="field">Infos pratiques<textarea v-model="lodgings[l.id].details" placeholder="Horaires, code d'accès, distances…" /></label>
          <div class="actions"><button class="btn btn-primary">Enregistrer</button><button type="button" class="btn btn-ghost" @click="editing = null">Annuler</button></div>
        </form>
        <template v-else>
          <div class="card-head" style="margin-bottom:4px"><h3><Icon name="bed" :size="16" /> {{ l.name }}</h3>
            <span v-if="allowed('events.edit')" class="actions"><button class="btn btn-sm btn-icon" :aria-label="`Modifier ${l.name}`" @click="editing = l.id"><Icon name="edit" :size="16" /></button>
              <button class="btn btn-sm btn-icon btn-danger" :aria-label="`Supprimer ${l.name}`" @click="removeLodging(l)"><Icon name="trash" :size="16" /></button></span></div>
          <p class="muted small" style="margin:0">{{ [l.address, l.phone].filter(Boolean).join(' · ') }}</p>
          <p v-if="l.website" style="margin:6px 0 0"><a class="btn-ticket" :href="l.website" target="_blank" rel="noopener noreferrer">Site web ↗</a></p>
          <p v-if="l.details" class="small" style="margin:6px 0 0;white-space:pre-wrap">{{ l.details }}</p>
          <p class="small" style="margin:8px 0 0"><b>{{ guests(l).length ? guests(l).join(', ') : 'Personne attribué' }}</b></p>
          <button v-if="canBook" type="button" class="btn btn-sm btn-ghost" style="margin-top:8px" :title="inBook(l) ? 'Remplacer la fiche du carnet par celle-ci' : 'Retrouver cet hébergement pour les prochaines dates'" @click="addToBook(l)">
            <Icon name="bookmark" :size="16" />{{ inBook(l) ? 'Mettre à jour dans le carnet' : 'Ajouter au carnet' }}</button>
        </template>
      </article>
      <form v-if="allowed('events.edit')" class="card" style="display:flex;flex-direction:column;gap:10px" @submit.prevent="addLodging">
        <h3>Nouvel hébergement</h3>
        <label v-if="book.entries.length" class="field">Depuis le carnet<select v-model="fromBook" @change="pickFromBook">
          <option value="">— remplir à la main —</option>
          <option v-for="b in book.entries" :key="b.id" :value="b.id">{{ b.city ? `${b.name} — ${b.city}` : b.name }}</option></select></label>
        <label class="field">Nom<input v-model="fresh.name" required placeholder="Hôtel, appartement du théâtre…"></label>
        <label class="field">Adresse<input v-model="fresh.address"></label>
        <label class="field">Téléphone<input v-model="fresh.phone" type="tel"></label>
        <label class="field">Site web<input v-model="fresh.website" type="url" placeholder="https://…"></label>
        <button class="btn btn-primary">Ajouter</button>
      </form>
    </aside>
  </div>
</template>

<style scoped>
.card.autonomous { border-left: 4px solid var(--coral); }
</style>
