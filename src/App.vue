<script setup>
import { onMounted, onUnmounted, computed, defineAsyncComponent, ref } from 'vue'
import { useRoute } from 'vue-router'
import { state, load, refreshManually, syncStatus, favoriteTeam, toggleTheme, syncTheme } from './state'
import { account, syncAccount } from './account'
import { needsLeagueReload, pollIntervalMs, shouldPollNow, shouldSyncAccountNow } from './refresh-cadence.js'
import Icon from './components/Icon.vue'
import TeamPicker from './components/TeamPicker.vue'
import AlertToasts from './components/AlertToasts.vue'
import { alerts } from './notifications'
import DataControls from './components/DataControls.vue'
import NavigationMenu from './components/NavigationMenu.vue'
import SiteSearch from './components/SiteSearch.vue'
import InstallInvitation from './components/InstallInvitation.vue'
const BreakUiToggle = import.meta.env.DEV ? defineAsyncComponent(() => import('./dev/BreakUiToggle.vue')) : null
const devViewKey = ref(0)
const route = useRoute()
const isInformation = computed(() => route.meta.information === true || route.meta.account === true)
const isHome = computed(() => route.path === '/')
const isRetro = computed(() => route.path === '/retro')
const isClubs = computed(() => route.path.startsWith('/clubs'))
const links = [{ to: '/', label: 'Matchs', icon: 'matches' }, { to: '/actualites', label: 'Actualités', icon: 'news' }, { to: '/classement', label: 'Classement', icon: 'table' }, { to: '/clubs', label: 'Clubs', icon: 'ball' }, { to: '/mon-equipe', label: 'Mon équipe', icon: 'heart' }, { to: '/statistiques', label: 'Statistiques', icon: 'table' }, { to: '/retro', label: 'Rétro', icon: 'clock' }]
const primaryLinks = links.filter(link => !['/retro', '/statistiques'].includes(link.to))
const mobileLinks = primaryLinks.filter(link => link.to !== '/actualites')
const seasonLabel = computed(() => state.season ? `${state.season} / ${String(state.season + 1).slice(-2)}` : 'Ligue 1')
let timer, lastCheck, lastAccountSync, lastAutomaticAttempt
let checking = false, disposed = false

function scheduleCheck() {
  if (disposed) return
  clearTimeout(timer)
  timer = setTimeout(checkUpdates, pollIntervalMs({
    mode: state.mode, matches: state.matches, nextRefreshAt: state.nextRefreshAt, now: Date.now(),
  }))
}

function canPoll() {
  return shouldPollNow({
    mode: state.mode, hidden: document.hidden, alertsEnabled: alerts.enabled, hasFavorite: Boolean(state.favorite),
  })
}

async function checkUpdates() {
  syncTheme()
  if (checking) return
  checking = true
  try {
    if (!canPoll()) return
    lastCheck = Date.now()
    if (shouldSyncAccountNow({
      mode: state.mode, hidden: document.hidden, accountEnabled: account.enabled, lastSyncAt: lastAccountSync, now: lastCheck,
    })) {
      lastAccountSync = lastCheck
      syncAccount().catch(() => {})
    }
    const status = await syncStatus()
    const now = Date.now()
    if (!disposed && canPoll() && needsLeagueReload(state, status, now, lastAutomaticAttempt)) {
      lastAutomaticAttempt = now
      await load()
    }
  } catch { /* Une erreur locale de statut ne remplace pas les données déjà affichées. */ }
  finally {
    checking = false
    scheduleCheck()
  }
}

function onVisibilityChange() {
  if (document.hidden) return
  if (Date.now() - lastCheck >= 30000) checkUpdates()
  else syncTheme()
}

onMounted(async () => {
  syncTheme()
  checking = true
  lastCheck = lastAccountSync = lastAutomaticAttempt = Date.now()
  document.addEventListener('visibilitychange', onVisibilityChange)
  syncAccount().catch(() => {})
  await load()
  checking = false
  scheduleCheck()
})
onUnmounted(() => {
  disposed = true
  clearTimeout(timer)
  document.removeEventListener('visibilitychange', onVisibilityChange)
})
</script>
<template>
  <a class="skip-link" href="#main">Aller au contenu</a>
  <div class="ambient-scene" aria-hidden="true">
    <span class="ambient-orb ambient-orb-a"></span>
    <span class="ambient-orb ambient-orb-b"></span>
    <span class="ambient-orb ambient-orb-c"></span>
  </div>
  <header class="site-header"><div class="header-inner"><RouterLink to="/" class="brand"><span class="brand-symbol" aria-hidden="true">L1</span><span>LIGUE 1 <b>LIVE<span class="brand-dot">.</span></b><span class="sr-only">, accueil</span></span></RouterLink><nav class="desktop-nav" aria-label="Navigation principale"><RouterLink v-for="link in primaryLinks" :key="link.to" :to="link.to" :class="{ active: link.to === '/' ? route.path === '/' || route.path.startsWith('/matchs/') : (link.to === '/classement' ? route.path.startsWith('/classement') : route.path === link.to || link.to === '/clubs' && isClubs) }"><Icon :name="link.icon" :size="18" />{{ link.label }}</RouterLink><SiteSearch /></nav><div class="header-actions"><RouterLink to="/actualites" class="icon-button mobile-news-link" aria-label="Actualités" title="Actualités"><Icon name="news" :size="21" /></RouterLink><span class="season-pill">{{ isRetro ? 'LES ARCHIVES' : `SAISON ${seasonLabel}` }}</span><button v-if="favoriteTeam" class="icon-button favorite-crest-button" :aria-label="`Changer mon équipe favorite : ${favoriteTeam.name}`" :title="`Mon club : ${favoriteTeam.name} · Changer de club`" @click="state.pickerOpen = true"><img v-if="favoriteTeam.logo" :src="favoriteTeam.logo" :crossorigin="favoriteTeam.logo.startsWith('https://highlightly.net/') ? 'anonymous' : undefined" width="28" height="28" decoding="async" referrerpolicy="no-referrer" alt="" /><Icon v-else name="heart" :size="24" /></button><RouterLink v-if="account.enabled" :to="account.user ? '/mon-compte' : '/connexion'" class="header-account-link" :class="{ active: route.meta.account && route.path !== '/inscription' }" :aria-label="account.user ? 'Mon compte' : 'Se connecter'"><Icon name="user" :size="17" /><span>{{ account.user ? 'Mon compte' : 'Connexion' }}</span></RouterLink><RouterLink v-if="account.enabled && !account.user" to="/inscription" class="header-signup-link" :class="{ active: route.path === '/inscription' }"><span>Créer un compte</span></RouterLink><button class="icon-button theme-button" :aria-label="state.theme === 'dark' ? 'Activer le mode clair' : 'Activer le mode sombre'" :title="state.theme === 'dark' ? 'Passer au mode clair' : 'Passer au mode sombre'" @click="toggleTheme"><Icon :name="state.theme === 'dark' ? 'sun' : 'moon'" /></button><NavigationMenu :links="links" /></div></div><span class="scroll-progress" aria-hidden="true"></span></header>
  <main id="main" class="shell" tabindex="-1">
    <div v-if="state.mode === 'demo' && !isRetro && !isInformation" class="demo-notice"><span class="notice-icon"><Icon name="info" :size="16" /></span><p><strong>Mode démonstration</strong><span> · Scores, joueurs et classement fictifs. Le scénario en direct est figé.</span></p><span class="demo-tag">DÉMO</span></div>
    <DataControls v-if="state.mode === 'api' && !isHome && !isRetro && !isClubs && !isInformation" />
    <p v-if="state.favoriteError && !state.pickerOpen" class="alert error" role="alert">{{ state.favoriteError }}</p>
    <div v-if="state.storageError" class="alert warning" role="status">{{ state.storageError }}</div>
    <div v-if="state.error && !isRetro && !isInformation" class="alert error" role="alert"><div><strong>Le chargement n’a pas abouti.</strong><p>{{ state.error }}</p></div><button class="button" :disabled="state.refreshing || state.refreshMode === 'pause'" @click="state.refreshMode === 'manual' ? refreshManually() : load()">{{ state.refreshing ? 'Chargement…' : 'Réessayer' }}</button></div>
    <div v-if="state.loading && !isRetro && !isInformation" class="loading-state initial-loading-state" role="status"><span class="loader"></span><h1>On prépare le terrain…</h1><p>Chargement des rencontres et du classement.</p></div>
    <div v-else-if="state.mode || isRetro || isInformation" class="route-stage">
      <RouterView :key="BreakUiToggle ? devViewKey : undefined" />
    </div>
    <div v-else-if="state.error" class="empty panel"><Icon name="ball" :size="44" /><h1>Les données ne sont pas encore accessibles</h1><p>Vérifiez la clé et la saison dans le fichier .env du serveur. Aucune donnée fictive ne remplace silencieusement l’API.</p></div>
    <footer class="site-footer"><span class="league-footer-mark" role="img" aria-label="Logo de la Ligue 1"></span><RouterLink to="/" class="footer-brand">LIGUE 1 LIVE<span>·</span></RouterLink><p>Le championnat, au plus près.</p><span>{{ route.path === '/actualites' ? 'Actualités : Maxifoot · Projet indépendant' : isClubs ? 'Palmarès : LFP · Projet indépendant' : isRetro ? 'Archives : API-Football · Projet indépendant' : state.mode === 'demo' ? 'Démonstration · Projet indépendant' : `Données : ${state.source === 'highlightly' ? 'Highlightly' : 'API-Football'} · Projet indépendant` }}</span><nav class="footer-links" aria-label="Informations sur le site"><RouterLink to="/a-propos">À propos</RouterLink><span aria-hidden="true">·</span><RouterLink to="/contact">Contact</RouterLink></nav></footer>
  </main>
  <nav class="mobile-nav" aria-label="Navigation mobile"><RouterLink v-for="link in mobileLinks" :key="link.to" :to="link.to" :class="{ active: link.to === '/' ? route.path === '/' || route.path.startsWith('/matchs/') : (link.to === '/classement' ? route.path.startsWith('/classement') : route.path === link.to || link.to === '/clubs' && isClubs) }"><Icon :name="link.icon" :size="21" /><span>{{ link.label }}</span></RouterLink><SiteSearch mobile /></nav>
  <TeamPicker /><AlertToasts />
  <InstallInvitation />
  <BreakUiToggle v-if="BreakUiToggle" @remount="devViewKey++" />
</template>

<style scoped>
@media (min-width: 601px) and (max-width: 1180px) {
  .site-header { height: 124px; }
  .site-header .header-inner { flex-wrap: wrap; align-content: center; gap: 0 14px; }
  .site-header .header-actions { margin-left: auto; }
  .site-header .desktop-nav { display: flex; order: 3; flex: 1 0 100%; align-self: auto; justify-content: center; gap: 22px; height: 46px; }
  .mobile-nav { display: none; }
}
</style>
