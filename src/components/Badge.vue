<script setup>
import { computed, ref, watch } from 'vue'
const props = defineProps({ team: { type: Object, required: true }, size: { type: String, default: '' } })
const failed = ref(false)
const crestCode = computed(() => Array.from((props.team.code || props.team.name || '').trim()).slice(0, 4).join('').toLocaleUpperCase('fr'))
watch(() => [props.team.id, props.team.logo], () => { failed.value = false })
</script>
<template>
  <span class="club-badge" :class="size" :style="{ '--club': team.color || '#365d88' }" aria-hidden="true">
    <img v-if="team.logo && !failed" :src="team.logo" :crossorigin="team.logo.startsWith('https://highlightly.net/') ? 'anonymous' : undefined" width="80" height="80" :loading="['large', 'hero-badge', 'hero-backdrop'].includes(size) ? 'eager' : 'lazy'" decoding="async" referrerpolicy="no-referrer" alt="" @error="failed = true" />
    <span v-else class="club-crest"><span class="crest-star">✦</span><b>{{ crestCode }}</b><span class="crest-line"></span></span>
  </span>
</template>
