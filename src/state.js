import { reactive, computed, watch } from 'vue'
import { account, accountRequest } from './account.js'
import { themeAt } from './theme.js'
import { liveStatuses, finishedStatuses, isLive, isFinished } from './football.js'
import { observeMatches, resetAlertBaseline } from './notifications.js'
export { liveStatuses, finishedStatuses, isLive, isFinished }
function read(key, fallback) { try { return localStorage.getItem(key) || fallback } catch { return fallback } }
export const state = reactive({
  mode: null, source: null, season: null, teams: [], standings: [], matches: [], fetchedAt: null, stale: false, matchesFetchedAt: null, matchesRevision: null, standingsFetchedAt: null, matchesStale: false, standingsStale: false, refreshNotice: '',
  refreshMode: 'auto', manualRefresh: null, budget: null, nextRefreshAt: null, controlReady: false, refreshSerial: 0,
  matchFilters: { filter: 'all', round: null, selectedTeam: '', followCurrentRound: true },
  loading: true, refreshing: false, error: '', favorite: null, favoriteSaving: false, favoriteError: '', favoriteCandidate: null,
  themePreference: ['light', 'dark'].includes(read('l1-theme', 'auto')) ? read('l1-theme', 'auto') : 'auto',
  theme: document.documentElement.dataset.theme || themeAt(read('l1-theme', 'auto')), pickerOpen: false, storageError: '',
})
export const favoriteTeam = computed(() => state.teams.find(t => t.id === state.favorite))
function syncFavorite() {
  if (!account.ready) return false
  const primary = account.user && account.following.teams.find(t => t.id === account.following.primaryTeamId)
  const next = account.enabled !== false
    ? account.following.source === state.source ? primary?.providerId || null : null
    : read('l1-favorite-source', 'api-football') === state.source ? Number(read('l1-favorite', '0')) || null : null
  if (next !== state.favorite) {
    state.favorite = next
    resetAlertBaseline(next, state.matches)
    return true
  }
  return false
}
watch(() => [account.ready, account.enabled, account.user?.id, account.following, state.source], ([ready], oldValues) => {
  const becameReady = Boolean(ready) && !(oldValues?.[0])
  const changed = syncFavorite()
  if (ready && state.mode && state.matches.length && !state.loading && (changed || becameReady)) {
    observeMatches(state.matches, state.favorite, state.mode, state.matchesStale).catch(() => {})
  }
})
watch(() => account.user?.id, () => { state.pickerOpen = false; state.favoriteCandidate = null; state.manualRefresh = null; state.refreshNotice = '' })
export async function chooseFavorite(id, { remindersEnabled } = {}) {
  if (state.favoriteSaving) return
  state.favoriteError = ''
  if (account.enabled !== false) {
    if (!account.user) { state.favoriteCandidate = id || null; state.pickerOpen = true; return }
    const followed = account.following.source === state.source && account.following.teams.some(team => team.providerId === id)
    if (id && !followed && account.following.remindersAvailable && remindersEnabled === undefined) {
      state.favoriteCandidate = id; state.pickerOpen = true; return
    }
    state.favoriteSaving = true
    try { await accountRequest('/primary-team', { method: 'PUT', body: { team_id: id || null, ...(!followed && id && remindersEnabled !== undefined ? { reminders_enabled: remindersEnabled } : {}) } }); state.pickerOpen = false }
    catch (error) { state.favoriteError = error.message }
    finally { state.favoriteSaving = false }
    return
  }
  if (!account.ready) { state.pickerOpen = true; return }
  state.favorite = id; persist('l1-favorite', id || ''); persist('l1-favorite-source', state.source || 'demo'); state.pickerOpen = false; resetAlertBaseline(id, state.matches)
}
function persist(key, value) { try { localStorage.setItem(key, String(value)) } catch { state.storageError = 'Le navigateur ne permet pas de mémoriser vos préférences. Elles restent actives pendant cette visite.' } }
export function syncTheme() {
  state.theme = themeAt(state.themePreference)
  if (typeof document !== 'undefined') {
    document.documentElement.dataset.theme = state.theme
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', state.theme === 'dark' ? '#080d16' : '#f4f3ef')
  }
}
export function setTheme(value) { state.themePreference = ['light', 'dark'].includes(value) ? value : 'auto'; persist('l1-theme', state.themePreference); syncTheme() }
export function toggleTheme() {
  const next = state.theme === 'dark' ? 'light' : 'dark'
  if (
    typeof document !== 'undefined' &&
    typeof window !== 'undefined' &&
    typeof document.startViewTransition === 'function' &&
    !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  ) {
    const transition = document.startViewTransition(() => setTheme(next))
    transition?.ready?.catch(() => {})
    transition?.finished?.catch(() => {})
    transition?.updateCallbackDone?.catch(() => {})
    return
  }
  setTheme(next)
}
export async function api(path, { manual = false, method = 'GET', body } = {}) {
  let data
  if (manual) {
    if (account.enabled !== false && !account.user) throw new Error('Connectez-vous pour actualiser les données.')
    if (account.enabled === false && !state.manualRefresh) await syncManualRefresh()
    const [resource, query] = path.slice('/api/'.length).split('?')
    try {
      const response = await api(account.enabled ? '/api/account/refresh' : '/api/refresh', {
        method: 'POST', body: { ...Object.fromEntries(new URLSearchParams(query)), resource },
      })
      state.manualRefresh = response.manualRefresh
      return response
    } catch (error) {
      await syncManualRefresh().catch(() => {})
      throw error
    }
  }
  if (path.startsWith('/api/account/')) {
    data = await accountRequest(path.slice('/api/account'.length), { method, body, timeoutMs: 90000 })
  } else {
    const response = await fetch(path, { method, signal: AbortSignal.timeout(90000), headers: { ...(body ? { 'Content-Type': 'application/json' } : {}) }, ...(body ? { body: JSON.stringify(body) } : {}) })
    try { data = await response.json() } catch { throw new Error('Le serveur ne répond pas correctement. Vérifiez qu’il est démarré.') }
    if (!response.ok) throw new Error(data.error || 'Impossible de charger les données.')
  }
  if (data.refreshMode) { state.refreshMode = data.refreshMode; state.budget = data.budget; state.nextRefreshAt = data.nextRefreshAt; state.controlReady = true }
  return data
}
export async function syncManualRefresh() {
  if (account.enabled !== false && !account.user) { state.manualRefresh = null; return }
  const data = await api(account.enabled ? '/api/account/refresh' : '/api/refresh')
  state.manualRefresh = data.manualRefresh
}
function applyResults(fixtures, overview) {
  Object.assign(state, {
    teams: overview.teams, standings: overview.standings, matches: fixtures.matches,
    mode: overview.mode, source: overview.source || fixtures.source || state.source, season: overview.season,
    fetchedAt: Math.min(overview.fetchedAt, fixtures.fetchedAt), stale: overview.stale || fixtures.stale,
    matchesFetchedAt: fixtures.fetchedAt, matchesRevision: fixtures.revision ?? null, standingsFetchedAt: overview.fetchedAt,
    matchesStale: fixtures.stale, standingsStale: overview.stale,
  })
  syncFavorite()
  if (account.ready) {
    observeMatches(fixtures.matches, state.favorite, state.mode, fixtures.stale).catch(() => {})
  }
}
export function refreshManually() {
  if (pending) return pending
  if (account.enabled !== false && !account.user) { state.pickerOpen = true; return Promise.resolve() }
  const previousMatches = state.matchesFetchedAt, previousStandings = state.standingsFetchedAt
  state.refreshing = true; state.error = ''; state.refreshNotice = ''
  pending = (async () => {
    if (account.enabled === false && !state.manualRefresh) await syncManualRefresh()
    const data = await api(account.enabled ? '/api/account/refresh' : '/api/refresh', { method: 'POST', body: {} })
    state.manualRefresh = data.manualRefresh
    applyResults(data.fixtures, { ...data, ...data.overview })
    const updated = [state.matchesFetchedAt > previousMatches ? 'calendrier et scores' : null, state.standingsFetchedAt > previousStandings ? 'classement' : null].filter(Boolean)
    const checkedAt = time(Date.now()).replace(':', ' h ')
    state.refreshNotice = state.stale
      ? `Vérifié à ${checkedAt} · Mise à jour incomplète : certaines données déjà reçues ont été conservées.`
      : !updated.length
        ? `Vérifié à ${checkedAt} · Données inchangées. Le cache partagé limite les appels au fournisseur.`
        : `Vérifié à ${checkedAt} · Données plus récentes reçues : ${updated.join(', ')}.`
  })().catch(error => { state.error = error.message }).finally(async () => {
    try { await syncManualRefresh() } catch { /* Le serveur reste responsable de la limite. */ }
    state.loading = false; state.refreshing = false; state.refreshSerial++; pending = null
  })
  return pending
}
let pending
export function load() {
  if (pending) return pending
  state.refreshing = true; state.error = ''; state.refreshNotice = ''
  pending = (async () => {
    const data = await api('/api/bootstrap')
    applyResults(data.fixtures, { ...data, ...data.overview })
  })().catch(async error => {
    state.error = error.name === 'TimeoutError' ? 'Le chargement a pris trop de temps. Vous pouvez réessayer.' : error.message
    if (state.mode === null) {
      const status = await syncStatus().catch(() => null)
      if (status) Object.assign(state, { mode: status.mode, source: status.source, season: status.season })
    }
  }).finally(() => {
    state.loading = false; state.refreshing = false; state.refreshSerial++; pending = null
  })
  return pending
}
export function syncStatus() {
  return api('/api/status')
}
export const isUpcoming = match => ['NS', 'TBD', 'PST'].includes(match.status)
export function statusLabel(match) {
  if (match.status === 'HT') return 'Mi-temps'
  if (isLive(match)) return match.elapsed ? `${match.elapsed}′` : 'En cours'
  if (isFinished(match)) return 'Terminé'
  return ({ PST: 'Reporté', CANC: 'Annulé', ABD: 'Abandonné', SUSP: 'Suspendu', TBD: 'À confirmer' })[match.status] || time(match.date)
}
export function time(date) { return new Date(date).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Paris' }) }
export function day(date, options = {}) { return new Date(date).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', timeZone: 'Europe/Paris', ...options }) }
export function dateKey(date) { return new Date(date).toLocaleDateString('en-CA', { timeZone: 'Europe/Paris' }) }
export const currentRound = computed(() => {
  const live = state.matches.find(isLive)
  const next = [...state.matches].filter(isUpcoming).sort((a, b) => new Date(a.date) - new Date(b.date))[0]
  const last = [...state.matches].filter(isFinished).sort((a, b) => new Date(b.date) - new Date(a.date))[0]
  return (live || next || last)?.round || 1
})
