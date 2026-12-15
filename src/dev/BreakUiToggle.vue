<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { state, load } from '../state.js'
import { news, loadNews } from '../news.js'
import { buildBreakUiData } from './breakUiFixture.js'

const PRESETS = [
  { id: 'normal', label: 'Demo data' },
  { id: 'worst', label: 'Worst case' },
  { id: 'empty', label: 'Empty' },
  { id: 'one', label: 'One' },
]

const emit = defineEmits(['remount'])
const active = ref('normal')
let originalFetch = null
let currentFixture = null
let targetPreset = 'normal'
let appliedPreset = 'normal'
let transitionPromise = null
let savedSelectedTeam = null

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function installFetchStub() {
  if (originalFetch || typeof window === 'undefined') return
  originalFetch = window.fetch.bind(window)
  window.fetch = async (input, init) => {
    const rawUrl = typeof input === 'string' ? input : input?.url || ''
    const url = new URL(rawUrl, window.location.origin)
    const path = url.pathname

    if (currentFixture && path.startsWith('/api/')) {
      const f = currentFixture
      if (path === '/api/bootstrap' || path === '/api/status') {
        return jsonResponse({
          mode: f.mode,
          source: f.source,
          season: f.season,
          refreshMode: 'auto',
          fixtures: { matches: f.matches, fetchedAt: f.fetchedAt, stale: false },
          overview: { teams: f.teams, standings: f.standings, fetchedAt: f.fetchedAt, stale: false },
        })
      }
      if (path === '/api/matches') {
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, matches: f.matches, fetchedAt: f.fetchedAt, stale: false })
      }
      if (path === '/api/overview') {
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, teams: f.teams, standings: f.standings, fetchedAt: f.fetchedAt, stale: false })
      }
      if (path === '/api/news') {
        return jsonResponse({ articles: f.news, fetchedAt: Math.floor(f.fetchedAt / 1000), stale: false })
      }
      if (path === '/api/players/scorers') {
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, players: f.scorers, fetchedAt: f.fetchedAt, stale: false })
      }
      if (path === '/api/players/assists') {
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, players: f.assists, fetchedAt: f.fetchedAt, stale: false })
      }
      const matchDetail = path.match(/^\/api\/matches\/(\d+)$/)
      if (matchDetail) {
        const detail = f.matchDetails[matchDetail[1]]
        if (!detail) return jsonResponse({ error: 'Match introuvable.' }, 404)
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, ...detail, fetchedAt: f.fetchedAt, stale: false })
      }
      const clubDetail = path.match(/^\/api\/clubs\/(\d+)$/)
      if (clubDetail) {
        const club = f.clubDetails[clubDetail[1]]
        if (!club) return jsonResponse({ error: 'Club introuvable.' }, 404)
        return jsonResponse({ mode: f.mode, source: f.source, season: f.season, ...club })
      }
    }
    return originalFetch(input, init)
  }
}

function uninstallFetchStub() {
  if (originalFetch && typeof window !== 'undefined') {
    window.fetch = originalFetch
    originalFetch = null
  }
}

async function applyPreset(presetId) {
  while (state.refreshing) await load()
  while (news.loading) await loadNews()
  if (presetId !== targetPreset) return

  appliedPreset = null
  if (presetId === 'normal') {
    currentFixture = null
    uninstallFetchStub()
    if (savedSelectedTeam !== null) {
      state.matchFilters.selectedTeam = savedSelectedTeam
      savedSelectedTeam = null
    }
  } else {
    if (savedSelectedTeam === null) savedSelectedTeam = state.matchFilters.selectedTeam
    currentFixture = buildBreakUiData(presetId)
    installFetchStub()
    state.matchFilters.selectedTeam = ''
  }

  await Promise.all([load(), loadNews({ force: true })])
  if (presetId !== targetPreset) return
  appliedPreset = presetId
  emit('remount')
}

function selectPreset(presetId, { syncUrl = true } = {}) {
  active.value = presetId
  targetPreset = presetId
  if (syncUrl && typeof window !== 'undefined') {
    const url = new URL(window.location.href)
    if (presetId === 'normal') url.searchParams.delete('breakui')
    else url.searchParams.set('breakui', presetId)
    window.history.replaceState(window.history.state, '', url.toString())
  }

  if (transitionPromise) return transitionPromise
  transitionPromise = (async () => {
    try {
      while (appliedPreset !== targetPreset) {
        await applyPreset(targetPreset)
      }
    } finally {
      transitionPromise = null
    }
  })()
  return transitionPromise
}

onMounted(() => {
  if (typeof window === 'undefined') return
  const param = new URLSearchParams(window.location.search).get('breakui')
  if (['worst', 'empty', 'one'].includes(param)) {
    selectPreset(param, { syncUrl: false })
  }
})

onUnmounted(() => {
  currentFixture = null
  uninstallFetchStub()
})
</script>

<template>
  <div class="breakui-bar" role="region" aria-label="Jeu de données UI de test">
    <div class="breakui-segmented" role="group" aria-label="Mode de données">
      <button
        v-for="item in PRESETS"
        :key="item.id"
        type="button"
        class="breakui-btn"
        :class="{ 'is-active': active === item.id }"
        :aria-pressed="active === item.id"
        @click="selectPreset(item.id)"
      >
        {{ item.label }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.breakui-bar {
  position: fixed;
  bottom: 14px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 9999;
  font-family: system-ui, -apple-system, sans-serif;
}
.breakui-segmented {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  border-radius: 999px;
  background: rgba(229, 231, 235, 0.94);
  border: 1px solid rgba(17, 24, 39, 0.16);
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
}
.breakui-btn {
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #374151;
  font: 600 12px/1 system-ui, -apple-system, sans-serif;
  padding: 6px 12px;
  min-height: 28px;
  cursor: pointer;
  white-space: nowrap;
}
.breakui-btn.is-active {
  background: #ffffff;
  color: #111827;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.16);
}
</style>
