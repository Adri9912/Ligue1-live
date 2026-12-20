import { isLive } from './football.js'

const minute = 60000

export function pollIntervalMs({ mode, matches = [], nextRefreshAt, now }) {
  if (mode === 'demo') return minute
  if (nextRefreshAt != null && nextRefreshAt <= now + minute) return minute
  const active = matches.some(match => {
    if (isLive(match)) return true
    const kickoff = new Date(match.date).getTime()
    return kickoff >= now && kickoff <= now + 15 * minute
  })
  return active ? minute : 5 * minute
}

export function shouldPollNow({ mode, hidden, alertsEnabled, hasFavorite }) {
  return !hidden || (mode !== 'demo' && Boolean(alertsEnabled && hasFavorite))
}

export function needsLeagueReload(loaded, status, now, lastAutomaticAttempt) {
  if (loaded.mode !== status.mode || loaded.source !== status.source || loaded.season !== status.season) return true
  if (status.mode !== 'api') return false

  const newerFixtures = status.matchesRevision != null && status.matchesRevision !== loaded.matchesRevision
  const newerStandings = status.standingsFetchedAt != null && status.standingsFetchedAt > loaded.standingsFetchedAt
  const refreshDue = status.refreshMode === 'auto' && status.nextRefreshAt != null &&
    now >= status.nextRefreshAt && now - lastAutomaticAttempt >= 10 * minute
  return newerFixtures || newerStandings || refreshDue
}

export function shouldSyncAccountNow({ mode, hidden, accountEnabled, lastSyncAt, now }) {
  return accountEnabled !== false && mode !== 'demo' && !hidden &&
    (lastSyncAt == null || now - lastSyncAt >= 5 * minute)
}
