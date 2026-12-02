<script setup>
import { onMounted, ref, watch } from 'vue'
import { COLORS, FONTS, HIGHLIGHTS, SIZES, toNative, toStored } from '../richText.js'
import Icon from './Icon.vue'

/** Éditeur des blocs de la feuille de route : gras, italique, souligné, surligné, couleur, police, taille, listes. v-model : HTML enregistré. */
const props = defineProps({ modelValue: { type: String, default: '' }, placeholder: String, minHeight: { type: String, default: '120px' }, label: String, disabled: Boolean })
const emit = defineEmits(['update:modelValue'])
const el = ref(null)
const menu = ref(null) // color | highlight | null
let last = null

onMounted(() => { el.value.innerHTML = toNative(props.modelValue); last = props.modelValue })
watch(() => props.modelValue, (v) => { if (v !== last && el.value) { el.value.innerHTML = toNative(v); last = v } })

const sync = () => { last = toStored(el.value); emit('update:modelValue', last) }
function cmd(name, value = null) {
  el.value.focus()
  document.execCommand('styleWithCSS', false, name === 'hiliteColor')
  document.execCommand('defaultParagraphSeparator', false, 'p')
  document.execCommand(name, false, value)
  menu.value = null
  sync()
}
// Collé depuis Word, un e-mail ou une page : le texte seul (la mise en forme se refait avec la barre d'outils)
function paste(e) {
  e.preventDefault()
  document.execCommand('insertText', false, e.clipboardData.getData('text/plain'))
}
const keys = (e) => {
  if (!(e.ctrlKey || e.metaKey)) return
  const k = { b: 'bold', i: 'italic', u: 'underline' }[e.key.toLowerCase()]
  if (k) { e.preventDefault(); cmd(k) }
}
</script>

<template>
  <div class="rich-editor">
    <div v-if="!disabled" class="rich-tools" role="toolbar" :aria-label="`Mise en forme${label ? ' — ' + label : ''}`" @mousedown.prevent>
      <button type="button" title="Gras (Ctrl+B)" aria-label="Gras" @click="cmd('bold')"><b>G</b></button>
      <button type="button" title="Italique (Ctrl+I)" aria-label="Italique" @click="cmd('italic')"><i>I</i></button>
      <button type="button" title="Souligné (Ctrl+U)" aria-label="Souligné" @click="cmd('underline')"><u>S</u></button>
      <span class="sep" />
      <span class="pop">
        <button type="button" title="Surligner" aria-label="Surligner" :aria-expanded="menu === 'highlight'" @click="menu = menu === 'highlight' ? null : 'highlight'"><span class="hl-icon">ab</span>▾</button>
        <span v-if="menu === 'highlight'" class="swatches">
          <button v-for="[k, hex, name] in HIGHLIGHTS" :key="k" type="button" class="swatch" :style="{ background: hex }" :title="name" :aria-label="`Surligner en ${name.toLowerCase()}`" @click="cmd('hiliteColor', hex)" />
          <button type="button" class="swatch none" title="Sans surlignage" aria-label="Sans surlignage" @click="cmd('hiliteColor', 'transparent')">✕</button>
        </span>
      </span>
      <span class="pop">
        <button type="button" title="Couleur du texte" aria-label="Couleur du texte" :aria-expanded="menu === 'color'" @click="menu = menu === 'color' ? null : 'color'"><span class="color-icon">A</span>▾</button>
        <span v-if="menu === 'color'" class="swatches">
          <button v-for="[k, hex, name] in COLORS" :key="k" type="button" class="swatch" :style="{ background: hex }" :title="name" :aria-label="`Texte ${name.toLowerCase()}`" @click="cmd('foreColor', hex)" />
        </span>
      </span>
      <select title="Police" aria-label="Police" @change="cmd('fontName', $event.target.value); $event.target.selectedIndex = 0">
        <option value="" disabled selected>Police</option><option v-for="[k, f, name] in FONTS" :key="f" :value="f" :style="{ fontFamily: f }">{{ name }}</option></select>
      <select title="Taille" aria-label="Taille" style="width:78px !important" @change="cmd('fontSize', $event.target.value); $event.target.selectedIndex = 0">
        <option value="" disabled selected>Taille</option><option v-for="[k, v, name] in SIZES" :key="v" :value="v">{{ name }}</option></select>
      <span class="sep" />
      <button type="button" title="Liste à puces" aria-label="Liste à puces" @click="cmd('insertUnorderedList')">• ≡</button>
      <button type="button" title="Liste numérotée" aria-label="Liste numérotée" @click="cmd('insertOrderedList')">1. ≡</button>
      <span class="sep" />
      <button type="button" title="Effacer la mise en forme de la sélection" aria-label="Effacer la mise en forme" @click="cmd('removeFormat'); cmd('hiliteColor', 'transparent')"><Icon name="close" :size="14" /></button>
    </div>
    <div ref="el" class="rich rich-area" :contenteditable="!disabled" role="textbox" aria-multiline="true" :aria-label="label" :data-placeholder="placeholder"
      :style="{ minHeight }" @input="sync" @paste="paste" @keydown="keys" @focus="menu = null" />
  </div>
</template>

<style scoped>
.rich-editor { border: 1px solid var(--line-2); border-radius: var(--radius-sm); background: #fff; }
.rich-editor:focus-within { border-color: var(--violet); box-shadow: 0 0 0 3px var(--violet-soft); }
.rich-tools { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; padding: 6px; border-bottom: 1px solid var(--line); background: var(--bg); border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
.rich-tools > button, .pop > button { min-width: 32px; height: 30px; padding: 0 7px; border: 1px solid transparent; border-radius: 8px; background: none; font: inherit; font-size: 14px; color: var(--ink); cursor: pointer; }
.rich-tools > button:hover, .pop > button:hover { background: #fff; border-color: var(--line-2); }
.rich-editor .rich-tools select { width: 92px !important; flex: none; min-height: 30px; height: 30px; padding: 0 6px; font-size: 13px; }
.sep { width: 1px; height: 20px; background: var(--line-2); margin: 0 3px; }
.pop { position: relative; }
.swatches { position: absolute; z-index: 5; top: 34px; left: 0; display: flex; gap: 6px; padding: 8px; background: #fff; border: 1px solid var(--line-2); border-radius: 10px; box-shadow: 0 6px 20px rgb(0 0 0 / .12); }
.swatch { width: 24px; height: 24px; border-radius: 6px; border: 1px solid rgb(0 0 0 / .15); cursor: pointer; padding: 0; }
.swatch.none { background: #fff; font-size: 12px; color: var(--muted); }
.hl-icon { background: #ffe98a; padding: 0 3px; border-radius: 3px; font-weight: 700; }
.color-icon { color: #c8102e; font-weight: 800; text-decoration: underline 3px; }
.rich-area { padding: 10px 12px; outline: none; overflow-wrap: anywhere; }
.rich-area:empty::before { content: attr(data-placeholder); color: var(--muted); }
</style>
