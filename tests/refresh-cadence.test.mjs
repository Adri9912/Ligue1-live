import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { needsLeagueReload, pollIntervalMs, shouldPollNow, shouldSyncAccountNow } from '../src/refresh-cadence.js'

const now = Date.parse('2026-10-30T18:00:00Z')
const visible = { mode: 'api', hidden: false, now }
const minute = 60000

test('cadence : direct, coup d’envoi dans le quart d’heure et échéance serveur', () => {
  const interval = options => pollIntervalMs({ ...visible, ...options })
  const kickoff = offset => ({ status: 'NS', date: new Date(now + offset).toISOString() })
  assert.equal(interval({ matches: [], nextRefreshAt: null }), 5 * minute)
  assert.equal(interval({ matches: [{ status: 'FT' }, { status: 'HT' }] }), minute)
  assert.equal(interval({ matches: [kickoff(-1), kickoff(15 * minute + 1)] }), 5 * minute)
  for (const offset of [0, minute, 15 * minute]) {
    assert.equal(interval({ matches: [kickoff(offset)] }), minute)
  }
  for (const offset of [-1, 0, minute]) {
    assert.equal(interval({ nextRefreshAt: now + offset }), minute)
  }
  assert.equal(interval({ nextRefreshAt: now + minute + 1 }), 5 * minute)
})

test('cadence : une démo visible vérifie le retour de la source réelle', () => {
  const demo = { ...visible, mode: 'demo', accountEnabled: true, alertsEnabled: true, hasFavorite: true }
  assert.equal(pollIntervalMs(demo), minute)
  assert.equal(shouldPollNow(demo), true)
  assert.equal(shouldPollNow({ ...demo, hidden: true }), false)
  assert.equal(shouldSyncAccountNow(demo), false)
})

test('recharge le cache partagé et change de source sans attendre la prochaine échéance fournisseur', () => {
  const identity = { mode: 'api', source: 'highlightly', season: 2026 }
  const loaded = { ...identity, matchesRevision: 'A', standingsFetchedAt: now - minute }
  const status = { ...loaded, refreshMode: 'auto', nextRefreshAt: now + 5 * minute }

  assert.equal(needsLeagueReload(loaded, status, now, now), false)
  assert.equal(needsLeagueReload(loaded, { ...status, matchesRevision: 'B' }, now, now), true)
  assert.equal(needsLeagueReload(loaded, { ...status, standingsFetchedAt: now }, now, now), true)
  assert.equal(needsLeagueReload(loaded, { ...status, nextRefreshAt: now }, now, now - 10 * minute), true)
  assert.equal(needsLeagueReload(loaded, { ...status, nextRefreshAt: now }, now, now - minute), false)

  const demo = { ...status, mode: 'demo', source: 'demo', matchesRevision: null, standingsFetchedAt: null }
  assert.equal(needsLeagueReload(loaded, demo, now, now), true)
  assert.equal(needsLeagueReload(demo, status, now, now), true)
  assert.equal(needsLeagueReload(demo, demo, now, now), false)
})

test('cadence : onglet masqué, seules les alertes avec favori justifient un appel', () => {
  assert.equal(shouldPollNow(visible), true)
  assert.equal(shouldPollNow({ ...visible, mode: null }), true)
  for (const alertsEnabled of [true, false]) {
    for (const hasFavorite of [true, false]) {
      const hidden = { ...visible, hidden: true, alertsEnabled, hasFavorite }
      assert.equal(shouldPollNow(hidden), alertsEnabled && hasFavorite)
      assert.equal(shouldSyncAccountNow(hidden), false)
    }
  }
})

test('cadence : session active, visible et espacée de cinq minutes', () => {
  const account = { ...visible, accountEnabled: true }
  assert.equal(shouldSyncAccountNow(account), true)
  assert.equal(shouldSyncAccountNow({ ...account, accountEnabled: false }), false)
  assert.equal(shouldSyncAccountNow({ ...account, lastSyncAt: now - 5 * minute + 1 }), false)
  assert.equal(shouldSyncAccountNow({ ...account, lastSyncAt: now - 5 * minute }), true)
  assert.equal(shouldSyncAccountNow({ ...account, lastSyncAt: now - 6 * minute }), true)
})

test('notifications : le clic accepte uniquement les chemins de match locaux, avec ou sans slug', async () => {
  const origin = 'https://ligue1.test'
  const handlers = {}
  const self = {
    location: { origin },
    addEventListener: (name, handler) => { handlers[name] = handler },
    clients: { matchAll: async () => [], openWindow: url => url },
  }
  runInNewContext(readFileSync(new URL('../public/notifications-sw.js', import.meta.url), 'utf8'), { self, URL })
  function click(url) {
    let result
    handlers.notificationclick({
      notification: { close() {}, data: { url } },
      waitUntil(promise) { result = promise },
    })
    return result
  }
  for (const path of ['/matchs/9001', '/matchs/olympique-de-marseille-paris-saint-germain-9001']) {
    assert.equal(await click(path), origin + path)
  }
  for (const path of [undefined, ['/matchs/9001'], 'https://autre.test/matchs/1', '//autre.test/matchs/1',
    '/matchs/om-psg', '/matchs/../1', '/matchs/OM-1', '/matchs/1/', '/matchs/1?url=autre', '/matchs/1#but']) {
    assert.equal(await click(path), origin + '/mon-equipe')
  }
})

test('manifest : icônes standard et adaptatives distinctes, couleurs et raccourcis français', () => {
  const manifest = JSON.parse(readFileSync(new URL('../public/manifest.webmanifest', import.meta.url), 'utf8'))
  assert.equal(manifest.theme_color, '#080d16')
  assert.equal(manifest.background_color, '#080d16')
  assert.deepEqual(manifest.categories, ['sports', 'news'])
  assert.deepEqual(manifest.shortcuts.map(({ name, url }) => [name, url]), [
    ['Matchs', '/'], ['Classement', '/classement'], ['Clubs', '/clubs'],
  ])
  assert.ok(manifest.icons.every(icon => ['any', 'maskable'].includes(icon.purpose)))
  const paths = purpose => manifest.icons.filter(icon => icon.purpose === purpose).map(icon => icon.src).sort()
  assert.deepEqual(paths('any'), ['/icons/icon-192.png', '/icons/icon-512.png', '/icons/icon.svg'])
  assert.deepEqual(paths('maskable'), ['/icons/icon-maskable-192.png', '/icons/icon-maskable-512.png'])
})

test('chargement : repli en pause, appel atomique /api/bootstrap et alerte favori préservée avec Web Locks', async t => {
  await import('vue')
  const calls = []
  const meta = { mode: 'api', season: 2026, source: 'highlightly', refreshMode: 'pause' }
  let paused = true
  let matchStatus = 'NS'
  const store = { 'l1-favorite': '81', 'l1-favorite-source': 'highlightly' }
  let lockChain = Promise.resolve()
  const globals = {
    window: { isSecureContext: false },
    document: { documentElement: { dataset: {} } },
    navigator: {
      locks: {
        request: (_name, fn) => {
          lockChain = lockChain.then(() => new Promise(resolve => setTimeout(resolve, 10))).then(fn)
          return lockChain
        },
      },
    },
    localStorage: {
      getItem: key => store[key] ?? null,
      setItem: (key, val) => { store[key] = String(val) },
    },
    fetch: async (path, { headers }) => {
      calls.push([path, headers['x-l1-manual-refresh']])
      if (path === '/api/status') return Response.json(meta)
      if (paused) return Response.json({ error: 'En pause' }, { status: 409 })
      if (path === '/api/bootstrap') {
        const matches = [{
          id: 9001, status: matchStatus, homeGoals: 0, awayGoals: 0, date: '2026-10-30T19:00:00Z',
          home: { id: 81, name: 'OM', code: 'OM' }, away: { id: 85, name: 'PSG', code: 'PSG' },
        }]
        return Response.json({
          ...meta,
          refreshMode: 'auto',
          fixtures: { matches, fetchedAt: now, stale: false },
          overview: { teams: [], standings: [], fetchedAt: now, stale: false },
        })
      }
      return Response.json({ error: 'Route inattendue' }, { status: 404 })
    },
  }
  for (const [name, value] of Object.entries(globals)) {
    const saved = Object.getOwnPropertyDescriptor(globalThis, name)
    t.after(() => {
      if (saved) Object.defineProperty(globalThis, name, saved)
      else delete globalThis[name]
    })
    Object.defineProperty(globalThis, name, { configurable: true, value })
  }

  const { account } = await import('../src/account.js')
  const { alerts, resetAlertBaseline } = await import('../src/notifications.js')
  account.enabled = false
  account.ready = false
  alerts.enabled = true
  alerts.start = true

  const { state, load } = await import('../src/state.js')
  await load()
  assert.deepEqual(calls.map(([path]) => path), ['/api/bootstrap', '/api/status'])
  assert.equal(state.error, 'En pause')
  assert.equal(state.refreshMode, 'pause')
  assert.equal(state.mode, 'api')
  assert.equal(state.source, 'highlightly')
  assert.equal(state.season, 2026)

  // Cas 1 : le premier load() s'achève alors que account.ready est déjà true mais state.source changeait juste avant observeMatches.
  paused = false
  state.source = null
  state.favorite = null
  account.ready = true
  calls.length = 0
  await load()
  assert.deepEqual(calls, [['/api/bootstrap', undefined]])
  assert.equal(state.source, 'highlightly')
  assert.equal(state.favorite, 81)
  assert.equal(state.error, '')
  await lockChain

  matchStatus = '1H'
  await load()
  await lockChain
  assert.equal(alerts.items.length, 1, 'Le coup d’envoi NS -> 1H du club favori doit déclencher l’alerte')
  assert.match(alerts.items[0].title, /C’est parti/i)
  assert.match(alerts.items[0].body, /OM/)

  // Cas 2 : account.ready passe à true APRÈS la fin de load() (watcher tardif + Web Locks).
  const { nextTick } = await import('vue')
  const freshState = await import('../src/state.js?late-ready')
  const { alerts: freshAlerts, resetAlertBaseline: resetFresh } = await import('../src/notifications.js')
  freshAlerts.items = []
  account.ready = false
  matchStatus = 'NS'
  await freshState.load()
  assert.equal(freshState.state.favorite, null)
  account.ready = true
  await nextTick()
  await lockChain
  assert.equal(freshState.state.favorite, 81)
  matchStatus = '1H'
  await freshState.load()
  await lockChain
  assert.equal(freshAlerts.items.length, 1, 'La transition tardive account.ready ne doit pas perdre l’alerte NS -> 1H')
  assert.match(freshAlerts.items[0].title, /C’est parti/i)

  // Lire le statut d'une autre source ne change pas l'identité des données déjà chargées.
  const { syncStatus } = await import('../src/state.js')
  meta.mode = 'demo'
  meta.source = 'demo'
  assert.equal((await syncStatus()).mode, 'demo')
  assert.equal(state.mode, 'api')
  assert.equal(state.source, 'highlightly')
  resetFresh(null, [])
  resetAlertBaseline(null, [])
})
