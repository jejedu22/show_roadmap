<script setup>
import { computed, ref, watch } from 'vue'
import { get, setCompany } from '../api.js'
import { fdate } from '../format.js'
import Icon from '../components/Icon.vue'

/**
 * Suivi des cessions de la compagnie : cachets (HT ou TTC) des dates non annulées, par mois de la première représentation
 * et par année ; tous les spectacles (une colonne par spectacle) ou un spectacle (dates, représentations, devis initial).
 */
const props = defineProps({ id: String })
const data = ref(null)
const error = ref('')
const scope = ref('all') // all | show
const showId = ref(null)
const year = ref(new Date().getFullYear())
const mode = ref('month') // month | year
const withOptions = ref(true)
const ttc = ref(false)
const open = ref(null)
const MONTHS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre']
const SHORT = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.']

watch(() => props.id, async (id) => {
  setCompany(Number(id))
  data.value = null
  error.value = ''
  try {
    data.value = await get(`/companies/${id}/cessions`)
    showId.value = data.value.shows[0]?.id ?? null
    const years = [...new Set(data.value.rows.map((r) => Number(r.firstDate.slice(0, 4))))]
    if (years.length && !years.includes(year.value)) year.value = years.filter((y) => y <= year.value).pop() ?? years[0]
  } catch (e) { error.value = e.message }
}, { immediate: true })

/** « 4 500 € », ou avec les centimes s'il y en a (« 6 329,50 € ») */
const money = (x) => (x ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: 'EUR', minimumFractionDigits: Number.isInteger(Math.round((x ?? 0) * 100) / 100) ? 0 : 2 })
const amount = (r) => ttc.value ? r.feeTtc : r.fee
const unit = computed(() => ttc.value ? 'TTC' : 'HT')
const signed = (r) => r.signedCession === null ? null : ttc.value ? Math.round(r.signedCession * (1 + r.vatRate / 100) * 100) / 100 : r.signedCession
const rows = computed(() => (data.value?.rows || []).filter((r) => (withOptions.value || r.status !== 'option') && (scope.value === 'all' || r.showId === showId.value)))
const shows = computed(() => scope.value === 'all' ? data.value.shows : data.value.shows.filter((s) => s.id === showId.value))
const years = computed(() => [...new Set([...(data.value?.rows || []).map((r) => Number(r.firstDate.slice(0, 4))), year.value])].sort())
const yearOf = (r) => Number(r.firstDate.slice(0, 4))
const monthOf = (r) => Number(r.firstDate.slice(5, 7)) - 1
const sum = (list) => Math.round(list.reduce((s, r) => s + amount(r), 0) * 100) / 100
const inYear = computed(() => rows.value.filter((r) => yearOf(r) === year.value))
const prevYear = computed(() => sum(rows.value.filter((r) => yearOf(r) === year.value - 1)))

const kpi = computed(() => {
  const total = sum(inYear.value)
  const options = inYear.value.filter((r) => r.status === 'option')
  const perfs = inYear.value.reduce((s, r) => s + r.performances, 0)
  return { total, options: sum(options), optionDates: options.length, dates: inYear.value.length, perfs,
    average: perfs ? Math.round(total / perfs) : 0, trend: prevYear.value ? Math.round((total - prevYear.value) / prevYear.value * 100) : null }
})
const byMonth = computed(() => MONTHS.map((label, m) => {
  const list = inYear.value.filter((r) => monthOf(r) === m)
  return { m, label, list, total: sum(list), options: sum(list.filter((r) => r.status === 'option')),
    perShow: Object.fromEntries(shows.value.map((s) => { const l = list.filter((r) => r.showId === s.id); return [s.id, { total: sum(l), options: sum(l.filter((r) => r.status === 'option')) }] })),
    perfs: list.reduce((s, r) => s + r.performances, 0), signed: list.some((r) => r.signedCession !== null) ? list.reduce((s, r) => s + (signed(r) ?? 0), 0) : null }
}))
const maxMonth = computed(() => Math.max(1, ...byMonth.value.map((x) => x.total)))
const cumul = (m) => byMonth.value.slice(0, m + 1).reduce((s, x) => s + x.total, 0)
const byYear = computed(() => years.value.map((y) => {
  const list = rows.value.filter((r) => yearOf(r) === y)
  return { y, list, total: sum(list), perShow: Object.fromEntries(shows.value.map((s) => [s.id, sum(list.filter((r) => r.showId === s.id))])),
    perfs: list.reduce((s, r) => s + r.performances, 0), signed: list.some((r) => r.signedCession !== null) ? list.reduce((s, r) => s + (signed(r) ?? 0), 0) : null }
}).filter((x) => x.list.length || x.y === year.value))
const showTotal = (id) => sum(inYear.value.filter((r) => r.showId === id))
const fmt = (x) => x ? money(x) : '—'
const period = (r) => r.firstDate === r.lastDate ? fdate(r.firstDate, true) : `${fdate(r.firstDate, true)} → ${fdate(r.lastDate, true)}`
const gap = (r) => r.signedCession !== null && Math.abs(signed(r) - amount(r)) >= 0.01
const toggle = (key) => { open.value = open.value === key ? null : key }
const exportUrl = computed(() => `/api/companies/${props.id}/cessions.xlsx?` + new URLSearchParams({ year: year.value, options: withOptions.value ? 1 : 0, ttc: ttc.value ? 1 : 0, ...(scope.value === 'show' ? { show: showId.value } : {}) }))
const title = computed(() => scope.value === 'show' ? data.value.shows.find((s) => s.id === showId.value)?.title : 'Tous les spectacles')
</script>

<template>
  <div class="page-head"><div><h1>Cessions</h1><p>Montants de cession (cachet {{ unit }}) des dates de la compagnie, par mois de la première représentation. Les dates annulées ne sont pas comptées.</p></div></div>
  <div v-if="error" class="card empty"><h3>Cessions non accessibles</h3><p>{{ error }}</p></div>
  <template v-else-if="data">
    <div class="ces-bar">
      <div class="filters" role="group" aria-label="Spectacles"><button type="button" :aria-pressed="scope === 'all'" @click="scope = 'all'">Tous les spectacles</button>
        <button type="button" :aria-pressed="scope === 'show'" :disabled="!data.shows.length" @click="scope = 'show'">Par spectacle</button></div>
      <select v-if="scope === 'show'" v-model="showId" aria-label="Spectacle"><option v-for="s in data.shows" :key="s.id" :value="s.id">{{ s.title }}</option></select>
      <select v-model="year" aria-label="Année"><option v-for="y in years" :key="y" :value="y">{{ y }}</option></select>
      <div class="filters" role="group" aria-label="Regroupement"><button type="button" :aria-pressed="mode === 'month'" @click="mode = 'month'">Par mois</button>
        <button type="button" :aria-pressed="mode === 'year'" @click="mode = 'year'">Par année</button></div>
      <label class="check"><input v-model="withOptions" type="checkbox">Inclure les options</label>
      <label class="check"><input v-model="ttc" type="checkbox">TTC</label>
      <a class="btn btn-sm" style="margin-left:auto" :href="exportUrl"><Icon name="download" :size="16" />Export Excel</a>
    </div>

    <div class="ces-kpis">
      <div class="card kpi"><small>Total {{ year }} ({{ unit }})</small><b>{{ money(kpi.total) }}</b>
        <em v-if="kpi.trend !== null" :class="kpi.trend >= 0 ? 'up' : 'down'">{{ kpi.trend >= 0 ? '▲ +' : '▼ ' }}{{ kpi.trend }} % vs {{ year - 1 }}</em><em v-else class="muted">{{ kpi.dates }} date{{ kpi.dates > 1 ? 's' : '' }}</em></div>
      <div class="card kpi"><small>dont confirmé</small><b>{{ money(kpi.total - kpi.options) }}</b><em class="muted">{{ kpi.dates - kpi.optionDates }} date{{ kpi.dates - kpi.optionDates > 1 ? 's' : '' }}</em></div>
      <div class="card kpi"><small>dont en option</small><b>{{ withOptions ? money(kpi.options) : '—' }}</b><em class="opt">{{ withOptions ? `${kpi.optionDates} date${kpi.optionDates > 1 ? 's' : ''}` : 'options exclues' }}</em></div>
      <div class="card kpi"><small>Cession moyenne / représentation</small><b>{{ kpi.perfs ? money(kpi.average) : '—' }}</b><em class="muted">{{ kpi.perfs }} représentation{{ kpi.perfs > 1 ? 's' : '' }}</em></div>
    </div>

    <template v-if="mode === 'month'">
      <section class="card">
        <h2 style="margin-bottom:10px">Répartition mensuelle {{ year }}<span v-if="scope === 'show'" class="muted small" style="font-weight:400"> · {{ title }}</span></h2>
        <div class="ces-chart" role="img" :aria-label="`Cessions par mois en ${year}`">
          <div v-for="x in byMonth" :key="x.m" class="col" :title="`${x.label} : ${money(x.total)}${x.options ? ` (dont option ${money(x.options)})` : ''}`">
            <div class="stack" :style="{ height: `${x.total / maxMonth * 100}%` }">
              <div v-if="x.options" class="o" :style="{ height: `${x.options / (x.total || 1) * 100}%` }" /><div class="c" />
            </div>
            <span>{{ SHORT[x.m] }}</span>
          </div>
        </div>
        <p class="legend"><span><i class="c" />Confirmé</span><span v-if="withOptions"><i class="o" />Option</span></p>
      </section>

      <section v-if="scope === 'all'" class="card">
        <h2 style="margin-bottom:2px">Par mois et par spectacle</h2>
        <p class="muted small" style="margin:0 0 10px">Cliquez sur un mois pour voir ses dates.</p>
        <div class="table-wrap"><table class="table ces">
          <thead><tr><th>Mois</th><th v-for="s in shows" :key="s.id" class="r">{{ s.title }}</th><th class="r">Total</th></tr></thead>
          <tbody>
            <template v-for="x in byMonth" :key="x.m">
              <tr class="mrow" :class="{ open: open === x.m, clickable: x.list.length }" @click="x.list.length && toggle(x.m)">
                <td><b>{{ x.list.length ? (open === x.m ? '▾ ' : '▸ ') : '' }}{{ x.label }}</b></td>
                <td v-for="s in shows" :key="s.id" class="r" :class="{ zero: !x.perShow[s.id].total }">{{ fmt(x.perShow[s.id].total) }}<span v-if="x.perShow[s.id].options" class="opt"> dont option</span></td>
                <td class="r tot">{{ fmt(x.total) }}</td>
              </tr>
              <template v-if="open === x.m">
                <tr v-for="r in x.list" :key="r.id" class="sub">
                  <td><RouterLink :to="`/events/${r.id}/quote`">{{ period(r) }} · {{ r.venue }}<template v-if="r.city"> — {{ r.city }}</template></RouterLink>
                    <span v-if="r.status === 'option'" class="chip warn">Option</span></td>
                  <td v-for="s in shows" :key="s.id" class="r">{{ r.showId === s.id ? fmt(amount(r)) : '' }}</td><td></td>
                </tr>
              </template>
            </template>
          </tbody>
          <tfoot><tr><td>Total {{ year }}</td><td v-for="s in shows" :key="s.id" class="r">{{ fmt(showTotal(s.id)) }}</td><td class="r">{{ fmt(kpi.total) }}</td></tr></tfoot>
        </table></div>
      </section>

      <section v-else class="card">
        <h2 style="margin-bottom:2px">{{ title }} — {{ year }}</h2>
        <p class="muted small" style="margin:0 0 10px">Mois sans date masqués. « Devis initial » : cession du devis signé, quand il est saisi ; un écart avec le cachet est signalé en rouge.</p>
        <div v-if="!inYear.length" class="empty">Aucune date en {{ year }}.</div>
        <div v-else class="table-wrap"><table class="table ces">
          <thead><tr><th>Mois</th><th class="r">Dates</th><th class="r">Représentations</th><th class="r">Cession {{ unit }}</th><th class="r">Devis initial</th><th class="r">Cumul</th></tr></thead>
          <tbody>
            <template v-for="x in byMonth.filter((x) => x.list.length)" :key="x.m">
              <tr class="mrow clickable" :class="{ open: open === x.m }" @click="toggle(x.m)">
                <td><b>{{ open === x.m ? '▾' : '▸' }} {{ x.label }}</b></td><td class="r">{{ x.list.length }}</td><td class="r">{{ x.perfs }}</td>
                <td class="r">{{ fmt(x.total) }}<span v-if="x.options" class="opt"> dont option {{ money(x.options) }}</span></td>
                <td class="r">{{ x.signed === null ? '—' : money(x.signed) }}</td><td class="r muted">{{ money(cumul(x.m)) }}</td>
              </tr>
              <template v-if="open === x.m">
                <tr v-for="r in x.list" :key="r.id" class="sub">
                  <td><RouterLink :to="`/events/${r.id}/quote`">{{ period(r) }} · {{ r.venue }}<template v-if="r.city"> — {{ r.city }}</template></RouterLink>
                    <span class="chip" :class="r.status === 'option' ? 'warn' : 'ok'">{{ r.status === 'option' ? 'Option' : 'Confirmé' }}</span></td>
                  <td></td><td class="r">{{ r.performances }}</td><td class="r">{{ fmt(amount(r)) }}</td>
                  <td class="r" :class="{ gap: gap(r) }" :title="gap(r) ? 'Différent du cachet saisi' : ''">{{ signed(r) === null ? '—' : money(signed(r)) }}</td><td></td>
                </tr>
              </template>
            </template>
          </tbody>
          <tfoot><tr><td>Total {{ year }}</td><td class="r">{{ kpi.dates }}</td><td class="r">{{ kpi.perfs }}</td><td class="r">{{ money(kpi.total) }}</td>
            <td class="r">{{ byMonth.some((x) => x.signed !== null) ? money(byMonth.reduce((s, x) => s + (x.signed ?? 0), 0)) : '—' }}</td><td></td></tr></tfoot>
        </table></div>
      </section>
    </template>

    <section v-else class="card">
      <h2 style="margin-bottom:2px">Par année<span v-if="scope === 'show'" class="muted small" style="font-weight:400"> · {{ title }}</span></h2>
      <p class="muted small" style="margin:0 0 10px">Toutes les années où {{ scope === 'show' ? 'le spectacle' : 'la compagnie' }} a des dates.</p>
      <div class="table-wrap"><table class="table ces">
        <thead><tr><th>Année</th><template v-if="scope === 'all'"><th v-for="s in shows" :key="s.id" class="r">{{ s.title }}</th></template>
          <th class="r">{{ scope === 'all' ? 'Total' : `Cession ${unit}` }}</th><th class="r">Dates</th><th class="r">Représentations</th><th v-if="scope === 'show'" class="r">Devis initial</th></tr></thead>
        <tbody><tr v-for="x in byYear" :key="x.y" :class="{ current: x.y === year }">
          <td><b v-if="x.y === year">{{ x.y }}</b><template v-else>{{ x.y }}</template></td>
          <template v-if="scope === 'all'"><td v-for="s in shows" :key="s.id" class="r" :class="{ zero: !x.perShow[s.id] }">{{ fmt(x.perShow[s.id]) }}</td></template>
          <td class="r tot">{{ fmt(x.total) }}</td><td class="r">{{ x.list.length }}</td><td class="r">{{ x.perfs }}</td>
          <td v-if="scope === 'show'" class="r">{{ x.signed === null ? '—' : money(x.signed) }}</td>
        </tr></tbody>
        <tfoot><tr><td>Total</td><template v-if="scope === 'all'"><td v-for="s in shows" :key="s.id" class="r">{{ fmt(byYear.reduce((t, x) => t + x.perShow[s.id], 0)) }}</td></template>
          <td class="r">{{ fmt(byYear.reduce((t, x) => t + x.total, 0)) }}</td><td class="r">{{ byYear.reduce((t, x) => t + x.list.length, 0) }}</td>
          <td class="r">{{ byYear.reduce((t, x) => t + x.perfs, 0) }}</td><td v-if="scope === 'show'"></td></tr></tfoot>
      </table></div>
    </section>
  </template>
</template>

<style scoped>
.ces-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 16px; }
.ces-bar select { width: auto; }
.ces-bar .check { display: inline-flex; gap: 6px; align-items: center; font-weight: 600; color: var(--muted); }
.ces-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 16px; }
.kpi { padding: 14px 16px; margin: 0; }
.kpi small { color: var(--muted); font-weight: 600; display: block; }
.kpi b { display: block; font-family: var(--display); font-size: 24px; margin: 2px 0; }
.kpi em { font-style: normal; font-size: 12px; font-weight: 700; }
.up { color: var(--mint-dark); } .down { color: var(--coral-dark); } .opt { color: var(--sun-dark); font-size: 11px; font-weight: 700; }
.ces-chart { display: flex; gap: 6px; align-items: stretch; height: 150px; }
.ces-chart .col { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: stretch; gap: 4px; min-width: 0; }
.ces-chart .stack { display: flex; flex-direction: column; border-radius: 6px 6px 0 0; overflow: hidden; min-height: 0; }
.ces-chart .c { flex: 1; background: var(--violet); }
.ces-chart .o { flex: none; background: repeating-linear-gradient(45deg, var(--sun), var(--sun) 4px, var(--sun-light) 4px, var(--sun-light) 8px); }
.ces-chart span { font-size: 11px; color: var(--muted); text-align: center; border-top: 1px solid var(--line); padding-top: 4px; }
.legend { display: flex; gap: 14px; margin: 8px 0 0; font-size: 12px; color: var(--muted); }
.legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }
.legend i.c { background: var(--violet); } .legend i.o { background: var(--sun); }
.ces td.zero { color: var(--line-2); }
.ces td.tot { font-weight: 700; }
.ces tr.clickable { cursor: pointer; }
.ces tr.open td { background: var(--violet-soft); }
.ces tr.sub td { font-size: 13px; color: var(--muted); }
.ces tr.sub td:first-child { padding-left: 28px; }
.ces tr.sub a { color: inherit; }
.ces td.gap { color: var(--coral-dark); font-weight: 700; }
.ces tfoot td { font-weight: 800; }
</style>
