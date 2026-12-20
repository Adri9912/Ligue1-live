<script setup>
import { computed, ref, reactive, watch, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import { state, day, time, isLive, api } from '../state'
import { clubPath } from '../slugs.js'
import { splitStandings, playerInitials } from '../football'
import { useSlidingIndicator } from '../useMotionEffects.js'
import StandingsTable from '../components/StandingsTable.vue'
import Badge from '../components/Badge.vue'
import ClubLeaders from '../components/ClubLeaders.vue'
import Icon from '../components/Icon.vue'
const route = useRoute(), projection = ref(true), venue = ref('all'), venueTabsRef = ref(null)
const venueOptions = [['all', 'Général'], ['home', 'Domicile'], ['away', 'Extérieur']]
const kind = computed(() => route.params.kind || 'equipes')
const isPlayers = computed(() => ['buteurs', 'passeurs'].includes(kind.value))
const isTeamMetric = computed(() => ['attaques', 'defenses'].includes(kind.value))
const scorerTab = computed(() => kind.value === 'buteurs')
const liveMatches = computed(() => state.matches.filter(isLive))
const projected = computed(() => projection.value && liveMatches.value.length > 0)
const rows = computed(() => splitStandings(state.standings, state.matches, venue.value, { includeLive: projected.value }))
const standingsBadgeLabel = computed(() => {
  if (venue.value === 'all') {
    return projected.value
      ? (state.mode === 'demo' ? 'DIRECT SIMULÉ' : 'PROVISOIRE')
      : (state.mode === 'demo' ? 'CLASSEMENT FICTIF' : 'CLASSEMENT PUBLIÉ')
  }
  const prefix = venue.value === 'home' ? 'DOMICILE' : 'EXTÉRIEUR'
  return projected.value
    ? (state.mode === 'demo' ? `${prefix} SIMULÉ` : `${prefix} PROVISOIRE`)
    : (state.mode === 'demo' ? `${prefix} FICTIF` : `CLASSEMENT ${prefix}`)
})
const standingsUpdatedAt = computed(() => venue.value === 'all' ? (state.standingsFetchedAt ?? state.fetchedAt) : (state.matchesFetchedAt ?? state.fetchedAt))
useSlidingIndicator(venueTabsRef, 'button.active', () => [venueTabsRef.value, venue.value, kind.value])
const playerCache = reactive({ buteurs: null, passeurs: null })
const players = computed(() => playerCache[kind.value]?.players || [])
const playerMeta = computed(() => playerCache[kind.value])
const loading = ref(false), error = ref('')
let version = 0
async function loadPlayers(force = false, manual = false) {
  const tab = kind.value, requestVersion = ++version
  error.value = ''
  if (!isPlayers.value) { loading.value = false; return }
  if (playerCache[tab] && !force) { loading.value = false; return }
  loading.value = true
  try {
    const data = await api(`/api/players/${tab === 'buteurs' ? 'scorers' : 'assists'}`, { manual })
    if (data.mode !== state.mode || data.season !== state.season) throw new Error('La source a changé. Actualisez la page pour afficher des données cohérentes.')
    playerCache[tab] = data
  } catch (e) { if (requestVersion === version) error.value = e.message }
  finally { if (requestVersion === version) loading.value = false }
}
watch(kind, () => loadPlayers(), { immediate: true })
watch(() => state.refreshSerial, () => loadPlayers(true))
onUnmounted(() => version++)
const zones = [
  ['champions', '1–3', 'Ligue des champions'], ['champions-qualifier', '4', 'Qualifications LDC'],
  ['europa', '5', 'Ligue Europa'], ['conference', '6', 'Barrages de Ligue Conference'],
  ['playoff', '16', 'Barrage de maintien'], ['relegation', '17–18', 'Relégation en Ligue 2'],
]
</script>
<template>
  <div class="page-heading"><h1>Le classement<span class="heading-dot">.</span></h1><p>{{ state.source === 'highlightly' ? 'Classement général, meilleures attaques et défenses de Ligue 1.' : 'Les équipes, les buteurs et les passeurs qui font le championnat.' }}</p></div>
  <nav class="standings-subnav ranking-tabs" aria-label="Classements de Ligue 1"><RouterLink to="/classement" :class="{ active: kind === 'equipes' }"><Icon name="table" :size="16" />Classement</RouterLink><RouterLink to="/classement/attaques" :class="{ active: kind === 'attaques' }">Meilleures attaques</RouterLink><RouterLink to="/classement/defenses" :class="{ active: kind === 'defenses' }">Meilleures défenses</RouterLink><RouterLink v-if="state.source !== 'highlightly' || isPlayers" to="/classement/buteurs" :class="{ active: kind === 'buteurs' }"><Icon name="ball" :size="16" />Buteurs<small v-if="state.source === 'highlightly'" class="coming-soon-badge">À venir</small></RouterLink><RouterLink v-if="state.source !== 'highlightly' || isPlayers" to="/classement/passeurs" :class="{ active: kind === 'passeurs' }"><Icon name="assist" :size="16" />Passeurs<small v-if="state.source === 'highlightly'" class="coming-soon-badge">À venir</small></RouterLink></nav>
  <template v-if="!isPlayers && !isTeamMetric">
    <section class="panel"><div class="panel-title"><div class="flex items-center gap-3"><span class="league-mark dark-mark">L1</span><div><h2>Ligue 1</h2><p class="muted small-text">Saison {{ state.season }}–{{ state.season + 1 }} · {{ rows.length }} équipe{{ rows.length > 1 ? 's' : '' }}</p></div></div><span v-if="projected" class="ranking-live"><span class="live-dot"></span>{{ standingsBadgeLabel }}</span><span v-else class="data-pill">{{ standingsBadgeLabel }}</span></div>
      <div class="venue-tabs-bar">
        <div ref="venueTabsRef" class="venue-tabs" role="group" aria-label="Filtrer par lieu">
          <span class="sliding-pill venue-tabs-pill" aria-hidden="true"></span>
          <button v-for="[value, label] in venueOptions" :key="value" type="button" :class="{ active: venue === value }" :aria-pressed="venue === value" @click="venue = value">{{ label }}</button>
        </div>
        <p v-if="venue !== 'all'" class="venue-note"><Icon name="info" :size="14" /><span>Classement {{ venue === 'home' ? 'domicile' : 'extérieur' }} et forme associée calculés à partir des matchs disponibles de la saison.</span></p>
      </div>
      <div v-if="liveMatches.length" class="projection-toolbar"><div><strong>{{ liveMatches.length }} match{{ liveMatches.length > 1 ? 's' : '' }} en cours</strong><p>Projection selon les derniers scores reçus.</p></div><div class="segmented" role="group" aria-label="Type de classement"><button :class="{ active: projection }" :aria-pressed="projection" @click="projection = true">En direct</button><button :class="{ active: !projection }" :aria-pressed="!projection" @click="projection = false">{{ state.mode === 'demo' ? 'Hors direct' : 'Publié' }}</button></div></div>
      <p class="table-hint">Faites glisser le tableau pour voir toutes les statistiques.</p><StandingsTable :rows="rows" :provisional="projected" :venue="venue" /><div v-if="!rows.length" class="empty"><p>Le classement de cette saison n’est pas encore disponible.</p></div>
    </section>
    <div v-if="venue === 'all'" class="ranking-legend" aria-label="Légende des zones du classement"><span v-for="[zone, position, label] in zones" :key="zone"><i :class="zone" aria-hidden="true"></i><b>{{ position }}</b>{{ label }}</span></div>
    <p v-if="venue === 'all'" class="ranking-disclaimer">Repères indicatifs pour une Ligue 1 à 18 clubs. Les places européennes dépendent notamment de la Coupe de France et des règles UEFA. <a href="https://ligue1.com/fr/articles/l1_article_2443-course-a-l-europe-le-suspense-est-total" target="_blank" rel="noopener noreferrer">Comprendre les places européennes ↗</a></p>
    <p v-if="projected" class="projection-note"><Icon name="info" :size="15" />Simulation si les scores actuels devenaient définitifs, calculée à partir des matchs reçus. Elle ne tient pas compte des éventuelles sanctions administratives ou des départages avancés. Le classement publié reste la référence.</p>
    <div class="table-explainer"><span><b>MJ</b> Matchs joués</span><span><b>V / N / D</b> Victoires / Nuls / Défaites</span><span><b>BP / BC</b> Buts pour / contre</span><span><b>Diff.</b> Différence de buts</span><span v-if="projected && venue === 'all'"><b>↗ / ↘</b> Évolution par rapport au classement publié</span></div>
    <p class="update-note"><Icon name="info" :size="14" />{{ state.mode === 'demo' ? 'Ce classement illustre l’interface et ne représente pas la saison réelle.' : `${venue === 'all' ? 'Dernières données reçues' : 'Dernières données de matchs reçues'} : ${day(standingsUpdatedAt)} à ${time(standingsUpdatedAt)}. Actualisation selon le mode choisi et le quota disponible.` }}</p>
    <div class="club-leaders-grid"><ClubLeaders kind="attack" /><ClubLeaders kind="defense" /></div><RouterLink to="/statistiques" class="text-button">Toutes les statistiques <Icon name="arrow" :size="16" /></RouterLink>
  </template>
  <section v-else-if="isTeamMetric" class="team-metric-ranking"><ClubLeaders :kind="kind === 'attaques' ? 'attack' : 'defense'" :limit="18" /><p class="update-note">Totaux transmis dans le classement publié. Les équipes peuvent avoir disputé un nombre différent de matchs.</p></section>
  <section v-else class="panel players-panel"><div class="panel-title"><div class="flex items-center gap-3"><span class="player-heading-icon"><Icon :name="scorerTab ? 'ball' : 'assist'" :size="22" /></span><div><h2>{{ scorerTab ? 'Meilleurs buteurs' : 'Meilleurs passeurs' }}</h2><p class="muted small-text">Ligue 1 · Saison {{ state.season }}–{{ state.season + 1 }}</p></div></div><span class="data-pill">{{ playerMeta?.unavailable ? 'À VENIR' : state.mode === 'demo' ? 'JOUEURS FICTIFS' : 'SAISON EN COURS' }}</span></div>
    <div v-if="loading" class="loading-state" role="status"><span class="loader"></span><p>Chargement des joueurs…</p></div>
    <div v-else-if="error" class="alert error" role="alert"><p>{{ error }}</p><button class="button" @click="loadPlayers(true, true)" :disabled="state.refreshMode === 'pause'">Réessayer</button></div>
    <template v-else><p v-if="playerMeta?.stale" class="alert warning">Données en cache, mise à jour le {{ day(playerMeta.fetchedAt) }} à {{ time(playerMeta.fetchedAt) }}.</p><button v-if="playerMeta?.stale && state.refreshMode === 'manual'" type="button" class="button" @click="loadPlayers(true, true)">Actualiser ce classement</button><div class="table-scroll"><table v-if="players.length" class="players-table"><caption class="sr-only">{{ scorerTab ? 'Meilleurs buteurs' : 'Meilleurs passeurs' }}{{ state.mode === 'demo' ? ' — données fictives' : '' }}</caption><thead><tr><th scope="col">#</th><th scope="col">Joueur</th><th scope="col">Club</th><th scope="col">{{ scorerTab ? 'Buts' : 'Passes' }}</th></tr></thead><tbody><tr v-for="(player, i) in players" :key="player.id"><td class="player-rank"><span :class="{ podium: i < 3 }">{{ i + 1 }}</span></td><td><div class="player-name"><span class="player-avatar">{{ playerInitials(player.name) || '?' }}</span><span><strong>{{ player.name }}</strong><RouterLink :to="clubPath(player.team)" class="mobile-player-team">{{ player.team.name }}</RouterLink></span></div></td><td><RouterLink :to="clubPath(player.team)" class="table-team"><Badge :team="player.team" size="small" /><span>{{ player.team.name }}</span></RouterLink></td><td class="player-value">{{ scorerTab ? player.goals : player.assists }}</td></tr></tbody></table><div v-else class="empty"><Icon name="info" :size="32" /><h3>{{ playerMeta?.unavailable ? 'À venir' : 'Classement des joueurs indisponible' }}</h3><p>{{ playerMeta?.unavailable ? `Le classement des meilleurs ${scorerTab ? 'buteurs' : 'passeurs'} de Ligue 1 est en préparation.` : 'Le fournisseur ne transmet pas encore ces données pour cette saison ou cette offre.' }}</p></div></div><p v-if="!playerMeta?.unavailable" class="players-footnote">{{ state.mode === 'demo' ? 'Tous les joueurs et leurs statistiques sont fictifs.' : (state.source === 'highlightly' ? 'Données de saison : Highlightly. Classements joueurs indisponibles.' : 'Données fournies par API-Football, conservées en cache jusqu’au lendemain pour économiser les appels.') }}</p></template>
  </section>
</template>
