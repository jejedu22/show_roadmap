<script setup>
import { computed, ref } from 'vue'
import { del, post, put, showError, toast } from '../api.js'
import { book, key, loadBook, setBook } from '../lodgingBook.js'
import Icon from './Icon.vue'

/** Carnet d'hébergements (Administration → Listes) : proposé dans l'équipe de chaque date, copié dans la date au choix. */
const blank = () => ({ name: '', city: '', address: '', phone: '', website: '', details: '' })
const fresh = ref(blank())
const editing = ref(null)
const form = ref(blank())
const query = ref('')
const busy = ref(false)
loadBook(true).catch(showError)

const shown = computed(() => {
  const q = key(query.value)
  return book.entries.filter((b) => !q || key(`${b.name} ${b.city} ${b.address}`).includes(q))
})
async function run(promise, msg) {
  busy.value = true
  try { setBook(await promise); toast(msg); return true } catch (e) { showError(e); return false } finally { busy.value = false }
}
async function add() { if (await run(post('/admin/lodging-book', fresh.value), `${fresh.value.name} ajouté au carnet`)) fresh.value = blank() }
const edit = (b) => { editing.value = b.id; form.value = { ...b } }
async function save() { if (await run(put(`/admin/lodging-book/${editing.value}`, form.value), 'Hébergement du carnet enregistré')) editing.value = null }
const remove = (b) => confirm(`Retirer ${b.name} du carnet ? Les dates qui l'utilisent gardent leur copie.`) && run(del(`/admin/lodging-book/${b.id}`), `${b.name} retiré du carnet`)
</script>

<template>
  <section class="card book">
    <div class="card-head" style="margin-bottom:4px">
      <h2>Carnet d'hébergements <span class="muted small">({{ book.entries.length }})</span></h2>
      <label v-if="book.entries.length > 8" class="field" style="flex:0 1 240px"><span class="sr-only">Rechercher</span><input v-model="query" type="search" placeholder="Rechercher…"></label>
    </div>
    <p class="muted small" style="margin:0 0 12px">Proposés pour l'hébergement de chaque personne (onglet Équipe), ceux de la ville de la date en premier ; choisi pour une date, l'hébergement y est copié avec ses coordonnées.
      Modifier le carnet ne change pas les dates qui l'utilisent déjà. On peut aussi y ajouter un hébergement depuis l'onglet Séjour d'une date.</p>

    <div v-if="book.entries.length" class="table-wrap">
      <table class="table small">
        <thead><tr><th>Nom</th><th>Ville</th><th>Adresse</th><th>Téléphone</th><th></th></tr></thead>
        <tbody>
          <template v-for="b in shown" :key="b.id">
            <tr v-if="editing === b.id"><td colspan="5">
              <form class="form-grid" @submit.prevent="save">
                <label class="field">Nom<input v-model="form.name" required maxlength="255"></label>
                <label class="field">Ville<input v-model="form.city" maxlength="120"></label>
                <label class="field">Adresse<input v-model="form.address" maxlength="255"></label>
                <label class="field">Téléphone<input v-model="form.phone" type="tel" maxlength="60"></label>
                <label class="field">Site web<input v-model="form.website" type="url" placeholder="https://…"></label>
                <label class="field wide">Infos pratiques<textarea v-model="form.details" rows="2" placeholder="Horaires, code d'accès, distances…" /></label>
                <div class="actions wide"><button class="btn btn-primary" :disabled="busy">Enregistrer</button><button type="button" class="btn btn-ghost" @click="editing = null">Annuler</button></div>
              </form>
            </td></tr>
            <tr v-else>
              <td><b>{{ b.name }}</b><a v-if="b.website" :href="b.website" target="_blank" rel="noopener noreferrer" class="muted" style="margin-left:6px">↗</a>
                <span v-if="b.details" class="muted" style="display:block;white-space:pre-wrap">{{ b.details }}</span></td>
              <td>{{ b.city }}</td><td>{{ b.address }}</td><td style="white-space:nowrap">{{ b.phone }}</td>
              <td class="r" style="white-space:nowrap">
                <button type="button" class="btn btn-sm btn-icon" :aria-label="`Modifier ${b.name}`" @click="edit(b)"><Icon name="edit" :size="16" /></button>
                <button type="button" class="btn btn-sm btn-icon btn-danger" :aria-label="`Retirer ${b.name}`" @click="remove(b)"><Icon name="trash" :size="16" /></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <p v-else class="muted small">Le carnet est vide.</p>

    <form class="form-grid" style="margin-top:14px;border-top:1px solid var(--line);padding-top:14px" @submit.prevent="add">
      <label class="field">Nouvel hébergement<input v-model="fresh.name" required maxlength="255" placeholder="Hôtel, appartement du théâtre…"></label>
      <label class="field">Ville<input v-model="fresh.city" maxlength="120"></label>
      <label class="field">Adresse<input v-model="fresh.address" maxlength="255"></label>
      <label class="field">Téléphone<input v-model="fresh.phone" type="tel" maxlength="60"></label>
      <label class="field">Site web<input v-model="fresh.website" type="url" placeholder="https://…"></label>
      <label class="field">Infos pratiques<input v-model="fresh.details"></label>
      <div class="actions wide"><button class="btn" :disabled="busy"><Icon name="plus" :size="16" />Ajouter au carnet</button></div>
    </form>
  </section>
</template>

<style scoped>
.book { margin-top: 16px; }
</style>
