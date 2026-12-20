<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, state, isLive, isUpcoming, statusLabel, day, time } from '../state'
import { resolveMatchId, matchPath, clubPath, clubAccent } from '../slugs.js'
import { setHeadMeta } from '../head.js'
import { shareLink } from '../share.js'
import { useSlidingIndicator } from '../useMotionEffects.js'
import Badge from '../components/Badge.vue'
import Icon from '../components/Icon.vue'
import DataFreshness from '../components/DataFreshness.vue'
import MatchPreview from '../components/MatchPreview.vue'
import MatchLineups from '../components/MatchLineups.vue'
import '../styles/share.css'
import '../styles/match.css'

const route = useRoute()
const router = useRouter()

const detail = ref(null)
const loading = ref(false)
const error = ref('')
const tab = ref('events')
const detailTabsRef = ref(null)
const shareStatus = ref('idle')
let tabInitialized = false
let shareTimer = null
let shareToken = 0

const shareConfirmed = computed(() => shareStatus.value === 'shared' || shareStatus.value === 'copied')
const shareLabel = computed(() => {
  if (shareStatus.value === 'shared') return 'Partagé'
  if (shareStatus.value === 'copied') return 'Lien copié'
  if (shareStatus.value === 'unsupported') return 'Partage indisponible'
  return 'Partager'
})
const shareLiveMessage = computed(() => {
  if (shareStatus.value === 'shared') return 'Lien du match partagé.'
  if (shareStatus.value === 'copied') return 'Lien du match copié.'
  if (shareStatus.value === 'unsupported') return 'Le partage n’est pas disponible sur cet appareil.'
  return ''
})

function resetShareFeedback() {
  shareToken++
  if (shareTimer) {
    clearTimeout(shareTimer)
    shareTimer = null
  }
  shareStatus.value = 'idle'
}

async function onShareMatch() {
  const fixture = detail.value?.fixture
  if (!fixture || typeof window === 'undefined') return
  const token = ++shareToken
  const hasScore = Number.isInteger(fixture.homeGoals) && Number.isInteger(fixture.awayGoals)
  const scorePart = hasScore ? ` (${fixture.homeGoals}–${fixture.awayGoals})` : ''
  const result = await shareLink({
    title: `${fixture.home.name} – ${fixture.away.name}${scorePart} · Ligue 1 Live`,
    text: `Suivre ${fixture.home.name} – ${fixture.away.name} en Ligue 1 (Journée ${fixture.round || '—'}).`,
    url: `${window.location.origin}${matchPath(fixture)}`,
  })
  if (token !== shareToken || result.status === 'cancelled') return
  if (shareTimer) {
    clearTimeout(shareTimer)
    shareTimer = null
  }
  shareStatus.value = result.status
  shareTimer = setTimeout(() => {
    if (token !== shareToken) return
    shareStatus.value = 'idle'
    shareTimer = null
  }, 2500)
}

const matchId = computed(() => resolveMatchId(route.params.slug))
const isNotFound = computed(() => !loading.value && (!matchId.value || (Boolean(error.value) && !detail.value)))

const matchThemeStyle = computed(() => {
  const fixture = detail.value?.fixture
  if (!fixture) return {}
  return {
    '--match-home': clubAccent(fixture.home, '#0047ff'),
    '--match-away': clubAccent(fixture.away, '#0ea5e9'),
  }
})

const detailTabs = ['events', 'stats', 'lineups', 'h2h']
function onDetailTabKeydown(event) {
  const index = detailTabs.indexOf(tab.value)
  if (index < 0) return
  let nextIndex = null
  if (event.key === 'ArrowRight') nextIndex = (index + 1) % detailTabs.length
  else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + detailTabs.length) % detailTabs.length
  else if (event.key === 'Home') nextIndex = 0
  else if (event.key === 'End') nextIndex = detailTabs.length - 1
  if (nextIndex === null) return
  event.preventDefault()
  tab.value = detailTabs[nextIndex]
  nextTick(() => detailTabsRef.value?.querySelector(`[data-tab="${tab.value}"]`)?.focus())
}

useSlidingIndicator(detailTabsRef, 'button.active', () => [detailTabsRef.value, tab.value, detail.value?.fixture?.id])

let version = 0
async function loadDetail({ manual = false } = {}) {
  const requestVersion = ++version
  if (!matchId.value) {
    detail.value = null
    error.value = ''
    loading.value = false
    return
  }
  loading.value = !detail.value
  error.value = ''
  try {
    const data = await api(`/api/matches/${matchId.value}`, { manual })
    if (requestVersion === version) detail.value = data
  } catch (e) {
    if (requestVersion === version) error.value = e.message
  } finally {
    if (requestVersion === version) loading.value = false
  }
}

watch(matchId, () => {
  detail.value = null
  tab.value = 'events'
  tabInitialized = false
  resetShareFeedback()
  loadDetail()
}, { immediate: true })

watch(() => state.refreshSerial, () => {
  if (matchId.value) loadDetail()
})

watch([detail, isNotFound, () => route.params.slug, () => route.fullPath], ([currentDetail, notFound]) => {
  const origin = typeof window !== 'undefined' ? window.location.origin : ''
  const fixture = currentDetail?.fixture
  if (fixture) {
    const canonical = matchPath(fixture)
    if (canonical && route.path !== canonical) {
      router.replace({ path: canonical, query: route.query, hash: route.hash })
    }
    setHeadMeta({
      title: `${fixture.home.name} – ${fixture.away.name} · Ligue 1 Live`,
      robots: 'index, follow',
      canonical: origin && canonical ? `${origin}${canonical}` : undefined,
    })
  } else if (notFound) {
    setHeadMeta({
      title: 'Match introuvable · Ligue 1 Live',
      robots: 'noindex, follow',
      canonical: null,
      clearJsonLd: true,
    })
  }
}, { immediate: true, flush: 'post' })

watch(() => detail.value?.fixture, (fixture) => {
  if (fixture && !tabInitialized) {
    tab.value = ['NS', 'TBD', 'PST'].includes(fixture.status) ? 'h2h' : 'events'
    tabInitialized = true
  }
  if (typeof document === 'undefined') return
  const rootStyle = document.documentElement.style
  if (!fixture) {
    rootStyle.removeProperty('--scene-home')
    rootStyle.removeProperty('--scene-away')
    return
  }
  rootStyle.setProperty('--scene-home', clubAccent(fixture.home, '#0047ff'))
  rootStyle.setProperty('--scene-away', clubAccent(fixture.away, '#0ea5e9'))
}, { immediate: true })

onUnmounted(() => {
  version++
  resetShareFeedback()
  if (typeof document !== 'undefined') {
    document.documentElement.style.removeProperty('--scene-home')
    document.documentElement.style.removeProperty('--scene-away')
  }
})

function percent(value, other) {
  const a = parseFloat(value) || 0
  const b = parseFloat(other) || 0
  return a + b ? (a / (a + b)) * 100 : 50
}

function hasStatValue(value, other) {
  return (parseFloat(value) || 0) + (parseFloat(other) || 0) > 0
}

function eventLabel(e) {
  if (e.type === 'Goal') return e.detail === 'Own Goal' ? 'But contre son camp' : e.detail === 'Missed Penalty' ? 'Penalty manqué' : 'But'
  if (e.type === 'Card') return e.detail === 'Red Card' ? 'Carton rouge' : 'Carton jaune'
  if (e.type === 'subst') return 'Remplacement'
  return e.detail || e.type
}
</script>

<template>
  <RouterLink to="/" class="back-link"><Icon name="back" :size="16" />Toutes les rencontres</RouterLink>

  <div v-if="loading && !detail" class="loading-state panel" role="status">
    <span class="loader"></span>
    <h1>Chargement du match…</h1>
    <p>Récupération du score, de la chronologie et des statistiques.</p>
  </div>

  <section v-else-if="!matchId || (error && !detail)" class="panel match-not-found" aria-labelledby="match-not-found-title">
    <div class="match-not-found-icon" aria-hidden="true"><Icon name="matches" :size="32" /></div>
    <h1 id="match-not-found-title">Match introuvable<span class="heading-dot">.</span></h1>
    <p>{{ error || 'Cette rencontre est introuvable ou ne figure pas dans la saison en cours.' }}</p>
    <div class="match-not-found-actions">
      <RouterLink to="/" class="button primary"><Icon name="back" :size="16" />Toutes les rencontres</RouterLink>
      <button v-if="matchId && error" type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="loadDetail({ manual: true })">Réessayer</button>
    </div>
  </section>

  <div v-else-if="detail" class="match-stage" :style="matchThemeStyle">
    <div v-if="error" class="alert warning" role="alert">
      <div>
        <strong>Actualisation impossible · dernières données conservées.</strong>
        <p>{{ error }}</p>
      </div>
      <button type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="loadDetail({ manual: true })">Réessayer</button>
    </div>

    <DataFreshness v-if="state.mode === 'api'" :fetched-at="detail.fetchedAt" :stale="detail.stale || !!error" label="Détails du match" />
    <button v-if="detail.stale && !error && state.refreshMode === 'manual'" type="button" class="button" :disabled="loading" @click="loadDetail({ manual: true })">Actualiser les détails</button>

    <section class="match-scoreboard" :class="{ 'is-live': isLive(detail.fixture) }" aria-labelledby="match-clash-title">
      <div class="scoreboard-backdrop" aria-hidden="true">
        <span class="scoreboard-ambient scoreboard-ambient-home"></span>
        <span class="scoreboard-ambient scoreboard-ambient-away"></span>
        <span class="scoreboard-beam scoreboard-beam-home"></span>
        <span class="scoreboard-beam scoreboard-beam-away"></span>
        <div class="scoreboard-pitch-stage">
          <div class="scoreboard-pitch-3d">
            <svg class="hero-pitch-svg" viewBox="0 0 800 420" fill="none">
              <rect x="24" y="20" width="752" height="380" rx="12" stroke="currentColor" stroke-width="1.6" />
              <line x1="400" y1="20" x2="400" y2="400" stroke="currentColor" stroke-width="1.6" />
              <circle cx="400" cy="210" r="78" stroke="currentColor" stroke-width="1.6" />
              <circle cx="400" cy="210" r="4" fill="currentColor" />
              <rect x="24" y="106" width="114" height="208" stroke="currentColor" stroke-width="1.4" />
              <rect x="662" y="106" width="114" height="208" stroke="currentColor" stroke-width="1.4" />
              <line x1="24" y1="115" x2="776" y2="115" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
              <line x1="24" y1="210" x2="776" y2="210" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
              <line x1="24" y1="305" x2="776" y2="305" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
              <line x1="212" y1="20" x2="212" y2="400" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
              <line x1="588" y1="20" x2="588" y2="400" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
            </svg>
          </div>
        </div>
        <span class="scoreboard-divider"></span>
      </div>

      <div class="scoreboard-content">
        <div class="scoreboard-meta">
          <span class="editorial-kicker">LIGUE 1 · JOURNÉE {{ detail.fixture.round || '—' }}</span>
          <span class="scoreboard-date">{{ day(detail.fixture.date, { weekday: 'long', year: 'numeric' }) }} · {{ time(detail.fixture.date) }}</span>
        </div>

        <h1 id="match-clash-title" class="scoreboard-clash-title">
          {{ detail.fixture.home.name }} <span class="scoreboard-clash-dash" aria-hidden="true">—</span> {{ detail.fixture.away.name }}
        </h1>

        <div class="scoreboard-teams">
          <RouterLink :to="clubPath(detail.fixture.home)" class="scoreboard-team scoreboard-team-home">
            <span class="scoreboard-medallion is-home">
              <span class="scoreboard-medallion-sheen" aria-hidden="true"></span>
              <Badge :team="detail.fixture.home" size="hero-badge" />
            </span>
            <span class="scoreboard-team-name">{{ detail.fixture.home.name }}</span>
          </RouterLink>

          <div class="big-score">
            <span class="match-status scoreboard-status" :class="{ live: isLive(detail.fixture) }">
              <span v-if="isLive(detail.fixture)" class="live-dot" aria-hidden="true"></span>
              {{ statusLabel(detail.fixture) }}
            </span>
            <strong class="scoreboard-plaque" :class="{ live: isLive(detail.fixture) }">
              {{ detail.fixture.homeGoals ?? '–' }}<span>:</span>{{ detail.fixture.awayGoals ?? '–' }}
            </strong>
            <span v-if="state.mode === 'demo' || isLive(detail.fixture)" class="scoreboard-subnote">
              {{ state.mode === 'demo' ? 'SCÉNARIO FICTIF' : 'MATCH EN COURS' }}
            </span>
          </div>

          <RouterLink :to="clubPath(detail.fixture.away)" class="scoreboard-team scoreboard-team-away">
            <span class="scoreboard-medallion is-away">
              <span class="scoreboard-medallion-sheen" aria-hidden="true"></span>
              <Badge :team="detail.fixture.away" size="hero-badge" />
            </span>
            <span class="scoreboard-team-name">{{ detail.fixture.away.name }}</span>
          </RouterLink>
        </div>

        <div class="scoreboard-footer">
          <p class="scoreboard-venue">
            <Icon name="pin" :size="15" />
            <span :title="detail.fixture.venueSource === 'club' ? 'Stade du club recevant ; lieu de la rencontre non confirmé' : undefined">
              {{ detail.fixture.venue || 'Stade non renseigné' }}
            </span>
          </p>
          <button
            type="button"
            class="share-button"
            :class="{ 'is-confirmed': shareConfirmed, 'is-unsupported': shareStatus === 'unsupported' }"
            :aria-label="`Partager la rencontre ${detail.fixture.home.name} – ${detail.fixture.away.name}`"
            @click="onShareMatch"
          >
            <Icon :name="shareConfirmed ? 'check' : 'share'" :size="15" />
            <span>{{ shareLabel }}</span>
          </button>
          <span class="sr-only" aria-live="polite">{{ shareLiveMessage }}</span>
        </div>
      </div>
    </section>

    <section class="panel match-detail">
      <div class="detail-tabs-wrap">
        <div ref="detailTabsRef" class="detail-tabs" role="tablist" aria-label="Informations du match">
          <span class="sliding-pill detail-tabs-pill" aria-hidden="true"></span>
          <button
            id="match-tab-events"
            type="button"
            role="tab"
            data-tab="events"
            :class="{ active: tab === 'events' }"
            :aria-selected="tab === 'events'"
            aria-controls="match-panel-events"
            :tabindex="tab === 'events' ? 0 : -1"
            @click="tab = 'events'"
            @keydown="onDetailTabKeydown"
          >
            Fil du match
          </button>
          <button
            id="match-tab-stats"
            type="button"
            role="tab"
            data-tab="stats"
            :class="{ active: tab === 'stats' }"
            :aria-selected="tab === 'stats'"
            aria-controls="match-panel-stats"
            :tabindex="tab === 'stats' ? 0 : -1"
            @click="tab = 'stats'"
            @keydown="onDetailTabKeydown"
          >
            Statistiques
          </button>
          <button
            id="match-tab-lineups"
            type="button"
            role="tab"
            data-tab="lineups"
            :class="{ active: tab === 'lineups' }"
            :aria-selected="tab === 'lineups'"
            aria-controls="match-panel-lineups"
            :tabindex="tab === 'lineups' ? 0 : -1"
            @click="tab = 'lineups'"
            @keydown="onDetailTabKeydown"
          >
            Compositions
          </button>
          <button
            id="match-tab-h2h"
            type="button"
            role="tab"
            data-tab="h2h"
            :class="{ active: tab === 'h2h' }"
            :aria-selected="tab === 'h2h'"
            aria-controls="match-panel-h2h"
            :tabindex="tab === 'h2h' ? 0 : -1"
            @click="tab = 'h2h'"
            @keydown="onDetailTabKeydown"
          >
            Face-à-face
          </button>
        </div>
      </div>

      <div v-show="tab === 'events'" :hidden="tab !== 'events'" id="match-panel-events" class="event-list" role="tabpanel" aria-labelledby="match-tab-events" tabindex="0">
        <div
          v-for="(event, index) in detail.events"
          :key="index"
          class="event"
          :class="event.teamId === detail.fixture.home.id ? 'is-home' : 'is-away'"
        >
          <span class="event-minute">{{ event.minute ?? '—' }}{{ event.extra ? `+${event.extra}` : '' }}′</span>
          <span
            class="event-symbol"
            :class="{
              'is-goal': event.type === 'Goal',
              card: event.type === 'Card',
              red: event.detail === 'Red Card',
              'is-subst': event.type === 'subst',
            }"
          >
            <Icon v-if="event.type === 'Goal'" name="ball" :size="18" />
            <span v-else-if="event.type === 'Card'" class="card-shape"></span>
            <Icon v-else name="refresh" :size="16" />
          </span>
          <div class="event-body">
            <strong>{{ event.player }}</strong>
            <p>{{ eventLabel(event) }} · {{ event.teamId === detail.fixture.home.id ? detail.fixture.home.name : detail.fixture.away.name }}</p>
          </div>
        </div>
        <div v-if="!detail.events.length" class="empty">
          <Icon name="clock" :size="32" />
          <h3>{{ isUpcoming(detail.fixture) ? 'Le match n’a pas encore commencé' : 'Aucun événement disponible' }}</h3>
          <p>{{ isUpcoming(detail.fixture) ? 'Les événements apparaîtront ici lorsqu’ils seront transmis par le fournisseur.' : 'Les événements ne sont pas encore transmis ou ne sont pas inclus dans les données disponibles.' }}</p>
        </div>
      </div>

      <div v-show="tab === 'stats'" :hidden="tab !== 'stats'" id="match-panel-stats" class="statistics" role="tabpanel" aria-labelledby="match-tab-stats" tabindex="0">
        <div v-if="detail.stats.length" class="stats-legend" aria-hidden="true">
          <span class="stats-legend-side is-home"><i class="stats-legend-dot"></i>{{ detail.fixture.home.name }}</span>
          <span class="stats-legend-side is-away">{{ detail.fixture.away.name }}<i class="stats-legend-dot"></i></span>
        </div>
        <div v-for="stat in detail.stats" :key="stat.label" class="stat-row">
          <div class="stat-row-head">
            <b class="stat-val-home">{{ stat.home ?? '—' }}</b>
            <span class="stat-label">{{ stat.label }}</span>
            <b class="stat-val-away">{{ stat.away ?? '—' }}</b>
          </div>
          <div class="stat-track" :class="{ 'is-neutral': !hasStatValue(stat.home, stat.away) }">
            <span class="stat-bar-home" :style="{ width: `${percent(stat.home, stat.away)}%` }"></span>
          </div>
        </div>
        <div v-if="!detail.stats.length" class="empty">
          <Icon name="table" :size="32" />
          <h3>Statistiques indisponibles</h3>
          <p>{{ isUpcoming(detail.fixture) ? 'Elles seront affichées après le début du match si le fournisseur les transmet.' : 'Le fournisseur ne transmet pas ces statistiques pour ce match ou cette offre.' }}</p>
        </div>
      </div>

      <div v-show="tab === 'lineups'" :hidden="tab !== 'lineups'" id="match-panel-lineups" class="match-lineups-panel" role="tabpanel" aria-labelledby="match-tab-lineups" tabindex="0">
        <MatchLineups v-if="tab === 'lineups'" :key="detail.fixture.id" :fixture="detail.fixture" />
      </div>

      <div v-show="tab === 'h2h'" :hidden="tab !== 'h2h'" id="match-panel-h2h" class="match-h2h-panel" role="tabpanel" aria-labelledby="match-tab-h2h" tabindex="0">
        <MatchPreview :fixture="detail.fixture" embedded />
      </div>
    </section>

    <p class="update-note">
      <Icon name="info" :size="14" />
      <span>{{ state.mode === 'demo' ? 'Les scores, événements, noms de joueurs et statistiques de ce match sont fictifs.' : `Dernière mise à jour : ${day(detail.fetchedAt)} à ${time(detail.fetchedAt)}. Les détails sont conservés en cache 15 minutes pour économiser le quota.` }}</span>
    </p>
  </div>
</template>
