import { isLive } from './football.js'

const minute = 60000

export function pollIntervalMs({ mode, matches = [], nextRefreshAt, now }) {
  // En démo, seule l'heure du thème reste à vérifier.
  if (mode === 'demo' || (nextRefreshAt != null && nextRefreshAt <= now + minute)) return minute
  const active = matches.some(match => {
    if (isLive(match)) return true
    const kickoff = new Date(match.date).getTime()
    return kickoff >= now && kickoff <= now + 15 * minute
  })
  return active ? minute : 5 * minute
}

export function shouldPollNow({ mode, hidden, alertsEnabled, hasFavorite }) {
  return mode !== 'demo' && (!hidden || Boolean(alertsEnabled && hasFavorite))
}

export function shouldSyncAccountNow({ mode, hidden, accountEnabled, lastSyncAt, now }) {
  return accountEnabled !== false && mode !== 'demo' && !hidden &&
    (lastSyncAt == null || now - lastSyncAt >= 5 * minute)
}
