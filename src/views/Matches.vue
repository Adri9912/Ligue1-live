<script setup>
import { account } from '../account'
import { clubAccent, matchPath } from '../slugs.js'
import { ref, computed, watch, toRefs, onMounted, onUnmounted, nextTick } from 'vue'
import { filterRoundMatches } from '../teamMatches.js'
import { featuredMatches } from '../featuredMatch.js'
import { useHeroParallax, useSlidingIndicator, useCardGlow } from '../useMotionEffects.js'
import { state, currentRound, isLive, isFinished, isUpcoming, statusLabel, favoriteTeam, day, dateKey, time } from '../state'
import MatchCard from '../components/MatchCard.vue'
import StandingsTable from '../components/StandingsTable.vue'
import Badge from '../components/Badge.vue'
import Icon from '../components/Icon.vue'
import HomePlayerLeaders from '../components/HomePlayerLeaders.vue'
import NewsFeed from '../components/NewsFeed.vue'
import DataControls from '../components/DataControls.vue'
const { filter, round, selectedTeam, followCurrentRound } = toRefs(state.matchFilters)
watch(currentRound, value => {
  if (followCurrentRound.value) {
    if (round.value !== value) filter.value = 'all'
    round.value = value
  }
}, { immediate: true })
function selectRound() { followCurrentRound.value = Number(round.value) === currentRound.value; filter.value = 'all' }
const rounds = computed(() => [...new Set(state.matches.map(m => m.round).filter(Boolean))].sort((a, b) => a - b))
const roundMatches = computed(() => state.matches.filter(m => m.round === Number(round.value)))
const roundLiveCount = computed(() => roundMatches.value.filter(isLive).length)
const clubMatches = computed(() => filterRoundMatches(state.matches, { round: round.value, teamId: selectedTeam.value }))
const liveCount = computed(() => clubMatches.value.filter(isLive).length)
const clubOptions = computed(() => [...state.teams].sort((a, b) => a.name.localeCompare(b.name, 'fr')))
const matches = computed(() => filterRoundMatches(state.matches, { round: round.value, teamId: selectedTeam.value, status: filter.value }))
const groups = computed(() => { const grouped = new Map(); for (const m of matches.value) { const key = dateKey(m.date); if (!grouped.has(key)) grouped.set(key, []); grouped.get(key).push(m) } return [...grouped].map(([date, fixtures]) => ({ date, fixtures })) })
const nextFavorite = computed(() => [...state.matches].filter(m => [m.home.id, m.away.id].includes(state.favorite) && (isLive(m) || isUpcoming(m))).sort((a, b) => Number(isLive(b)) - Number(isLive(a)) || new Date(a.date) - new Date(b.date))[0])
const favoriteRank = computed(() => state.standings.find(s => s.team.id === state.favorite))
const now = ref(Date.now())
let clock
let cycleTimer
const heroPaused = ref(false)
const heroManual = ref(false)
const heroDeck = computed(() => featuredMatches(state.matches, state.standings, state.favorite, now.value, 4))
const heroAutoCycling = computed(() => heroDeck.value.length > 1 && !heroPaused.value && !heroManual.value)
const selectedHeroId = ref(null)
const heroDirection = ref(1)
const activeHeroIndex = computed(() => {
  const idx = heroDeck.value.findIndex(item => item.match.id === selectedHeroId.value)
  return idx >= 0 ? idx : 0
})
const featured = computed(() => heroDeck.value[activeHeroIndex.value] ?? null)
const heroMatch = computed(() => featured.value?.match ?? null)
function selectHeroMatch(matchId) {
  heroManual.value = true
  const nextIdx = heroDeck.value.findIndex(item => item.match.id === matchId)
  if (nextIdx < 0 || nextIdx === activeHeroIndex.value) return
  heroDirection.value = nextIdx > activeHeroIndex.value ? 1 : -1
  selectedHeroId.value = matchId
}
function stepHero(delta, fromUser = true) {
  if (fromUser) heroManual.value = true
  if (heroDeck.value.length < 2) return
  const nextIdx = (activeHeroIndex.value + delta + heroDeck.value.length) % heroDeck.value.length
  heroDirection.value = delta >= 0 ? 1 : -1
  selectedHeroId.value = heroDeck.value[nextIdx].match.id
}
onMounted(() => {
  clock = setInterval(() => { now.value = Date.now() }, 60000)
  if (typeof window !== 'undefined' && !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
    cycleTimer = setInterval(() => {
      if (heroAutoCycling.value && !document.hidden) stepHero(1, false)
    }, 7000)
  }
  nextTick(updateStandingsScrollState)
})
onUnmounted(() => {
  clearInterval(clock)
  clearInterval(cycleTimer)
  if (typeof document !== 'undefined') {
    document.documentElement.style.removeProperty('--scene-home')
    document.documentElement.style.removeProperty('--scene-away')
  }
})
const heroSection = ref(null)
const heroSwitcherRef = ref(null)
const filterTabsRef = ref(null)
const matchesSectionRef = ref(null)
useHeroParallax(heroSection)
useSlidingIndicator(heroSwitcherRef, 'button.active', () => [activeHeroIndex.value, heroDeck.value.length])
useSlidingIndicator(filterTabsRef, 'button.active', () => [filter.value, clubMatches.value.length, liveCount.value])
useCardGlow(matchesSectionRef)
const roundRange = computed(() => { if (!roundMatches.value.length) return ''; const dates = roundMatches.value.map(m => m.date).sort(); return `${day(dates[0], { month: 'short' })} — ${day(dates.at(-1), { month: 'short', year: 'numeric' })}` })
const heroSeasonLabel = computed(() => state.season ? `${state.season}–${state.season + 1}` : '2026–2027')
const heroRoundTitle = computed(() => { const n = Number(round.value); if (!Number.isFinite(n) || n <= 0) return 'En direct du championnat'; return n === 1 ? 'La 1re journée' : `La ${n}e journée` })
const freshnessLabel = computed(() => {
  if (state.mode === 'demo') return 'Mode démonstration'
  const ts = state.matchesFetchedAt ?? state.fetchedAt
  return ts ? `Mis à jour ${time(ts).replace(':', ' h ')}` : 'Données en ligne'
})
const cartoucheStatus = computed(() => {
  if (!heroMatch.value) return ''
  if (isLive(heroMatch.value)) return heroMatch.value.status === 'HT' ? 'MI-TEMPS' : heroMatch.value.elapsed ? `EN DIRECT · ${heroMatch.value.elapsed}′` : 'EN DIRECT'
  return featured.value?.isToday ? 'MATCH DU JOUR' : 'PROCHAIN RENDEZ-VOUS'
})
const fullZones = [
  ['champions', '1–3', 'LDC'],
  ['champions-qualifier', '4', 'Barr. LDC'],
  ['europa', '5', 'Europa'],
  ['conference', '6', 'Conférence'],
  ['playoff', '16', 'Barrage'],
  ['relegation', '17–18', 'Relégation'],
]
const standingsPanelRef = ref(null)
const standingsScrollRatio = ref(0)
const standingsRangeLabel = ref('')

function standingsScrollBox() {
  return standingsPanelRef.value?.querySelector('.table-scroll') || null
}

function updateStandingsScrollState() {
  const box = standingsScrollBox()
  if (!box || !state.standings.length) {
    standingsScrollRatio.value = 0
    standingsRangeLabel.value = ''
    return
  }
  const max = Math.max(0, box.scrollHeight - box.clientHeight)
  standingsScrollRatio.value = max > 0 ? Math.round((box.scrollTop / max) * 1000) : 0

  const rows = [...box.querySelectorAll('tbody tr')]
  if (!rows.length) {
    standingsRangeLabel.value = `1–${Math.min(8, state.standings.length)} / ${state.standings.length}`
    return
  }
  const boxRect = box.getBoundingClientRect()
  const headHeight = box.querySelector('thead')?.getBoundingClientRect().height || 0
  const visibleTop = boxRect.top + headHeight - 4
  const visibleBottom = boxRect.bottom + 4
  const visibleIndices = []
  rows.forEach((row, index) => {
    const r = row.getBoundingClientRect()
    if (r.bottom > visibleTop + 8 && r.top < visibleBottom - 8) visibleIndices.push(index + 1)
  })
  const first = visibleIndices.length ? visibleIndices[0] : 1
  const last = visibleIndices.length ? visibleIndices.at(-1) : Math.min(8, rows.length)
  standingsRangeLabel.value = `${first}–${last} / ${state.standings.length}`
}

function onStandingsContainerScroll(event) {
  if (event.target?.classList?.contains('table-scroll')) updateStandingsScrollState()
}

function onStandingsSliderInput(event) {
  const box = standingsScrollBox()
  if (!box) return
  const max = Math.max(0, box.scrollHeight - box.clientHeight)
  const ratio = Math.max(0, Math.min(1000, Number(event.target.value) || 0))
  standingsScrollRatio.value = ratio
  box.scrollTo({ top: (ratio / 1000) * max, behavior: 'auto' })
  updateStandingsScrollState()
}

function scrollStandingsTo(edge) {
  const box = standingsScrollBox()
  if (!box) return
  const max = Math.max(0, box.scrollHeight - box.clientHeight)
  const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  box.scrollTo({ top: edge === 'end' ? max : 0, behavior: reduced ? 'auto' : 'smooth' })
}

watch(() => state.standings.length, () => nextTick(updateStandingsScrollState), { flush: 'post' })
const clubShortNames = {
  PSG: 'Paris', OM: 'Marseille', ASM: 'Monaco', LOSC: 'Lille', OL: 'Lyon',
  RCL: 'Lens', RCSA: 'Strasbourg', OGCN: 'Nice', SRFC: 'Rennes', TFC: 'Toulouse',
  SB29: 'Brest', FCL: 'Lorient', FCN: 'Nantes', AJA: 'Auxerre', PFC: 'Paris FC',
  HAC: 'Le Havre', SCO: 'Angers', FCM: 'Metz',
}
function shortClub(team) {
  if (!team) return ''
  return clubShortNames[team.code] || team.name
}
const heroSubtitle = computed(() => {
  if (!heroMatch.value) return heroRoundTitle.value
  const reason = featured.value?.reason || ''
  if (/Classique/i.test(reason)) return `${heroRoundTitle.value} · Le Classique`
  if (isLive(heroMatch.value)) return `${heroRoundTitle.value} · En direct`
  if (featured.value?.isToday) return `${heroRoundTitle.value} · L’affiche du jour`
  return `${heroRoundTitle.value} · Prochain choc`
})
const heroTitle = computed(() => {
  if (!heroMatch.value) return 'Le championnat au plus près.'
  return `${shortClub(heroMatch.value.home)} — ${shortClub(heroMatch.value.away)}`
})
const heroBackdropStyle = computed(() => {
  if (!heroMatch.value) return {}
  return {
    '--hero-home': clubAccent(heroMatch.value.home, '#0047ff'),
    '--hero-away': clubAccent(heroMatch.value.away, '#183b68'),
  }
})
watch(heroMatch, (match) => {
  if (typeof document === 'undefined') return
  const rootStyle = document.documentElement.style
  if (!match) {
    rootStyle.removeProperty('--scene-home')
    rootStyle.removeProperty('--scene-away')
    return
  }
  rootStyle.setProperty('--scene-home', clubAccent(match.home, '#0047ff'))
  rootStyle.setProperty('--scene-away', clubAccent(match.away, '#0ea5e9'))
}, { immediate: true })
function showAllMatches() { filter.value = 'all'; selectedTeam.value = ''; round.value = currentRound.value; followCurrentRound.value = true; document.getElementById('rencontres')?.focus({ preventScroll: true }) }
function changeRound(delta) { const index = rounds.value.indexOf(Number(round.value)); if (rounds.value[index + delta]) { round.value = rounds.value[index + delta]; selectRound() } }
</script>
<template>
  <div class="dashboard-grid home-dashboard editorial-dashboard">
    <div v-if="roundMatches.length" class="matchday-ticker" aria-label="Scores de la journée">
      <span class="ticker-badge" :class="{ 'is-live': roundLiveCount > 0 }">
        <span v-if="roundLiveCount > 0" class="live-dot" aria-hidden="true"></span>
        <span>J{{ String(round || 1).padStart(2, '0') }} · {{ roundLiveCount > 0 ? `${roundLiveCount} DIRECT` : 'SCORES' }}</span>
      </span>
      <div class="ticker-viewport">
        <div class="ticker-track">
          <div v-for="copy in 2" :key="copy" class="ticker-group" :aria-hidden="copy === 2 ? 'true' : undefined">
            <RouterLink
              v-for="m in roundMatches"
              :key="`${copy}-${m.id}`"
              :to="matchPath(m)"
              class="ticker-chip"
              :class="{ 'is-live': isLive(m), 'is-finished': isFinished(m) }"
              :tabindex="copy === 2 ? -1 : undefined"
            >
              <span v-if="isLive(m)" class="live-dot" aria-hidden="true"></span>
              <span class="ticker-teams">{{ m.home.code }}</span>
              <strong class="ticker-score">
                <template v-if="isLive(m) || isFinished(m)">{{ m.homeGoals ?? '–' }}–{{ m.awayGoals ?? '–' }}</template>
                <template v-else>{{ time(m.date) }}</template>
              </strong>
              <span class="ticker-teams">{{ m.away.code }}</span>
              <span class="ticker-meta">{{ statusLabel(m) }}</span>
            </RouterLink>
          </div>
        </div>
      </div>
    </div>

    <div class="editorial-top">
      <section
        ref="heroSection"
        class="editorial-hero"
        :class="{ 'has-match': !!heroMatch }"
        :style="heroBackdropStyle"
        aria-label="Temps fort de la journée"
        @mouseenter="heroPaused = true"
        @mouseleave="heroPaused = false"
        @focusin="heroPaused = true"
        @focusout="heroPaused = false"
      >
        <div v-if="heroMatch" class="editorial-hero-backdrop" aria-hidden="true">
          <span class="hero-ambient hero-ambient-home"></span>
          <span class="hero-ambient hero-ambient-away"></span>
          <span class="hero-beam hero-beam-home"></span>
          <span class="hero-beam hero-beam-away"></span>
          <div class="hero-pitch-stage" aria-hidden="true">
            <div class="hero-pitch-3d" data-hero-pitch>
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
          <span class="hero-spotlight" data-hero-spotlight aria-hidden="true"></span>
          <Transition name="hero-crest-swap">
            <div :key="heroMatch.id" class="hero-crest-pair">
              <div class="hero-crest-side hero-crest-home" data-hero-crest="home">
                <div class="hero-medallion-float hero-medallion-float-home">
                  <div class="hero-medallion-glass">
                    <span class="hero-medallion-sheen"></span>
                    <Badge :team="heroMatch.home" size="hero-backdrop" />
                  </div>
                </div>
              </div>
              <div class="hero-energy-core" data-hero-core>
                <span class="hero-core-ring"></span>
                <span class="hero-core-vs">VS</span>
              </div>
              <div class="hero-crest-side hero-crest-away" data-hero-crest="away">
                <div class="hero-medallion-float hero-medallion-float-away">
                  <div class="hero-medallion-glass">
                    <span class="hero-medallion-sheen"></span>
                    <Badge :team="heroMatch.away" size="hero-backdrop" />
                  </div>
                </div>
              </div>
            </div>
          </Transition>
          <span class="hero-divider"></span>
        </div>
        <div class="editorial-hero-top">
          <span class="editorial-kicker">SAISON {{ heroSeasonLabel }} · JOURNÉE {{ round || '—' }}</span>
          <span class="editorial-freshness"><i aria-hidden="true"></i>{{ freshnessLabel }}</span>
        </div>
        <div class="editorial-hero-body">
          <div :key="heroMatch ? heroMatch.id : 'default'" class="hero-headline-group">
            <h1 class="editorial-headline">
              <span class="editorial-serif">{{ heroSubtitle }}</span>
              <span class="editorial-display">{{ heroTitle }}</span>
            </h1>
            <div v-if="heroMatch && featured?.reason" class="hero-reason-banner" role="note" aria-label="Pourquoi ce match est à l’affiche">
              <span class="hero-reason-pill"><Icon name="info" :size="13" />Pourquoi ce match</span>
              <p class="hero-reason-text">{{ featured.reason }}</p>
            </div>
          </div>
          <div v-if="heroMatch" :key="`cartouche-${heroMatch.id}`" class="editorial-cartouche" :class="[{ 'is-live': isLive(heroMatch) }, heroDirection > 0 ? 'is-next' : 'is-prev']">
            <div class="cartouche-head">
              <span class="cartouche-badge" :class="{ live: isLive(heroMatch) }"><i v-if="isLive(heroMatch)" class="live-dot" aria-hidden="true"></i>{{ cartoucheStatus }}</span>
              <span class="cartouche-venue">{{ day(heroMatch.date, { weekday: 'short', month: 'short' }) }} · {{ time(heroMatch.date) }}<template v-if="heroMatch.venue"> · {{ heroMatch.venue }}</template></span>
            </div>
            <div class="cartouche-row">
              <div class="cartouche-match">
                <span class="cartouche-side home"><Badge :team="heroMatch.home" size="medium" /><strong>{{ heroMatch.home.name }}</strong></span>
                <span class="cartouche-score" :class="{ live: isLive(heroMatch) }">
                  <template v-if="isLive(heroMatch) || isFinished(heroMatch)">{{ heroMatch.homeGoals ?? '–' }} – {{ heroMatch.awayGoals ?? '–' }}</template>
                  <template v-else>{{ time(heroMatch.date) }}</template>
                </span>
                <span class="cartouche-side away"><strong>{{ heroMatch.away.name }}</strong><Badge :team="heroMatch.away" size="medium" /></span>
              </div>
              <RouterLink :to="matchPath(heroMatch)" class="button primary cartouche-cta">Voir le match <Icon name="arrow" :size="15" /></RouterLink>
            </div>
          </div>
          <div v-else key="empty-cartouche" class="editorial-cartouche is-empty">
            <div class="cartouche-row">
              <p class="cartouche-empty-text">Aucune prochaine rencontre disponible dans le calendrier reçu.</p>
              <a href="#rencontres" class="button primary cartouche-cta" @click="showAllMatches">Voir le calendrier <Icon name="arrow" :size="15" /></a>
            </div>
          </div>
          <div v-if="heroDeck.length > 1" ref="heroSwitcherRef" class="hero-switcher" role="tablist" aria-label="Affiches du jour" @keydown.left.prevent="stepHero(-1)" @keydown.right.prevent="stepHero(1)">
            <span class="sliding-pill hero-switcher-pill" aria-hidden="true"></span>
            <button
              v-for="item in heroDeck"
              :key="item.match.id"
              type="button"
              role="tab"
              class="hero-switch-btn"
              :class="{ active: heroMatch && item.match.id === heroMatch.id, 'is-live': isLive(item.match) }"
              :aria-selected="heroMatch && item.match.id === heroMatch.id"
              @click="selectHeroMatch(item.match.id)"
            >
              <span v-if="isLive(item.match)" class="live-dot" aria-hidden="true"></span>
              <span class="hero-switch-teams">{{ item.match.home.code }}–{{ item.match.away.code }}</span>
              <span class="hero-switch-score">
                <template v-if="isLive(item.match) || isFinished(item.match)">{{ item.match.homeGoals ?? '–' }}–{{ item.match.awayGoals ?? '–' }}</template>
                <template v-else>{{ time(item.match.date) }}</template>
              </span>
              <span v-if="heroMatch && item.match.id === heroMatch.id && heroAutoCycling" :key="heroMatch.id" class="hero-switch-progress" aria-hidden="true"></span>
            </button>
          </div>
        </div>
      </section>

      <section id="home-standings-panel" ref="standingsPanelRef" class="panel editorial-standings" aria-label="Classement Ligue 1" @scroll.capture="onStandingsContainerScroll">
        <div class="eds-head">
          <div class="eds-title-wrap">
            <h2>Classement</h2>
            <span v-if="standingsRangeLabel" class="eds-range-badge">{{ standingsRangeLabel }}</span>
          </div>
          <RouterLink to="/classement" class="editorial-see-all">Complet{{ state.standings.length ? ` (${state.standings.length})` : '' }} <Icon name="arrow" :size="14" /></RouterLink>
        </div>
        <StandingsTable v-if="state.standings.length" :rows="state.standings" compact editorial show-form />
        <div v-else class="empty eds-empty"><p>Le classement de cette saison n’est pas encore disponible.</p></div>
        <div v-if="state.standings.length" class="eds-legend" aria-label="Repères européens et relégation">
          <span v-for="[zone, pos, lbl] in fullZones" :key="zone"><i :class="zone" aria-hidden="true"></i>{{ lbl }} ({{ pos }})</span>
        </div>
        <div v-if="state.standings.length > 8" class="eds-scroll-bar" role="group" aria-label="Curseur de défilement du classement">
          <button type="button" class="eds-jump-btn" :class="{ active: standingsScrollRatio < 120 }" title="Aller en haut du classement (1–8)" @click="scrollStandingsTo('start')">1–8</button>
          <input
            type="range"
            class="eds-slider"
            min="0"
            max="1000"
            :value="standingsScrollRatio"
            aria-label="Faire défiler les 18 équipes du classement"
            @input="onStandingsSliderInput"
          />
          <button type="button" class="eds-jump-btn" :class="{ active: standingsScrollRatio > 880 }" title="Aller en bas du classement (9–18)" @click="scrollStandingsTo('end')">9–{{ state.standings.length }}</button>
        </div>
      </section>
    </div>

    <DataControls v-if="state.mode === 'api'" class="editorial-data-controls" />

    <NewsFeed compact horizontal class="home-news-strip" />

    <section id="rencontres" ref="matchesSectionRef" class="match-section editorial-matches" tabindex="-1">
      <div class="section-heading editorial-matches-head">
        <div>
          <h2>Les affiches de la journée<span class="heading-dot">.</span></h2>
          <div class="round-period"><span>{{ roundRange }}</span><button v-if="!followCurrentRound" class="text-button" @click="showAllMatches">Revenir à la journée en cours</button></div>
        </div>
        <div class="round-toolbar">
          <div class="round-selector">
            <button class="icon-button" aria-label="Journée précédente" :disabled="Number(round) === rounds[0]" @click="changeRound(-1)"><Icon name="back" :size="16" /></button>
            <label><span class="sr-only">Choisir la journée</span><select v-model="round" @change="selectRound"><option v-for="r in rounds" :key="r" :value="r">Journée {{ String(r).padStart(2, '0') }}</option></select></label>
            <button class="icon-button" aria-label="Journée suivante" :disabled="Number(round) === rounds.at(-1)" @click="changeRound(1)"><Icon name="arrow" :size="16" /></button>
          </div>
          <label class="club-filter"><span class="sr-only">Filtrer par club</span><select v-model="selectedTeam"><option value="">Tous les clubs</option><option v-for="club in clubOptions" :key="club.id" :value="club.id">{{ club.name }}</option></select></label>
        </div>
      </div>

      <div class="filters">
        <div ref="filterTabsRef" class="filter-tabs" role="group" aria-label="Filtrer les matchs">
          <span class="sliding-pill filter-tabs-pill" aria-hidden="true"></span>
          <button :class="{ active: filter === 'all' }" :aria-pressed="filter === 'all'" @click="filter = 'all'">Tous <span>{{ clubMatches.length }}</span></button>
          <button :class="{ active: filter === 'live' }" :aria-pressed="filter === 'live'" @click="filter = 'live'"><span class="live-dot"></span>En cours <span>{{ liveCount }}</span></button>
          <button :class="{ active: filter === 'upcoming' }" :aria-pressed="filter === 'upcoming'" @click="filter = 'upcoming'">À venir</button>
          <button :class="{ active: filter === 'finished' }" :aria-pressed="filter === 'finished'" @click="filter = 'finished'">Terminés</button>
        </div>
        <button v-if="favoriteTeam" class="favorite-filter icon-button" :class="{ selected: Number(selectedTeam) === state.favorite }" :aria-pressed="Number(selectedTeam) === state.favorite" aria-label="Afficher uniquement mon équipe" @click="selectedTeam = Number(selectedTeam) === state.favorite ? '' : state.favorite"><Icon name="heart" :size="18" /></button>
      </div>

      <TransitionGroup name="match-list" tag="div" class="match-days-wrap">
        <div v-for="group in groups" :key="group.date" class="match-day">
          <div class="day-heading"><h3>{{ day(group.fixtures[0].date, { weekday: 'long' }) }}</h3><span>{{ group.fixtures.length }} MATCH{{ group.fixtures.length > 1 ? 'S' : '' }}</span></div>
          <div class="match-grid"><MatchCard v-for="match in group.fixtures" :key="match.id" :match="match" horizontal /></div>
        </div>
      </TransitionGroup>

      <div v-if="!matches.length" class="empty panel">
        <Icon name="matches" :size="36" />
        <h3>Aucun match ici pour le moment</h3>
        <p>{{ selectedTeam ? 'Cette équipe ne correspond pas à ce filtre.' : 'Essayez un autre filtre ou une autre journée.' }}</p>
        <button class="text-button" @click="filter = 'all'; selectedTeam = ''">Afficher tous les matchs</button>
      </div>

      <div class="update-note"><Icon name="clock" :size="13" /><span>{{ state.mode === 'demo' ? 'Scénario fictif · aucune actualisation des scores' : `Données mises à jour à ${time(state.matchesFetchedAt ?? state.fetchedAt)} · ${day(state.matchesFetchedAt ?? state.fetchedAt, { month: 'short' })} · ${state.refreshMode === 'pause' ? 'actualisation en pause' : state.refreshMode === 'manual' ? 'actualisation manuelle' : 'vérification pendant les matchs'}` }}</span></div>
    </section>

    <div class="editorial-bottom">
      <section class="panel favorite-panel favorite-banner">
        <div class="favorite-banner-main">
          <div class="aside-heading"><h3>Mon équipe</h3><Icon name="heart" :size="17" /></div>
          <template v-if="favoriteTeam">
            <div class="favorite-club"><Badge :team="favoriteTeam" size="large" /><div><h4>{{ favoriteTeam.name }}</h4><span>{{ favoriteRank ? `${favoriteRank.rank}${favoriteRank.rank === 1 ? 'er' : 'e'} du classement · ${favoriteRank.points} point${favoriteRank.points > 1 ? 's' : ''}` : 'Votre club favori' }}</span></div></div>
          </template>
          <template v-else>
            <div class="favorite-banner-intro">
              <div class="favorite-art"><Icon name="heart" :size="30" /></div>
              <div>
                <h4>Un club. Votre passion.</h4>
                <p>{{ account.enabled && !account.user ? 'Créez un compte gratuit pour recevoir un rappel e-mail 2 h avant chaque match et synchroniser vos clubs.' : 'Gardez votre équipe favorite au plus près du terrain.' }}</p>
              </div>
            </div>
          </template>
        </div>

        <div class="favorite-banner-actions">
          <template v-if="favoriteTeam">
            <div class="favorite-banner-next">
              <p class="aside-subtitle">{{ nextFavorite && isLive(nextFavorite) ? 'MATCH EN COURS' : 'PROCHAIN RENDEZ-VOUS' }}</p>
              <RouterLink v-if="nextFavorite" :to="matchPath(nextFavorite)" class="next-match"><span>{{ nextFavorite.home.code }} <b>vs</b> {{ nextFavorite.away.code }}</span><span>{{ day(nextFavorite.date, { month: 'short' }) }} · {{ time(nextFavorite.date) }}</span></RouterLink>
              <p v-else class="muted">Aucun prochain match disponible.</p>
            </div>
            <div class="favorite-banner-buttons">
              <RouterLink to="/mon-equipe" class="button">Suivre mon équipe <Icon name="arrow" :size="15" /></RouterLink>
              <button class="text-button small-text" @click="state.pickerOpen = true">Changer d’équipe</button>
            </div>
          </template>
          <template v-else>
            <button class="button primary" :disabled="!state.teams.length" @click="state.pickerOpen = true">Choisir mon équipe <Icon name="arrow" :size="15" /></button>
            <RouterLink v-if="account.enabled && !account.user" to="/inscription" class="text-button small-text">Créer un compte gratuit · 100 % sans pub <Icon name="arrow" :size="14" /></RouterLink>
            <span v-else class="small-text muted">{{ account.enabled ? 'Compte gratuit · favoris et rappels synchronisés.' : 'Sans compte, en un clic.' }}</span>
          </template>
        </div>
      </section>
    </div>

    <div v-if="state.source !== 'highlightly'" class="editorial-leaders">
      <HomePlayerLeaders kind="scorers" />
      <HomePlayerLeaders kind="assists" />
    </div>
  </div>
</template>
