<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, state, chooseFavorite, isLive, isFinished, isUpcoming, day, time } from '../state'
import { resolveClubId, clubPath, clubAccent } from '../slugs.js'
import { setHeadMeta } from '../head.js'
import { shareLink } from '../share.js'
import { useSlidingIndicator } from '../useMotionEffects.js'
import Badge from '../components/Badge.vue'
import Icon from '../components/Icon.vue'
import DataFreshness from '../components/DataFreshness.vue'
import PlayerAvatar from '../components/PlayerAvatar.vue'
import PlayerProfile from '../components/PlayerProfile.vue'
import ClubLineup from '../components/ClubLineup.vue'
import ClubNotifications from '../components/ClubNotifications.vue'
import NextTeamMatch from '../components/NextTeamMatch.vue'
import TeamForm from '../components/TeamForm.vue'
import MatchCard from '../components/MatchCard.vue'
import '../styles/share.css'
import '../styles/clubs.css'

const route = useRoute()
const router = useRouter()

const search = ref('')
const result = ref(null)
const loading = ref(false)
const error = ref('')
const activePlayer = ref(null)
const activeTab = ref('matchs')
const showAllUpcoming = ref(false)
const showAllResults = ref(false)
const clubTabsRef = ref(null)
const shareStatus = ref('idle')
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
  if (shareStatus.value === 'shared') return 'Lien du club partagé.'
  if (shareStatus.value === 'copied') return 'Lien du club copié.'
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

async function onShareClub() {
  const currentTeam = team.value
  if (!currentTeam || typeof window === 'undefined') return
  const token = ++shareToken
  const clubName = clubInfo.value?.fullName || currentTeam.name
  const result = await shareLink({
    title: `${clubName} · Ligue 1 Live`,
    text: `Matchs, effectif et classement de ${clubName} en Ligue 1.`,
    url: `${window.location.origin}${clubPath(currentTeam)}`,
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

const hasSlug = computed(() => Boolean(route.params.slug))
const awaitingTeams = computed(() => hasSlug.value && state.loading && !state.teams.length)
const selected = computed(() => awaitingTeams.value ? null : resolveClubId(route.params.slug, state.teams))
const team = computed(() => state.teams.find(t => t.id === selected.value) || result.value?.club || null)
const clubInfo = computed(() => (team.value || result.value?.club) ? { ...(team.value || {}), ...(result.value?.club || {}) } : null)
const inCurrentSeason = computed(() => state.teams.some(t => t.id === selected.value))
const seasonLabel = computed(() => state.season ? `${state.season}–${state.season + 1}` : '2026–2027')

const standingsByTeam = computed(() => new Map(state.standings.map(row => [row.team.id, row])))
const rank = computed(() => selected.value ? standingsByTeam.value.get(selected.value) || null : null)

const clubs = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('fr')
  return [...state.teams]
    .filter(t => !query || `${t.name} ${t.fullName || ''} ${t.stadium || ''} ${t.city || ''}`.toLocaleLowerCase('fr').includes(query))
    .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
})

const fixtures = computed(() => selected.value ? state.matches.filter(m => [m.home.id, m.away.id].includes(selected.value)) : [])
const upcoming = computed(() => fixtures.value.filter(m => isLive(m) || isUpcoming(m)).sort((a, b) => Number(isLive(b)) - Number(isLive(a)) || new Date(a.date) - new Date(b.date)))
const results = computed(() => fixtures.value.filter(isFinished).sort((a, b) => new Date(b.date) - new Date(a.date)))
const visibleUpcoming = computed(() => showAllUpcoming.value ? upcoming.value : upcoming.value.slice(0, 5))
const visibleResults = computed(() => showAllResults.value ? results.value : results.value.slice(0, 5))

const squadCount = computed(() => result.value?.squad?.length || 0)
const groups = computed(() => {
  const map = new Map()
  for (const p of result.value?.squad || []) {
    const label = ({ Gardien: 'Gardiens', Défenseur: 'Défenseurs', Milieu: 'Milieux', Attaquant: 'Attaquants' })[p.position] || 'Autres postes'
    if (!map.has(label)) map.set(label, [])
    map.get(label).push(p)
  }
  return [...map].map(([name, players]) => ({ name, players }))
})

const heroStyle = computed(() => ({
  '--club-color': clubAccent(clubInfo.value, '#0047ff'),
}))

const clubMetaItems = computed(() => {
  const info = clubInfo.value
  if (!info) return []
  return [
    info.city || null,
    info.stadium || null,
    info.founded ? `Fondé en ${info.founded}` : null,
  ].filter(Boolean)
})

const isBootLoading = computed(() => hasSlug.value && !team.value && (loading.value || awaitingTeams.value))
const isNotFound = computed(() => hasSlug.value && !team.value && !isBootLoading.value)

function ordinal(n) {
  return n === 1 ? '1er' : `${n}e`
}

const clubTabs = ['matchs', 'effectif', 'infos']
function onClubTabKeydown(event) {
  const index = clubTabs.indexOf(activeTab.value)
  if (index < 0) return
  let nextIndex = null
  if (event.key === 'ArrowRight') nextIndex = (index + 1) % clubTabs.length
  else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + clubTabs.length) % clubTabs.length
  else if (event.key === 'Home') nextIndex = 0
  else if (event.key === 'End') nextIndex = clubTabs.length - 1
  if (nextIndex === null) return
  event.preventDefault()
  activeTab.value = clubTabs[nextIndex]
  nextTick(() => clubTabsRef.value?.querySelector(`[data-tab="${activeTab.value}"]`)?.focus())
}

useSlidingIndicator(clubTabsRef, 'button.active', () => [clubTabsRef.value, activeTab.value, selected.value, squadCount.value])

let version = 0
async function load(manual = false) {
  const requestVersion = ++version
  result.value = null
  error.value = ''
  if (!selected.value) {
    loading.value = false
    return
  }
  if (state.mode === 'demo') {
    error.value = 'Effectif indisponible en mode démonstration.'
    loading.value = false
    return
  }
  loading.value = true
  try {
    const data = await api(`/api/clubs/${selected.value}`, { manual })
    if (requestVersion === version) result.value = data
  } catch (e) {
    if (requestVersion === version) error.value = e.message
  } finally {
    if (requestVersion === version) loading.value = false
  }
}

watch(selected, () => {
  activeTab.value = 'matchs'
  showAllUpcoming.value = false
  showAllResults.value = false
  activePlayer.value = null
  resetShareFeedback()
  load()
}, { immediate: true })

watch([team, isNotFound, () => route.params.slug, () => route.fullPath], ([currentTeam, notFound, slug]) => {
  const origin = typeof window !== 'undefined' ? window.location.origin : ''
  if (slug && currentTeam) {
    const canonical = clubPath(currentTeam)
    if (canonical !== '/clubs' && route.path !== canonical) {
      router.replace({ path: canonical, query: route.query, hash: route.hash })
    }
    setHeadMeta({
      title: `${currentTeam.fullName || currentTeam.name} — Matchs, effectif & classement · Ligue 1 Live`,
      robots: 'index, follow',
      canonical: origin && canonical ? `${origin}${canonical}` : undefined,
    })
  } else if (slug && notFound) {
    setHeadMeta({
      title: 'Club introuvable · Ligue 1 Live',
      robots: 'noindex, follow',
      canonical: null,
      clearJsonLd: true,
    })
  } else if (!slug) {
    setHeadMeta({
      title: 'Clubs de Ligue 1 · Ligue 1 Live',
      robots: 'index, follow',
      canonical: origin ? `${origin}/clubs` : undefined,
    })
  }
}, { immediate: true, flush: 'post' })

watch(team, (currentTeam) => {
  if (typeof document === 'undefined') return
  const rootStyle = document.documentElement.style
  if (!currentTeam) {
    rootStyle.removeProperty('--scene-home')
    rootStyle.removeProperty('--scene-away')
    return
  }
  rootStyle.setProperty('--scene-home', clubAccent(currentTeam, '#0047ff'))
  rootStyle.setProperty('--scene-away', '#0ea5e9')
}, { immediate: true })

onUnmounted(() => {
  version++
  resetShareFeedback()
  if (typeof document !== 'undefined') {
    document.documentElement.style.removeProperty('--scene-home')
    document.documentElement.style.removeProperty('--scene-away')
  }
})
</script>

<template>
  <template v-if="!hasSlug">
    <div class="page-heading clubs-directory-heading">
      <h1>Les clubs<span class="heading-dot">.</span></h1>
      <p>Effectifs, calendrier, forme, stades et palmarès · Saison {{ seasonLabel }}.</p>
    </div>

    <label class="club-search">
      <Icon name="search" :size="18" />
      <span class="sr-only">Rechercher un club</span>
      <input v-model="search" type="search" placeholder="Rechercher un club, une ville ou un stade…" />
    </label>

    <div class="clubs-grid">
      <RouterLink
        v-for="club in clubs"
        :key="club.id"
        :to="clubPath(club)"
        class="panel club-tile"
        :style="{ '--club-color': clubAccent(club, '#0047ff') }"
      >
        <span class="club-tile-accent" aria-hidden="true"></span>
        <div class="club-tile-badge">
          <Badge :team="club" size="large" />
        </div>
        <div class="club-tile-body">
          <h2>{{ club.name }}</h2>
          <p class="club-tile-stadium">{{ club.stadium || club.city || 'Ligue 1' }}</p>
          <span v-if="standingsByTeam.get(club.id)" class="club-tile-standing">
            {{ ordinal(standingsByTeam.get(club.id).rank) }} · {{ standingsByTeam.get(club.id).points }} pts
          </span>
        </div>
        <Icon name="arrow" :size="17" class="club-tile-arrow" />
      </RouterLink>
    </div>

    <p v-if="!clubs.length" class="empty panel">Aucun club ne correspond à votre recherche.</p>
  </template>

  <template v-else>
    <RouterLink to="/clubs" class="back-link"><Icon name="back" :size="16" />Tous les clubs</RouterLink>

    <div v-if="isBootLoading" class="loading-state panel" role="status">
      <span class="loader"></span>
      <h1>Dans les coulisses du club…</h1>
      <p>Chargement des informations du club.</p>
    </div>

    <section v-else-if="isNotFound" class="panel club-not-found" aria-labelledby="club-not-found-title">
      <div class="club-not-found-icon" aria-hidden="true"><Icon name="search" :size="32" /></div>
      <h1 id="club-not-found-title">Club introuvable<span class="heading-dot">.</span></h1>
      <p>{{ error || 'Ce club ne figure pas dans les données de cette saison de Ligue 1.' }}</p>
      <div class="club-not-found-actions">
        <RouterLink to="/clubs" class="button primary"><Icon name="back" :size="16" />Retour aux clubs</RouterLink>
        <button v-if="selected && error" type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="load(true)">Réessayer</button>
      </div>
    </section>

    <template v-else-if="team && clubInfo">
      <section class="club-hero" :style="heroStyle" aria-labelledby="club-hero-title">
        <div class="club-hero-backdrop" aria-hidden="true">
          <span class="club-hero-ambient"></span>
          <span class="club-hero-ambient-secondary"></span>
          <span class="club-hero-beam"></span>
          <div class="club-hero-pitch-stage">
            <div class="club-hero-pitch-3d">
              <svg class="hero-pitch-svg" viewBox="0 0 800 420" fill="none">
                <rect x="24" y="20" width="752" height="380" rx="12" stroke="currentColor" stroke-width="1.6" />
                <line x1="400" y1="20" x2="400" y2="400" stroke="currentColor" stroke-width="1.6" />
                <circle cx="400" cy="210" r="78" stroke="currentColor" stroke-width="1.6" />
                <circle cx="400" cy="210" r="4" fill="currentColor" />
                <rect x="24" y="106" width="114" height="208" stroke="currentColor" stroke-width="1.4" />
                <rect x="662" y="106" width="114" height="208" stroke="currentColor" stroke-width="1.4" />
                <line x1="24" y1="210" x2="776" y2="210" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
                <line x1="212" y1="20" x2="212" y2="400" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
                <line x1="588" y1="20" x2="588" y2="400" stroke="currentColor" stroke-width="0.7" opacity="0.35" />
              </svg>
            </div>
          </div>
        </div>

        <div class="club-hero-content">
          <div class="club-hero-copy">
            <div class="club-hero-badges">
              <span class="editorial-kicker">LIGUE 1 · SAISON {{ seasonLabel }}</span>
              <span v-if="rank" class="club-hero-rank">{{ ordinal(rank.rank) }} · {{ rank.points }} pts</span>
            </div>
            <h1 id="club-hero-title">{{ clubInfo.fullName || clubInfo.name }}</h1>
            <p v-if="clubMetaItems.length" class="club-hero-meta">
              <template v-for="(item, idx) in clubMetaItems" :key="item">
                <span v-if="idx > 0" class="club-meta-sep" aria-hidden="true">·</span>
                <span>{{ item }}</span>
              </template>
            </p>
            <div class="club-hero-actions">
              <button
                v-if="state.favorite !== team.id"
                type="button"
                class="button primary club-hero-fav"
                :disabled="!inCurrentSeason"
                @click="chooseFavorite(team.id)"
              >
                <Icon name="heart" :size="16" />Suivre ce club
              </button>
              <button
                v-else
                type="button"
                class="button club-hero-fav is-favorite"
                @click="state.pickerOpen = true"
              >
                <Icon name="heart" :size="16" />Mon club favori
              </button>
              <button
                type="button"
                class="share-button club-hero-share"
                :class="{ 'is-confirmed': shareConfirmed, 'is-unsupported': shareStatus === 'unsupported' }"
                :aria-label="`Partager la fiche de ${clubInfo.fullName || team.name}`"
                @click="onShareClub"
              >
                <Icon :name="shareConfirmed ? 'check' : 'share'" :size="16" />
                <span>{{ shareLabel }}</span>
              </button>
              <span class="sr-only" aria-live="polite">{{ shareLiveMessage }}</span>
            </div>
          </div>

          <div class="club-hero-crest" aria-hidden="true">
            <div class="club-medallion-float">
              <div class="club-medallion-glass">
                <span class="hero-medallion-sheen"></span>
                <Badge :team="clubInfo" size="hero-backdrop" />
              </div>
            </div>
          </div>
        </div>
      </section>

      <div class="club-tabs-bar">
        <div ref="clubTabsRef" class="club-tabs" role="tablist" aria-label="Sections du club">
          <span class="sliding-pill club-tabs-pill" aria-hidden="true"></span>
          <button
            id="club-tab-matchs"
            type="button"
            role="tab"
            data-tab="matchs"
            :class="{ active: activeTab === 'matchs' }"
            :aria-selected="activeTab === 'matchs'"
            aria-controls="club-panel-matchs"
            :tabindex="activeTab === 'matchs' ? 0 : -1"
            @click="activeTab = 'matchs'"
            @keydown="onClubTabKeydown"
          >
            Matchs &amp; forme
          </button>
          <button
            id="club-tab-effectif"
            type="button"
            role="tab"
            data-tab="effectif"
            :class="{ active: activeTab === 'effectif' }"
            :aria-selected="activeTab === 'effectif'"
            aria-controls="club-panel-effectif"
            :tabindex="activeTab === 'effectif' ? 0 : -1"
            @click="activeTab = 'effectif'"
            @keydown="onClubTabKeydown"
          >
            Effectif
            <span v-if="squadCount" class="club-tab-count">{{ squadCount }}</span>
          </button>
          <button
            id="club-tab-infos"
            type="button"
            role="tab"
            data-tab="infos"
            :class="{ active: activeTab === 'infos' }"
            :aria-selected="activeTab === 'infos'"
            aria-controls="club-panel-infos"
            :tabindex="activeTab === 'infos' ? 0 : -1"
            @click="activeTab = 'infos'"
            @keydown="onClubTabKeydown"
          >
            Palmarès &amp; infos
          </button>
        </div>
      </div>

      <div v-show="activeTab === 'matchs'" :hidden="activeTab !== 'matchs'" id="club-panel-matchs" class="club-tab-panel" role="tabpanel" aria-labelledby="club-tab-matchs" tabindex="0">
        <ClubNotifications v-if="state.favorite === team.id" :team="team" />

        <div v-if="rank" class="team-metrics">
          <div class="panel"><span>CLASSEMENT</span><b>{{ rank.rank }}<small>{{ rank.rank === 1 ? 'er' : 'e' }}</small></b></div>
          <div class="panel"><span>POINTS</span><b>{{ rank.points }}</b></div>
          <div class="panel"><span>VICTOIRES</span><b>{{ rank.wins }}</b></div>
          <div class="panel"><span>DIFF. DE BUTS</span><b>{{ rank.difference > 0 ? '+' : '' }}{{ rank.difference }}</b></div>
        </div>

        <NextTeamMatch :matches="fixtures" />

        <section class="panel team-form-panel" aria-labelledby="team-form-title">
          <h2 id="team-form-title">La forme du moment</h2>
          <TeamForm :team-id="team.id" :matches="fixtures" />
          <p class="small-text muted">Ligue 1 · résultats disponibles de la saison en cours</p>
        </section>

        <section class="team-fixtures" aria-labelledby="club-upcoming-title">
          <div class="section-heading">
            <h2 id="club-upcoming-title">Les prochains rendez-vous</h2>
            <span class="muted">{{ upcoming.length }} match{{ upcoming.length > 1 ? 's' : '' }}</span>
          </div>
          <div v-if="visibleUpcoming.length" class="match-grid">
            <MatchCard v-for="match in visibleUpcoming" :key="match.id" :match="match" show-date />
          </div>
          <button
            v-if="upcoming.length > 5"
            type="button"
            class="button team-show-more"
            :aria-expanded="showAllUpcoming"
            @click="showAllUpcoming = !showAllUpcoming"
          >
            {{ showAllUpcoming ? 'Réduire les prochains matchs' : `Voir les ${upcoming.length} prochains matchs` }}
          </button>
          <div v-if="!upcoming.length" class="empty panel">
            <p>Aucun prochain match disponible pour cette équipe.</p>
          </div>
        </section>

        <section class="team-fixtures" aria-labelledby="club-results-title">
          <div class="section-heading">
            <h2 id="club-results-title">Les derniers résultats</h2>
            <span class="muted">{{ results.length }} match{{ results.length > 1 ? 's' : '' }}</span>
          </div>
          <div v-if="visibleResults.length" class="match-grid">
            <MatchCard v-for="match in visibleResults" :key="match.id" :match="match" show-date />
          </div>
          <button
            v-if="results.length > 5"
            type="button"
            class="button team-show-more"
            :aria-expanded="showAllResults"
            @click="showAllResults = !showAllResults"
          >
            {{ showAllResults ? 'Réduire les résultats' : `Voir les ${results.length} résultats` }}
          </button>
          <div v-if="!results.length" class="empty panel">
            <p>Aucun résultat disponible pour cette équipe.</p>
          </div>
        </section>
      </div>

      <div v-show="activeTab === 'effectif'" :hidden="activeTab !== 'effectif'" id="club-panel-effectif" class="club-tab-panel" role="tabpanel" aria-labelledby="club-tab-effectif" tabindex="0">
        <div v-if="loading && !result" class="loading-state panel" role="status">
          <span class="loader"></span>
          <h2>Chargement de l’effectif…</h2>
          <p>Récupération des joueurs et de la fiche du club.</p>
        </div>
        <div v-else-if="error && !result && state.mode === 'demo'" class="panel club-demo-notice" role="status">
          <Icon name="info" :size="20" />
          <div>
            <h2>Effectif indisponible en mode démonstration</h2>
            <p>En production, l’effectif complet et les fiches joueurs sont chargés automatiquement depuis le fournisseur de données.</p>
          </div>
        </div>
        <div v-else-if="error && !result" class="alert error" role="alert">
          <p>{{ error }}</p>
          <button type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="load(true)">Réessayer</button>
        </div>
        <template v-else-if="result">
          <DataFreshness :fetched-at="result.fetchedAt" :stale="result.stale" :label="result.squadSource === 'BALLDONTLIE' ? 'Effectif' : 'Fiche du club'" />
          <ClubLineup v-if="state.source === 'highlightly' && selected" :club-id="selected" :squad="result.squad" @player="activePlayer = $event" />

          <section class="panel club-squad">
            <div class="panel-title">
              <div>
                <h2>L’effectif actuel</h2>
                <p class="muted small-text">Saison {{ seasonLabel }} · {{ result.squad.length ? `${result.squad.length} joueur${result.squad.length > 1 ? 's' : ''} transmis` : 'Effectif indisponible' }}</p>
              </div>
              <span class="data-pill">{{ result.squad.length ? 'DES GARDIENS AUX ATTAQUANTS' : 'INDISPONIBLE' }}</span>
            </div>

            <div v-if="result.squadError" class="club-empty-note" role="status">
              <p>{{ result.squadError }}</p>
              <button v-if="result.squadErrorStatus !== 403" type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="load(true)">Charger l’effectif</button>
            </div>

            <section v-for="group in groups" :key="group.name" class="squad-group">
              <h3>{{ group.name }} <span>{{ group.players.length }}</span></h3>
              <div class="table-scroll">
                <table class="squad-table">
                  <caption class="sr-only">{{ group.name }} de {{ result.club.name }}</caption>
                  <thead>
                    <tr>
                      <th scope="col">N°</th>
                      <th scope="col">Joueur</th>
                      <th scope="col">Poste</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="player in group.players" :key="player.id">
                      <td><span class="shirt-number">{{ player.number ?? '—' }}</span></td>
                      <td>
                        <button type="button" class="squad-player-link" :aria-label="`Voir la fiche de ${player.name}`" @click="activePlayer = player">
                          <PlayerAvatar :photo="player.photo" :lookup="player.photoLookup" :name="player.name" />
                          <span>{{ player.name }}</span>
                          <Icon name="arrow" :size="13" />
                        </button>
                      </td>
                      <td>{{ player.position }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </section>

            <p v-if="result.squad.length" class="players-footnote">
              Effectif actuel fourni par {{ result.squadSource || 'API-Football' }}<template v-if="result.squadFetchedAt">, reçu le {{ day(result.squadFetchedAt, { year: 'numeric' }) }} à {{ time(result.squadFetchedAt) }}</template><span v-if="result.squadStale"> · Ancien effectif conservé, mise à jour indisponible</span>. Les noms peuvent être abrégés et les numéros absents sont indiqués par un tiret.
              <template v-if="result.squadSource === 'BALLDONTLIE'">Seuls les joueurs marqués actifs par le fournisseur pour cette saison sont affichés. Portraits TheSportsDB selon disponibilité ; initiales si aucun portrait fiable n’est trouvé.</template>
              <template v-else>Cette source fournit l’effectif actuel, sans garantie d’exhaustivité des inscriptions en championnat.</template>
            </p>
          </section>
        </template>
      </div>

      <div v-show="activeTab === 'infos'" :hidden="activeTab !== 'infos'" id="club-panel-infos" class="club-tab-panel" role="tabpanel" aria-labelledby="club-tab-infos" tabindex="0">
        <div v-if="loading && !result" class="loading-state panel" role="status">
          <span class="loader"></span>
          <h2>Chargement du palmarès…</h2>
          <p>Récupération de l’historique et des sources du club.</p>
        </div>
        <template v-else-if="error && !result && state.mode === 'demo'">
          <div v-if="clubInfo.founded || clubInfo.stadium || clubInfo.city" class="club-facts">
            <section class="panel">
              <Icon name="clock" :size="22" />
              <span>ANNÉE DE CRÉATION</span>
              <strong>{{ clubInfo.founded || 'Non renseignée' }}</strong>
            </section>
            <section class="panel">
              <Icon name="pin" :size="22" />
              <span>LE STADE</span>
              <strong>{{ clubInfo.stadium || 'Non renseigné' }}</strong>
            </section>
            <section class="panel">
              <Icon name="trophy" :size="22" />
              <span>VILLE</span>
              <strong>{{ clubInfo.city || 'Ligue 1' }}</strong>
            </section>
          </div>
          <div class="panel club-demo-notice" role="status">
            <Icon name="info" :size="20" />
            <div>
              <h2>Palmarès détaillé indisponible en mode démonstration</h2>
              <p>En production, le palmarès officiel et les sources historiques du club sont chargés automatiquement avec le fournisseur de données.</p>
            </div>
          </div>
        </template>
        <div v-else-if="error && !result" class="alert error" role="alert">
          <p>{{ error }}</p>
          <button type="button" class="button" :disabled="state.refreshMode === 'pause'" @click="load(true)">Réessayer</button>
        </div>
        <template v-else-if="result">
          <DataFreshness :fetched-at="result.fetchedAt" :stale="result.stale" label="Fiche du club" />

          <div class="club-facts">
            <section class="panel">
              <Icon name="clock" :size="22" />
              <span>ANNÉE DE CRÉATION</span>
              <strong>{{ result.club.founded || 'Non renseignée' }}</strong>
            </section>
            <section class="panel">
              <Icon name="pin" :size="22" />
              <span>LE STADE</span>
              <strong>{{ result.club.stadium || 'Non renseigné' }}</strong>
            </section>
            <section class="panel">
              <Icon name="trophy" :size="22" />
              <span>CHAMPIONNATS DE FRANCE</span>
              <strong>{{ result.honours.known ? result.honours.seasons.length : 'À vérifier' }}</strong>
              <small>Première division, depuis 1932</small>
            </section>
          </div>

          <section class="panel club-honours">
            <div class="panel-title">
              <h2>Les saisons du sacre</h2>
              <Icon name="trophy" :size="20" />
            </div>
            <ul v-if="result.honours.seasons.length" class="honours-seasons">
              <li v-for="season in result.honours.seasons" :key="season">
                <Icon name="trophy" :size="15" />{{ season }}
              </li>
            </ul>
            <p v-else class="club-empty-note">
              {{ result.honours.known ? 'Aucun titre de champion de France de première division à ce jour.' : 'Le palmarès de ce club reste à vérifier.' }}
            </p>
            <p class="players-footnote">
              Division 1 et Ligue 1, hors championnats de guerre.
              <a :href="result.honours.source" target="_blank" rel="noopener noreferrer">Palmarès officiel de la Ligue ↗</a>
              · vérifié le 27 octobre 2026.
            </p>
          </section>

          <p class="update-note">
            <template v-if="result.clubFetchedAt">Informations historiques du club enregistrées le {{ day(result.clubFetchedAt, { year: 'numeric' }) }}.</template>
            <template v-else>Année de création et stade affichés selon les données disponibles.</template>
            <span v-if="result.clubStale"> Dernière version disponible conservée.</span>
          </p>

          <div class="retro-toolbar panel">
            <details class="technical-details">
              <summary>Sources et mises à jour</summary>
              <p class="small-text muted">Effectif et fiches joueurs : {{ result.squadSource || 'API-Football' }}. Les informations reçues sont conservées pour limiter les demandes et restent disponibles en cas d’interruption.</p>
              <p v-if="result.squadSource === 'BALLDONTLIE'" class="small-text muted">Portraits : TheSportsDB et anciennes photos déjà associées aux joueurs. Certaines photos peuvent être absentes.</p>
              <p class="small-text muted">
                Informations du club : {{ result.clubSource || 'API-Football' }}. Les données historiques conservées sont distinctes de l’effectif actuel.<template v-if="result.club.correctionSource"> <a :href="result.club.correctionSource" target="_blank" rel="noopener noreferrer">Précision historique ou stade : source officielle ↗</a></template>
              </p>
              <p class="small-text muted">Les sources sont également présentées dans <RouterLink to="/a-propos">À propos</RouterLink>.</p>
            </details>
          </div>
        </template>
      </div>
    </template>
  </template>

  <PlayerProfile
    v-if="activePlayer && selected"
    :key="`${selected}-${activePlayer.id}`"
    :club-id="selected"
    :player="activePlayer"
    @close="activePlayer = null"
    @budget="result && (result.clubBudget = $event)"
  />
</template>
