<script setup>
import { inject, reactive, ref, watch } from 'vue'
import { post, put, del, toast } from '../../api.js'
import { fdate } from '../../format.js'
import Icon from '../../components/Icon.vue'
import ListSelect from '../../components/ListSelect.vue'
import SchedulePdfDialog from '../../components/SchedulePdfDialog.vue'
import RichEditor from '../../components/RichEditor.vue'

const { ev, apply, allowed } = inject('event')
const slots = reactive({})
const sections = reactive({})
const newSlot = ref({})
const newSection = ref({})
const editing = ref(null)
const importing = ref(false)
const TITLES = ['ATELIERS', 'REPAS', 'TRANSFERTS', 'ACCÈS AU THÉÂTRE', 'WIFI', 'CONTACTS SUR PLACE']
watch(ev, (e) => {
  for (const s of e.schedule) slots[s.id] = { ...s }
  for (const s of e.sections) sections[s.id] = { ...s }
  newSlot.value = { day: newSlot.value.day || e.firstDate, time: '', label: '', detail: '' }
  newSection.value = { title: '', html: '', position: (e.sections.length + 1) * 10 }
}, { immediate: true })

const url = (kind, id = '') => `/events/${ev.value.id}/items/${kind}${id ? '/' + id : ''}`
const saved = async (p, msg = 'Feuille de route mise à jour') => { if (await apply(p)) { toast(msg); return true } }
async function saveSection(s) { if (await saved(put(url('section', s.id), sections[s.id]))) editing.value = null }
</script>

<template>
  <div class="two-cols">
    <fieldset class="main-col" :disabled="!allowed('events.edit')" style="border:0;padding:0;margin:0;min-width:0">
      <section class="card">
        <div class="card-head" style="margin-bottom:12px"><h2>Planning sur place</h2>
          <button v-if="allowed('events.edit')" type="button" class="btn btn-sm" @click="importing = true"><Icon name="upload" :size="16" />Importer une fiche technique (PDF)</button></div>
        <SchedulePdfDialog :open="importing" :ev="ev" :apply="apply" @close="importing = false" />
        <form v-for="s in ev.schedule" :key="s.id" class="actions" style="margin-bottom:8px" @submit.prevent="saved(put(url('schedule', s.id), slots[s.id]))">
          <label class="field" style="flex:1 1 140px">Jour<input v-model="slots[s.id].day" type="date" required></label>
          <label class="field" style="flex:1 1 100px">Heure<input v-model="slots[s.id].time"></label>
          <label class="field" style="flex:2 1 180px">Intitulé<ListSelect v-model="slots[s.id].label" kind="schedule" required empty="— choisir —" /></label>
          <label class="field" style="flex:2 1 180px">Précision<input v-model="slots[s.id].detail" placeholder="#1 scolaire, lieu…"></label>
          <span class="actions" style="align-self:flex-end"><button class="btn btn-sm">OK</button>
            <button type="button" class="btn btn-sm btn-icon btn-danger" :aria-label="`Supprimer ${s.label}`" @click="saved(del(url('schedule', s.id)))"><Icon name="trash" :size="16" /></button></span>
        </form>
        <form class="actions" @submit.prevent="saved(post(url('schedule'), newSlot))">
          <label class="field" style="flex:1 1 140px">Jour<input v-model="newSlot.day" type="date" required></label>
          <label class="field" style="flex:1 1 100px">Heure<input v-model="newSlot.time" placeholder="10h–13h"></label>
          <label class="field" style="flex:2 1 180px">Intitulé<ListSelect v-model="newSlot.label" kind="schedule" required empty="— choisir —" /></label>
          <label class="field" style="flex:2 1 180px">Précision<input v-model="newSlot.detail" placeholder="#1 scolaire, lieu…"></label>
          <button class="btn btn-sm" style="align-self:flex-end"><Icon name="plus" :size="16" />Ajouter</button>
        </form>
      </section>

      <section class="card">
        <h2 style="margin-bottom:4px">Infos pratiques</h2>
        <p class="muted small" style="margin:0 0 12px">Ateliers, repas, transferts, accès, wifi… dans l'ordre de leur position.</p>
        <article v-for="s in ev.sections" :key="s.id" style="border-top:1px solid var(--line);padding:12px 0">
          <form v-if="editing === s.id" style="display:flex;flex-direction:column;gap:10px" @submit.prevent="saveSection(s)">
            <div class="form-grid"><label class="field">Titre<input v-model="sections[s.id].title" required></label><label class="field">Position<input v-model="sections[s.id].position" type="number"></label></div>
            <div class="field">Contenu<RichEditor v-model="sections[s.id].html" :label="`Contenu de ${s.title}`" min-height="140px" /></div>
            <div class="actions"><button class="btn btn-primary">Enregistrer</button><button type="button" class="btn btn-ghost" @click="editing = null">Annuler</button>
              <button type="button" class="btn btn-danger" style="margin-left:auto" @click="saved(del(url('section', s.id)))">Supprimer</button></div>
          </form>
          <template v-else>
            <div class="card-head" style="margin-bottom:2px"><h3>{{ s.title }}</h3>
              <button class="btn btn-sm btn-icon" :aria-label="`Modifier ${s.title}`" @click="editing = s.id"><Icon name="edit" :size="16" /></button></div>
            <!-- HTML filtré par le serveur (RichText) : balises et classes de mise en forme seulement -->
            <div class="small rich" v-html="s.html" />
          </template>
        </article>
        <form style="border-top:1px solid var(--line);padding-top:12px;display:flex;flex-direction:column;gap:10px" @submit.prevent="saved(post(url('section'), newSection))">
          <datalist id="sec-titles"><option v-for="t in TITLES" :key="t" :value="t" /></datalist>
          <div class="form-grid"><label class="field">Nouveau bloc<input v-model="newSection.title" list="sec-titles" required></label><label class="field">Position<input v-model="newSection.position" type="number"></label></div>
          <div class="field">Contenu<RichEditor :key="ev.sections.length" v-model="newSection.html" :disabled="!allowed('events.edit')" label="Contenu du nouveau bloc" placeholder="Horaires, adresse, code wifi…" min-height="90px" /></div>
          <button class="btn" style="align-self:flex-start"><Icon name="plus" :size="16" />Ajouter le bloc</button>
        </form>
      </section>
    </fieldset>

    <aside class="side-col">
      <section class="card dark">
        <span class="eyebrow" style="color:var(--sun)">Feuille de route</span>
        <h2 style="color:#fff;margin:6px 0 8px">{{ ev.share.token && !ev.share.active ? 'Lien de partage expiré' : ev.share.sharedAt ? `Partagée le ${fdate(ev.share.sharedAt.slice(0, 10), true)}` : 'Prête à partager ?' }}</h2>
        <p class="small" style="color:var(--muted-on-dark);margin:0 0 14px">Voyages aller, hébergement, planning, infos pratiques, puis voyages retour et coordonnées de l'équipe — avec les boutons « Billet ».<template v-if="ev.share.active"> Lien valable jusqu'au {{ fdate(ev.share.expiresOn, true) }}.</template></p>
        <div class="actions">
          <RouterLink class="btn btn-sun" :to="`/events/${ev.id}/print/roadmap`" target="_blank"><Icon name="file" :size="16" />Voir le PDF</RouterLink>
          <a class="btn" :href="`/api/events/${ev.id}/pdf/roadmap?download=1`"><Icon name="download" :size="16" />Télécharger</a>
        </div>
      </section>
      <section class="card">
        <h3 style="margin-bottom:8px">Autres documents</h3>
        <div style="display:flex;flex-direction:column;gap:6px">
          <RouterLink v-for="[doc, label] in [['transfers', 'Arrivées et départs', 'company.view'], ['contacts', 'Coordonnées de l\'équipe', 'people.view'], ['rooming', 'Rooming-list', 'company.view'], ['perdiem', 'Défraiements', 'finance.view'], ['travelcost', 'Suivi des frais de voyage', 'finance.view'], ['quote', 'Devis', 'finance.view']].filter((d) => allowed(d[2]))"
            :key="doc" :to="`/events/${ev.id}/print/${doc}`" target="_blank">{{ label }} (PDF)</RouterLink>
        </div>
      </section>
    </aside>
  </div>
</template>
