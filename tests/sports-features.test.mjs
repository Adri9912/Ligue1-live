import test from 'node:test'
import assert from 'node:assert/strict'
import { provisionalStandings, splitStandings, playerInitials } from '../src/football.js'
import { headToHeadSummary } from '../src/teamMatches.js'
import { shareLink } from '../src/share.js'

const a = { id: 1, name: 'Club A' }, b = { id: 2, name: 'Club B' }, c = { id: 3, name: 'Club C' }
const standing = (team, rank) => ({ team, rank, played: 8, points: 15, form: 'WWWWW', liveMatchId: 99 })
const official = [standing(a, 1), standing(b, 2)]
const game = (id, status, homeGoals, awayGoals, home = a, away = b) => ({
  id, status, homeGoals, awayGoals, home, away, date: `2026-10-${String(id).padStart(2, '0')}T19:00:00Z`,
})

test('classement général officiel par défaut et provisoire sur demande', () => {
  const games = [game(1, 'FT', 2, 0), game(2, '2H', 0, 3)]
  assert.equal(splitStandings(official, games), official)
  assert.equal(splitStandings(official, games, 'all', { includeLive: false }), official)
  assert.deepEqual(splitStandings(official, games, 'all', { includeLive: true }), provisionalStandings(official, games))
  assert.deepEqual(splitStandings([], games, 'home'), [])
  assert.deepEqual(splitStandings(null, games), [])
  assert.deepEqual(splitStandings(official, [], 'away')[0], {
    team: a, rank: 1, previousRank: 1, played: 0, wins: 0, draws: 0, losses: 0,
    goalsFor: 0, goalsAgainst: 0, difference: 0, points: 0, form: '', liveMatchId: null,
  })
})

test('classements domicile et extérieur distincts sans mutation des matchs ni du classement officiel', () => {
  const games = [game(3, 'FT', 1, 1), game(1, 'FT', 0, 2), game(2, 'AET', 3, 1, b, a)]
  const before = structuredClone({ official, games })
  const home = splitStandings(official, games, 'home')
  const away = splitStandings(official, games, 'away')
  assert.deepEqual(home[1], {
    team: a, rank: 2, previousRank: 1, played: 2, wins: 0, draws: 1, losses: 1,
    goalsFor: 1, goalsAgainst: 3, difference: -2, points: 1, form: 'LD', liveMatchId: null,
  })
  assert.deepEqual(away[0], {
    team: b, rank: 1, previousRank: 2, played: 2, wins: 1, draws: 1, losses: 0,
    goalsFor: 3, goalsAgainst: 1, difference: 2, points: 4, form: 'WD', liveMatchId: null,
  })
  assert.equal(home[0].form, 'W')
  assert.equal(away[1].form, 'L')
  assert.deepEqual({ official, games }, before)
})

test('seul le direct avec score valide compte sur demande et dans le bon rôle', () => {
  const games = [
    game(1, 'HT', 0, 1), game(2, 'NS', 1, 2), game(3, 'FT', null, 0), game(4, 'FT', 0, -1),
    game(5, '2H', 1, null), game(6, 'FT', 1.5, 0), game(7, 'FT', -1, 2), game(8, 'FT', 1, '0'),
  ]
  for (const venue of ['home', 'away']) {
    assert.deepEqual(splitStandings(official, games, venue), splitStandings(official, [], venue))
    const rows = splitStandings(official, games, venue, { includeLive: true })
    const active = rows.find(row => row.team.id === games[0][venue].id)
    const inactive = rows.find(row => row !== active)
    assert.equal(active.played, 1)
    assert.equal(active.liveMatchId, 1)
    assert.equal(active.form, venue === 'home' ? 'L' : 'W')
    assert.equal(inactive.played, 0)
    assert.equal(inactive.liveMatchId, null)
  }
  const generalLive = splitStandings(official, games, 'all', { includeLive: true })
  const generalActive = generalLive.find(row => row.team.id === a.id)
  const generalAway = generalLive.find(row => row.team.id === b.id)
  assert.equal(generalActive.played, 1)
  assert.equal(generalActive.points, 0)
  assert.equal(generalAway.played, 1)
  assert.equal(generalAway.points, 3)
  assert.equal(generalAway.liveMatchId, 1)
})

test('forme limitée aux cinq derniers résultats chronologiques, sans tronquer les totaux', () => {
  const games = [
    game(6, 'FT', 1, 0), game(4, 'FT', 2, 0), game(2, 'FT', 0, 1),
    game(1, 'FT', 0, 0), game(5, 'FT', 1, 2), game(3, 'FT', 1, 1),
  ]
  const home = splitStandings(official, games, 'home')[0]
  assert.equal(home.form, 'LDWLW')
  assert.equal(home.played, 6)
  assert.equal(home.points, 8)
  assert.equal(splitStandings(official, games, 'away')[0].form, 'WDLWL')
  const undated = [{ ...games[0], date: 'invalid' }, games[5], { ...games[2], date: null }, games[1]]
  assert.equal(splitStandings(official, undated, 'home')[0].form, 'DWWL')
})

test('départage par points, différence, buts marqués puis rang officiel', () => {
  const d = { id: 4 }, e = { id: 5 }, visitor = { id: 6 }
  const table = [standing(d, 2), standing(c, 3), standing(e, 1), standing(b, 4), standing(a, 5)]
  const games = [
    game(1, 'FT', 1, 0, a, visitor), game(2, 'FT', 0, 0, a, visitor),
    game(3, 'FT', 3, 0, b, visitor), game(4, 'FT', 4, 2, c, visitor),
    game(5, 'FT', 2, 0, d, visitor), game(6, 'FT', 2, 0, e, visitor),
  ]
  const rows = splitStandings(table, games, 'home')
  assert.deepEqual(rows.map(row => row.team.id), [1, 2, 3, 5, 4])
  assert.deepEqual(rows.map(row => row.rank), [1, 2, 3, 4, 5])
  assert.deepEqual(rows.map(row => row.previousRank), [5, 4, 3, 1, 2])
})

test('confrontations aller et retour du point de vue de l’affiche, bilan indépendant de la limite', () => {
  const fixture = game(3, 'FT', 9, 0)
  const first = game(1, 'FT', 2, 0), second = game(2, 'FT', 0, 0)
  const third = game(4, 'FT', 3, 1, b, a), last = game(5, 'FT', 0, 2, b, a)
  const games = [first, last, fixture, second, third]
  const before = structuredClone(games)
  const totals = { homeWins: 2, draws: 1, awayWins: 1, homeGoals: 5, awayGoals: 3 }
  const meetings = [
    { match: last, homeGoalsForFixtureHome: 2, awayGoalsForFixtureAway: 0, winner: 'home' },
    { match: third, homeGoalsForFixtureHome: 1, awayGoalsForFixtureAway: 3, winner: 'away' },
    { match: second, homeGoalsForFixtureHome: 0, awayGoalsForFixtureAway: 0, winner: 'draw' },
    { match: first, homeGoalsForFixtureHome: 2, awayGoalsForFixtureAway: 0, winner: 'home' },
  ]
  assert.deepEqual(headToHeadSummary(games, fixture), { ...totals, meetings })
  assert.deepEqual(headToHeadSummary(games, fixture, { limit: 2 }), { ...totals, meetings: meetings.slice(0, 2) })
  assert.deepEqual(headToHeadSummary(games, fixture, { limit: 0 }), { ...totals, meetings: [] })
  assert.deepEqual(games, before)
})

test('confrontations limitées à cinq par défaut, tous les résultats comptabilisés', () => {
  const games = Array.from({ length: 6 }, (_, i) => game(i + 1, 'FT', 1, 0))
  const result = headToHeadSummary(games, game(7, 'NS', null, null))
  assert.deepEqual(result.meetings.map(item => item.match.id), [6, 5, 4, 3, 2])
  assert.equal(result.homeWins, 6)
  assert.equal(result.homeGoals, 6)
})

test('bilan vide si affiche incomplète ou sans confrontation terminée, datée et avec score valide', () => {
  const fixture = game(1, 'FT', 1, 0)
  const games = [
    { ...fixture }, game(2, '1H', 1, 0), game(3, 'NS', 0, 0), game(4, 'FT', null, 0),
    game(5, 'FT', 0, -1), game(6, 'FT', 1, 0, c, b), game(7, 'FT', 1, 0, a, c),
    { ...game(8, 'FT', 1, 0), date: 'invalid' }, game(9, 'FT', 1, 0.5),
  ]
  const empty = { meetings: [], homeWins: 0, draws: 0, awayWins: 0, homeGoals: 0, awayGoals: 0 }
  assert.deepEqual(headToHeadSummary(games, fixture), empty)
  assert.deepEqual(headToHeadSummary([], fixture), empty)
  assert.deepEqual(headToHeadSummary(null, fixture), empty)
  assert.deepEqual(headToHeadSummary(games, null), empty)
  assert.deepEqual(headToHeadSummary(games, { home: a }), empty)
})

const url = 'https://ligue1.test/matchs/1'
function browser(t, navigator, location) {
  for (const [name, value] of Object.entries({ navigator, location })) {
    const saved = Object.getOwnPropertyDescriptor(globalThis, name)
    t.after(() => {
      if (saved) Object.defineProperty(globalThis, name, saved)
      else delete globalThis[name]
    })
    Object.defineProperty(globalThis, name, { configurable: true, value })
  }
}

test('partage natif avec titre, texte et lien, sans copie après succès ni annulation', async t => {
  const shared = [], copied = []
  const navigator = { share: async data => shared.push(data), clipboard: { writeText: async link => copied.push(link) } }
  browser(t, navigator, { href: 'https://ligue1.test/' })
  const data = { title: 'Club A – Club B', text: 'Le match', url }
  assert.deepEqual(await shareLink(data), { status: 'shared' })
  assert.deepEqual(await shareLink(), { status: 'shared' })
  assert.deepEqual(shared, [data, { title: '', text: '', url: 'https://ligue1.test/' }])
  navigator.share = async () => { throw new DOMException('Annulé', 'AbortError') }
  assert.deepEqual(await shareLink(data), { status: 'cancelled' })
  assert.deepEqual(copied, [])
})

test('copie du seul lien si le partage natif est absent ou échoue', async t => {
  const copied = []
  const navigator = { clipboard: { writeText: async link => copied.push(link) } }
  browser(t, navigator, { href: url })
  assert.deepEqual(await shareLink(), { status: 'copied' })
  navigator.share = async () => { throw Error('Indisponible') }
  assert.deepEqual(await shareLink({ title: 'Match', url }), { status: 'copied' })
  assert.deepEqual(copied, [url, url])
})

test('partage indisponible sans API, sans URL ou en cas de refus du presse-papier', async t => {
  const navigator = {}
  browser(t, navigator)
  assert.deepEqual(await shareLink({ url }), { status: 'unsupported' })
  navigator.clipboard = { writeText: async () => { throw Error('Accès refusé') } }
  assert.deepEqual(await shareLink({ url }), { status: 'unsupported' })
  navigator.share = async () => {}
  assert.deepEqual(await shareLink(), { status: 'unsupported' })
})

test('initiales Unicode : emojis intacts, espaces normalisés et limites', () => {
  assert.equal(playerInitials('🦊 Fox'), '🦊F')
  assert.equal(playerInitials('  Sam   Lee '), 'SL')
  assert.equal(playerInitials('Aleksandra Wiśniewska-Kowalczyk'), 'AW')
  assert.equal(playerInitials('J'), 'J')
  assert.equal(playerInitials('王秀英'), '王')
  assert.equal(playerInitials(''), '')
  assert.equal(playerInitials(null), '')
})
