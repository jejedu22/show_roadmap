<script setup>
import { computed, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { api, get, post, put, setCompany, showError, toast } from '../api.js'
import Icon from '../components/Icon.vue'

/**
 * Éditeur d'un devis : en-tête, représentations, défraiements jour par jour, déplacements ; totaux en direct.
 * Enregistrer, PDF, statut (envoyé, accepté, refusé), dupliquer, et « Créer la date » (date pré-remplie, devis initial rempli).
 */
const props = defineProps({ id: String })
const router = useRouter()
const q = ref(null)
const form = ref(null)
const saved = ref('')
const busy = ref(false)
const STATUS = { draft: ['Brouillon', 'dark'], sent: ['Envoyé', 'warn'], accepted: ['Accepté', 'ok'], refused: ['Refusé', 'bad'] }
const txt = (x) => (x ?? '') === '' ? '' : String(x).replace('.', ',')

function load(data) {
  q.value = data
  setCompany(data.companyId)
  form.value = {
    number: data.number, showId: data.showId, issuedOn: data.issuedOn, validUntil: data.validUntil || '', organizer: data.organizer, venue: data.venue, city: data.city,
    firstDate: data.firstDate || '', lastDate: data.lastDate || '', period: data.period, notes: data.notes,
    mealRate: data.mealRate.toFixed(2).replace('.', ','), nightRate: data.nightRate.toFixed(2).replace('.', ','), vatRate: txt(data.vatRate),
    performances: data.performances.map((l) => ({ ...l, amount: txt(l.amount) })),
    days: data.days.map((d) => ({ ...d, day: d.day || '' })),
    travel: data.travel.map((l) => ({ ...l, amount: txt(l.amount) })),
  }
  saved.value = JSON.stringify(form.value)
}
watch(() => props.id, async (id) => { try { load(await get(`/quotes/${id}`)) } catch (e) { showError(e) } }, { immediate: true })

const dirty = computed(() => form.value && JSON.stringify(form.value) !== saved.value)
onBeforeRouteLeave(() => !dirty.value || confirm('Quitter sans enregistrer les modifications du devis ?'))
const locked = computed(() => !q.value?.canEdit)

// Totaux, comme le serveur (Quotes::totals)
const num = (v) => { const n = Number(String(v ?? '').replace(/[\s  ]/g, '').replace(',', '.')); return Number.isFinite(n) ? n : 0 }
const r2 = (x) => Math.round(x * 100) / 100
const totals = computed(() => {
  const f = form.value
  if (!f) return {}
  const sum = (list, k) => list.reduce((s, x) => s + num(x[k]), 0)
  const cession = sum(f.performances, 'amount'); const lunches = sum(f.days, 'lunches'); const dinners = sum(f.days, 'dinners'); const nights = sum(f.days, 'nights')
  const meals = (lunches + dinners) * num(f.mealRate); const lodging = nights * num(f.nightRate); const travel = sum(f.travel, 'amount')
  const ht = cession + meals + lodging + travel; const vat = r2(ht * num(f.vatRate) / 100)
  return { cession: r2(cession), perfs: sum(f.performances, 'count'), lunches, dinners, nights, allowances: r2(meals + lodging), meals: r2(meals), travel: r2(travel), ht: r2(ht), vat, ttc: r2(ht + vat) }
})
const money = (x) => (x ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' })

const add = (k) => form.value[k].push({ performances: { label: 'Représentation', count: 1, tariff: 'TP', amount: '' }, days: { label: '', day: '', people: 0, lunches: 0, dinners: 0, nights: 0 },
  travel: { label: '', detail: '', amount: '' } }[k])

/** Jours datés d'après la 1re représentation : « J-2 » → 2 jours avant, « J », « J Représentation 2 »… → jours de représentation, « Départ » → lendemain du dernier */
function dateDays() {
  const f = form.value
  if (!f.firstDate) return showError('Indiquez d\'abord la date de la première représentation.')
  const shift = (iso, n) => { const d = new Date(`${iso}T12:00:00`); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10) }
  let perf = 0; let prev = null
  for (const d of f.days) {
    const m = d.label.match(/^\s*J(?![a-zà-ÿ])\s*([+\-−]\s*\d+)?/i)
    if (m && m[1]) d.day = shift(f.firstDate, Number(m[1].replace(/\s/g, '').replace('−', '-')))
    else if (m) d.day = shift(f.firstDate, perf++)
    else if (/d[ée]part/i.test(d.label)) d.day = shift(f.lastDate || prev || f.firstDate, 1)
    else d.day = prev ? shift(prev, 1) : f.firstDate
    prev = d.day
  }
}

async function save() {
  busy.value = true
  try { load(await put(`/quotes/${props.id}`, form.value)); toast('Devis enregistré'); return true } catch (e) { showError(e); return false } finally { busy.value = false }
}
async function setStatus(status) {
  if (dirty.value && !(await save())) return
  try { load(await put(`/quotes/${props.id}/status`, { status })); toast(`Devis ${STATUS[status][0].toLowerCase()}`) } catch (e) { showError(e) }
}
async function duplicate() {
  if (dirty.value && !(await save())) return
  try { const c = await post(`/quotes/${props.id}/duplicate`); toast(`Copie ${c.number} créée`); router.push(`/quotes/${c.id}`) } catch (e) { showError(e) }
}
async function openPdf() {
  if (dirty.value && !(await save())) return
  window.open(`/api/quotes/${props.id}/pdf`, '_blank', 'noopener')
}
async function remove() {
  if (!confirm(`Supprimer le devis ${q.value.number} ?`)) return
  try { await api(`/quotes/${props.id}`, { method: 'DELETE' }); saved.value = JSON.stringify(form.value); router.push(`/companies/${q.value.companyId}/quotes`) } catch (e) { showError(e) }
}
async function createEvent() {
  if (dirty.value && !(await save())) return
  if (!confirm(`Créer la date à partir du devis ${q.value.number} ? Elle sera en ${q.value.status === 'accepted' ? 'confirmé' : 'option'}, avec le cachet, les tarifs et le devis initial du devis.`)) return
  try { const r = await post(`/quotes/${props.id}/event`); toast('Date créée'); router.push(`/events/${r.eventId}`) } catch (e) { showError(e) }
}
</script>

<template>
  <template v-if="q && form">
    <RouterLink class="back-link" :to="`/companies/${q.companyId}/quotes`">← Devis</RouterLink>
    <div class="page-head">
      <div><h1>Devis {{ q.number }} <span v-if="q.eventId" class="chip ok">Date créée</span><span v-else class="chip" :class="STATUS[q.status][1]">{{ STATUS[q.status][0] }}</span></h1>
        <p>{{ [q.showTitle, q.organizer.split('\n')[0]].filter(Boolean).join(' · ') }}</p></div>
      <div class="actions">
        <button v-if="!locked" class="btn btn-primary" :disabled="busy || !dirty" @click="save">Enregistrer</button>
        <button class="btn" @click="openPdf"><Icon name="file" :size="16" />PDF</button>
        <template v-if="!locked">
          <button class="btn" @click="duplicate"><Icon name="copy" :size="16" />Dupliquer</button>
          <button v-if="q.status === 'draft'" class="btn" @click="setStatus('sent')">Marquer envoyé</button>
          <button v-if="['draft', 'sent'].includes(q.status)" class="btn" @click="setStatus('accepted')">Marquer accepté</button>
          <button v-if="q.status === 'sent'" class="btn" @click="setStatus('refused')">Refusé</button>
          <button v-if="['accepted', 'refused'].includes(q.status) && !q.eventId" class="btn btn-ghost" @click="setStatus('sent')">Revenir à « envoyé »</button>
          <RouterLink v-if="q.eventId" class="btn btn-sun" :to="`/events/${q.eventId}`">Voir la date →</RouterLink>
          <button v-else-if="q.canCreateEvent" class="btn btn-sun" @click="createEvent">Créer la date →</button>
        </template>
      </div>
    </div>
    <p v-if="dirty" class="chip warn" style="margin:-6px 0 12px">Modifications non enregistrées</p>

    <div class="two-cols">
      <fieldset class="main-col" :disabled="locked" style="border:0;padding:0;margin:0;min-width:0">
        <section class="card">
          <h2 style="margin-bottom:12px">En-tête</h2>
          <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(170px,1fr))">
            <label class="field">N° de devis<input v-model="form.number" maxlength="40" required></label>
            <label class="field">Fourni le<input v-model="form.issuedOn" type="date" required></label>
            <label class="field">Valable jusqu'au<input v-model="form.validUntil" type="date"></label>
            <label class="field">Spectacle<select v-model="form.showId" required><option v-for="s in q.shows" :key="s.id" :value="s.id">{{ s.title }}</option></select></label>
            <label class="field" style="grid-column:span 2">Organisateur<textarea v-model="form.organizer" rows="2" placeholder="Structure, service, à l'attention de…" /></label>
            <label class="field">Lieu<input v-model="form.venue" maxlength="255"></label>
            <label class="field">Ville<input v-model="form.city" maxlength="120"></label>
            <label class="field">Première représentation<input v-model="form.firstDate" type="date"></label>
            <label class="field">Dernière<input v-model="form.lastDate" type="date" :min="form.firstDate"></label>
            <label class="field" style="grid-column:span 2">ou période en clair<input v-model="form.period" maxlength="120" placeholder="décembre 2026 – à déterminer" :disabled="!!form.firstDate"></label>
          </div>
        </section>

        <section class="card">
          <h2 style="margin-bottom:10px">Représentations</h2>
          <div class="table-wrap"><table class="table qt">
            <thead><tr><th>Intitulé</th><th class="c" style="width:90px">Nombre</th><th style="width:130px">Tarif</th><th class="r" style="width:140px">Montant HT</th><th style="width:40px"></th></tr></thead>
            <tbody><tr v-for="(l, i) in form.performances" :key="i">
              <td><input v-model="l.label" maxlength="120" aria-label="Intitulé"></td><td><input v-model.number="l.count" type="number" min="0" class="c" aria-label="Nombre"></td>
              <td><input v-model="l.tariff" maxlength="40" placeholder="TP, scolaire…" aria-label="Tarif"></td><td><input v-model="l.amount" inputmode="decimal" class="r" aria-label="Montant HT"></td>
              <td><button v-if="!locked" type="button" class="btn btn-sm btn-icon btn-danger" aria-label="Retirer la ligne" @click="form.performances.splice(i, 1)"><Icon name="trash" :size="14" /></button></td></tr></tbody>
          </table></div>
          <div class="actions" style="margin-top:8px"><button v-if="!locked" type="button" class="btn btn-sm" @click="add('performances')"><Icon name="plus" :size="16" />Ajouter une ligne</button>
            <span class="small" style="margin-left:auto">Total cession : <b>{{ money(totals.cession) }}</b></span></div>
        </section>

        <section class="card">
          <div class="card-head" style="margin-bottom:6px"><h2>Défraiements</h2>
            <button v-if="!locked && form.days.length" type="button" class="btn btn-sm" :disabled="!form.firstDate" title="J-2, J-1, J…, Départ d'après la date de la première représentation" @click="dateDays">Dater les jours</button></div>
          <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));margin-bottom:10px">
            <label class="field">Repas (€ HT)<input v-model="form.mealRate" inputmode="decimal"></label>
            <label class="field">Hôtel + pdéj. (€, 0 = PEC)<input v-model="form.nightRate" inputmode="decimal"></label>
          </div>
          <div class="table-wrap"><table class="table qt">
            <thead><tr><th>Jour</th><th>Date</th><th class="c" style="width:72px">Pers.</th><th class="c" style="width:72px">Midi</th><th class="c" style="width:72px">Soir</th><th class="c" style="width:72px" title="Hôtel + petit-déjeuner">Hôtel</th><th style="width:40px"></th></tr></thead>
            <tbody><tr v-for="(d, i) in form.days" :key="i">
              <td style="min-width:170px"><input v-model="d.label" maxlength="120" placeholder="J-1 Arrivée artistes, montage" aria-label="Jour"></td><td style="min-width:132px"><input v-model="d.day" type="date" aria-label="Date"></td>
              <td v-for="k in ['people', 'lunches', 'dinners', 'nights']" :key="k"><input v-model.number="d[k]" type="number" min="0" class="c" :aria-label="k"></td>
              <td style="white-space:nowrap"><button v-if="!locked" type="button" class="btn btn-sm btn-icon btn-danger" aria-label="Retirer le jour" @click="form.days.splice(i, 1)"><Icon name="trash" :size="14" /></button></td></tr></tbody>
          </table></div>
          <div class="actions" style="margin-top:8px"><button v-if="!locked" type="button" class="btn btn-sm" @click="add('days')"><Icon name="plus" :size="16" />Ajouter un jour</button>
            <span class="small" style="margin-left:auto">{{ totals.lunches }} midis · {{ totals.dinners }} soirs · {{ totals.nights }} nuitées → <b>{{ money(totals.allowances) }}</b></span></div>
        </section>

        <section class="card">
          <h2 style="margin-bottom:10px">Déplacements équipe / décor</h2>
          <div class="table-wrap"><table class="table qt">
            <thead><tr><th style="width:30%">Intitulé</th><th>Détail</th><th class="r" style="width:140px">Montant HT</th><th style="width:40px"></th></tr></thead>
            <tbody><tr v-for="(l, i) in form.travel" :key="i">
              <td><input v-model="l.label" maxlength="120" placeholder="7 personnes, Transport décor…" aria-label="Intitulé"></td><td><input v-model="l.detail" maxlength="255" placeholder="SNCF, véhicule…" aria-label="Détail"></td>
              <td><input v-model="l.amount" inputmode="decimal" class="r" aria-label="Montant HT"></td>
              <td><button v-if="!locked" type="button" class="btn btn-sm btn-icon btn-danger" aria-label="Retirer la ligne" @click="form.travel.splice(i, 1)"><Icon name="trash" :size="14" /></button></td></tr></tbody>
          </table></div>
          <div class="actions" style="margin-top:8px"><button v-if="!locked" type="button" class="btn btn-sm" @click="add('travel')"><Icon name="plus" :size="16" />Ajouter une ligne</button>
            <span class="small" style="margin-left:auto">Total déplacements : <b>{{ money(totals.travel) }}</b></span></div>
          <p class="muted small" style="margin:8px 0 0">Une ligne dont l'intitulé ou le détail parle du décor est mise à part dans le devis initial de la date (non comparée au réalisé).</p>
        </section>

        <section class="card">
          <label class="field">Mentions en bas du devis<textarea v-model="form.notes" rows="2" placeholder="Conditions, contact administratif…" /></label>
        </section>
      </fieldset>

      <aside class="side-col">
        <section class="card qt-totals">
          <h2 style="margin-bottom:8px">Totaux</h2>
          <div><span>Cession <span class="muted small">({{ totals.perfs }} repr.)</span></span><b>{{ money(totals.cession) }}</b></div>
          <div><span>Défraiements</span><b>{{ money(totals.allowances) }}</b></div>
          <div><span>Déplacements</span><b>{{ money(totals.travel) }}</b></div>
          <div class="strong"><span>Total HT</span><b>{{ money(totals.ht) }}</b></div>
          <div class="vat"><span>TVA <input v-model="form.vatRate" inputmode="decimal" :disabled="locked" aria-label="Taux de TVA" style="width:56px;min-height:28px;padding:2px 6px;display:inline-block"> %</span><b>{{ money(totals.vat) }}</b></div>
          <div class="big"><span>Total TTC</span><b>{{ money(totals.ttc) }}</b></div>
        </section>
        <section v-if="!q.eventId" class="card">
          <h3 style="margin-bottom:6px">Créer la date</h3>
          <ul class="small qt-steps">
            <li>Spectacle, lieu, ville{{ form.firstDate ? '' : ' (dates à indiquer)' }} et {{ totals.perfs }} représentation{{ totals.perfs > 1 ? 's' : '' }}</li>
            <li>Cachet {{ money(totals.cession) }}, tarifs repas, nuitée et TVA</li>
            <li>Arrivées et départ d'après les jours datés</li>
            <li>Devis initial rempli, comparé ensuite au réalisé</li>
            <li>En {{ q.status === 'accepted' ? 'confirmé' : 'option' }}{{ q.status === 'accepted' ? '' : ' (confirmé si le devis est accepté)' }}</li>
          </ul>
          <p class="muted small" style="margin:8px 0 0">L'équipe, les voyages et l'hébergement se saisissent ensuite dans la date.</p>
          <button v-if="!locked" type="button" class="btn btn-sm btn-ghost btn-danger" style="margin-top:10px" @click="remove"><Icon name="trash" :size="14" />Supprimer le devis</button>
        </section>
      </aside>
    </div>
  </template>
</template>

<style scoped>
.qt td { padding: 4px 6px; }
.qt input { min-height: 34px; padding: 4px 8px; }
.qt input.c { text-align: center; } .qt input.r { text-align: right; }
.qt input[type=number] { min-width: 52px; padding: 4px; -moz-appearance: textfield; appearance: textfield; }
.qt input[type=number]::-webkit-inner-spin-button, .qt input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
.qt-totals > div { display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid var(--line); font-variant-numeric: tabular-nums; }
.qt-totals > div.strong { font-weight: 700; }
.qt-totals > div.big { border: 0; font-size: 18px; font-family: var(--display); }
.qt-steps { margin: 0; padding-left: 18px; display: flex; flex-direction: column; gap: 4px; }
</style>
