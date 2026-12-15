import test from 'node:test'
import assert from 'node:assert/strict'
import {
  CLUB_COLORS, clubAccent, slugify, clubSlug, clubPath, resolveClubId,
  matchSlug, matchPath, resolveMatchId,
} from '../src/slugs.js'

const club = { id: 42, name: 'Saint-Étienne', fullName: 'AS Saint-Étienne', code: 'ASSE' }
const match = { id: 50, home: club, away: { name: 'Paris FC' } }

test('slugify retire les accents et regroupe les séparateurs', () => {
  assert.equal(slugify('Saint-Étienne'), 'saint-etienne')
  assert.equal(slugify('Stade Francis-Le Blé'), 'stade-francis-le-ble')
  assert.equal(slugify('  -- Côte / d’Azur !!! '), 'cote-d-azur')
  assert.equal(slugify('Au cœur du jeu'), 'au-coeur-du-jeu')
  assert.equal(slugify('L’Aéroport Æ Œuf Straße'), 'l-aeroport-ae-oeuf-strasse')
  assert.equal(slugify('Stade Brestois 29'), 'stade-brestois-29')
  assert.equal(slugify(null), '')
})

test('les liens des clubs acceptent les identifiants locaux et fournisseur', () => {
  assert.equal(clubSlug(club), 'saint-etienne-42')
  assert.equal(clubPath(club), '/clubs/saint-etienne-42')
  const followed = { providerId: 7, fullName: 'Paris FC' }
  assert.equal(clubSlug(followed), 'paris-fc-7')
  assert.equal(clubPath(followed), '/clubs/paris-fc-7')
  assert.equal(clubSlug(42), '42')
  assert.equal(clubPath('42'), '/clubs/42')
  assert.equal(clubSlug({ id: 42 }), '42')
  assert.equal(clubPath({ providerId: 7, name: '  ' }), '/clubs/7')
  assert.equal(clubSlug({ name: 'Paris FC' }), '')
  assert.equal(clubPath(null), '/clubs')
})

test('resolveClubId privilégie le nom exact avant d’extraire un suffixe numérique', () => {
  const brest = { id: 106, name: 'Stade Brestois', fullName: 'Stade Brestois 29', code: 'SB29' }
  const teams = [club, brest]
  assert.equal(resolveClubId('42'), 42)
  assert.equal(resolveClubId(42), 42)
  assert.equal(resolveClubId('saint-etienne-42'), 42)
  assert.equal(resolveClubId('saint-etienne', teams), 42)
  assert.equal(resolveClubId('as-saint-etienne', teams), 42)
  assert.equal(resolveClubId('asse', teams), 42)
  assert.equal(resolveClubId('stade-brestois-29', teams), 106)
  assert.equal(resolveClubId('stade-brestois-29-106', teams), 106)
  assert.equal(resolveClubId('inconnu', teams), null)
  assert.equal(resolveClubId('', teams), null)
  assert.equal(resolveClubId(null), null)
})

test('les liens des matchs incluent les deux noms disponibles ou seulement l’identifiant', () => {
  assert.equal(matchSlug(match), 'saint-etienne-paris-fc-50')
  assert.equal(matchPath(match), '/matchs/saint-etienne-paris-fc-50')
  assert.equal(matchSlug(50), '50')
  assert.equal(matchPath(50), '/matchs/50')
  assert.equal(matchSlug({ id: 50, home: club }), '50')
  assert.equal(matchPath({ id: 50 }), '/matchs/50')
  assert.equal(matchSlug({ home: club, away: club }), '')
})

test('resolveMatchId exige un identifiant numérique seul ou en suffixe', () => {
  assert.equal(resolveMatchId('50'), 50)
  assert.equal(resolveMatchId(50), 50)
  assert.equal(resolveMatchId('saint-etienne-paris-fc-50'), 50)
  assert.equal(resolveMatchId('club50'), null)
  assert.equal(resolveMatchId('club-50-abc'), null)
  assert.equal(resolveMatchId(''), null)
  assert.equal(resolveMatchId(null), null)
})

test('clubAccent respecte la couleur personnalisée, la palette et les valeurs de repli', () => {
  assert.equal(Object.keys(CLUB_COLORS).length, 18)
  assert.equal(clubAccent({ code: 'PSG', color: '#123456' }), '#123456')
  assert.equal(clubAccent({ code: 'PSG', color: '#365d88' }), '#183b68')
  assert.equal(clubAccent({ code: 'OM' }), '#009bd7')
  assert.equal(clubAccent({ code: 'XYZ', color: '#365d88' }), '#365d88')
  assert.equal(clubAccent({ code: 'XYZ' }, '#abcdef'), '#abcdef')
  assert.equal(clubAccent(null), '#0047ff')
})
