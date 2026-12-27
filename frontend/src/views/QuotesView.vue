<script setup>
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { can, get, post, setCompany, showError } from '../api.js'
import Icon from '../components/Icon.vue'
import Modal from '../components/Modal.vue'

/** Devis rédigés de la compagnie : liste par statut ; un nouveau devis s'ouvre dans l'éditeur. */
const props = defineProps({ id: String })
const router = useRouter()
const data = ref(null)
const company = ref(null)
const error = ref('')
const filter = ref('all')
const busy = ref(false)
const STATUS = { draft: ['Brouillon', 'dark'], sent: ['Envoyé', 'warn'], accepted: ['Accepté', 'ok'], refused: ['Refusé', 'bad'] }

watch(() => props.id, async (id) => {
  setCompany(Number(id))
  error.value = ''
  try { [data.value, company.value] = await Promise.all([get(`/companies/${id}/quotes`), get(`/companies/${id}`)]) } catch (e) { error.value = e.message }
}, { immediate: true })

const canEdit = computed(() => can('finance.edit', company.value?.permissions))
const key = (q) => q.eventId ? 'event' : q.status
const counts = computed(() => (data.value?.quotes || []).reduce((c, q) => ({ ...c, [key(q)]: (c[key(q)] || 0) + 1 }), {}))
const FILTERS = [['all', 'Tous'], ['draft', 'Brouillons'], ['sent', 'Envoyés'], ['accepted', 'Acceptés'], ['event', 'Date créée'], ['refused', 'Refusés']]
const shown = computed(() => (data.value?.quotes || []).filter((q) => filter.value === 'all' || key(q) === filter.value))
const money = (x) => (x ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR' })
// Nouveau devis : vierge, à partir d'un ancien devis, ou d'une date passée (dont celles des anciens devis importés)
const choosing = ref(false)
const sources = ref(null)
const mode = ref('blank')
const fromQuote = ref('')
const fromEvent = ref('')
const fdate = (iso) => iso.split('-').reverse().join('/')
async function openNew() {
  choosing.value = true
  ;[mode.value, fromQuote.value, fromEvent.value] = ['blank', '', '']
  try { sources.value = await get(`/companies/${props.id}/quote-sources`) } catch (e) { showError(e) }
}
async function create(body = null) {
  busy.value = true
  const payload = body ?? (mode.value === 'quote' ? { fromQuoteId: Number(fromQuote.value) } : mode.value === 'event' ? { fromEventId: Number(fromEvent.value) } : {})
  try { const q = await post(`/companies/${props.id}/quotes`, payload); router.push(`/quotes/${q.id}`) } catch (e) { showError(e) } finally { busy.value = false }
}
</script>

<template>
  <div class="page-head">
    <div><h1>Devis</h1><p>Devis rédigés pour les organisateurs ; un devis accepté devient une date de tournée en un clic.</p></div>
    <button v-if="canEdit" class="btn btn-primary" :disabled="busy" @click="openNew"><Icon name="plus" />Nouveau devis</button>
  </div>
  <div v-if="error" class="card empty"><h3>Devis non accessibles</h3><p>{{ error }}</p></div>
  <template v-else-if="data">
    <div v-if="!data.quotes.length" class="card empty"><h3>Aucun devis pour l'instant</h3>
      <p>Rédigez un devis : représentations, défraiements, déplacements ; puis téléchargez-le en PDF pour l'organisateur.</p></div>
    <section v-else class="card">
      <div class="filters" role="group" aria-label="Statut" style="margin-bottom:12px">
        <template v-for="[k, label] in FILTERS" :key="k"><button v-if="k === 'all' || counts[k]" type="button" :aria-pressed="filter === k" @click="filter = k">
          {{ label }} · {{ k === 'all' ? data.quotes.length : counts[k] }}</button></template>
      </div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>N°</th><th>Spectacle</th><th>Organisateur</th><th>Période</th><th class="c">Repr.</th><th class="r">Total HT</th><th>Statut</th><th></th></tr></thead>
        <tbody>
          <tr v-for="q in shown" :key="q.id">
            <td><RouterLink :to="`/quotes/${q.id}`"><b>{{ q.number }}</b></RouterLink></td>
            <td>{{ q.showTitle || '—' }}</td>
            <td>{{ q.organizer.split('\n')[0] || '—' }}<span v-if="q.city" class="muted small" style="display:block">{{ [q.venue, q.city].filter(Boolean).join(' · ') }}</span></td>
            <td>{{ q.periodLabel || '—' }}</td>
            <td class="c">{{ q.totals.performancesCount }}</td>
            <td class="r">{{ money(q.totals.totalHt) }}</td>
            <td><span v-if="q.eventId" class="chip ok">Date créée</span><span v-else class="chip" :class="STATUS[q.status][1]">{{ STATUS[q.status][0] }}<template v-if="q.status === 'sent' && q.sentOn"> le {{ q.sentOn.split('-').reverse().slice(0, 2).join('/') }}</template></span></td>
            <td class="r" style="white-space:nowrap">
              <RouterLink v-if="q.eventId" class="btn btn-sm" :to="`/events/${q.eventId}`">Voir la date →</RouterLink>
              <RouterLink v-else class="btn btn-sm" :to="`/quotes/${q.id}`">{{ canEdit ? 'Modifier' : 'Ouvrir' }}</RouterLink>
              <button v-if="canEdit" type="button" class="btn btn-sm btn-ghost" title="Nouveau devis reprenant celui-ci (sans les dates, aux tarifs actuels)" :disabled="busy" @click="create({ fromQuoteId: q.id })">Reprendre</button></td>
          </tr>
        </tbody>
      </table></div>
    </section>
  </template>

  <Modal :open="choosing" title="Nouveau devis" @close="choosing = false">
    <form style="display:flex;flex-direction:column;gap:12px" @submit.prevent="create()">
      <label class="check"><input v-model="mode" type="radio" value="blank"><span><b>Devis vierge</b><span class="muted small" style="display:block">Tarifs de la compagnie ; défraiements repris du dernier devis du spectacle.</span></span></label>
      <label class="check"><input v-model="mode" type="radio" value="quote" :disabled="!sources?.quotes.length"><span><b>À partir d'un ancien devis</b>
        <span class="muted small" style="display:block">Représentations, défraiements, déplacements et organisateur repris ; dates à indiquer.</span></span></label>
      <select v-if="mode === 'quote'" v-model="fromQuote" required aria-label="Devis à reprendre">
        <option value="" disabled>— choisir un devis —</option>
        <option v-for="x in sources.quotes" :key="x.id" :value="x.id">{{ x.number }} · {{ x.showTitle }} · {{ [x.venue, x.city].filter(Boolean).join(', ') || 'lieu ?' }}{{ x.periodLabel ? ' · ' + x.periodLabel : '' }}</option>
      </select>
      <label class="check"><input v-model="mode" type="radio" value="event" :disabled="!sources?.events.length"><span><b>À partir d'une date</b>
        <span class="muted small" style="display:block">Les dates déjà faites, dont celles des anciens devis importés : cachet, défraiements d'après la présence de l'équipe, déplacements du devis initial.</span></span></label>
      <select v-if="mode === 'event'" v-model="fromEvent" required aria-label="Date à reprendre">
        <option value="" disabled>— choisir une date —</option>
        <option v-for="x in sources.events" :key="x.id" :value="x.id">{{ fdate(x.firstDate) }} · {{ x.showTitle }} · {{ [x.venue, x.city].filter(Boolean).join(', ') }}{{ x.signedNumber ? ' · devis ' + x.signedNumber : '' }}</option>
      </select>
      <p class="muted small" style="margin:0">Le nouveau devis prend un nouveau numéro et les tarifs actuels de la compagnie (repas, nuitée, TVA).</p>
      <div class="actions"><button class="btn btn-primary" :disabled="busy || (mode === 'quote' && !fromQuote) || (mode === 'event' && !fromEvent)">Créer le devis</button>
        <button type="button" class="btn btn-ghost" @click="choosing = false">Annuler</button></div>
    </form>
  </Modal>
</template>
