export function buildBreakUiData(preset) {
  const now = Date.now()
  const iso = offsetHours => new Date(now + offsetHours * 3600000).toISOString()

  if (preset === 'empty') {
    return {
      mode: 'demo',
      source: 'demo',
      season: 2026,
      fetchedAt: now,
      teams: [],
      standings: [],
      matches: [],
      matchDetails: {},
      clubDetails: {},
      scorers: [],
      assists: [],
      news: [],
    }
  }

  if (preset === 'one') {
    const club = {
      id: 81,
      name: 'AS Saint-Étienne Loire',
      fullName: 'Association Sportive de Saint-Étienne Loire',
      code: 'ASSE',
      color: '#183b68',
      stadium: 'Stade Geoffroy-Guichard',
      city: 'Saint-Étienne',
      founded: 1919,
      logo: null,
    }
    const opponent = {
      id: 85,
      name: 'FC',
      fullName: 'Football Club Minimal',
      code: 'FC',
      color: '#009bd7',
      stadium: 'Stade Municipal',
      city: 'Paris',
      founded: 2020,
      logo: null,
    }
    const match = {
      id: 9001,
      home: club,
      away: opponent,
      status: 'FT',
      elapsed: null,
      homeGoals: 1,
      awayGoals: 0,
      date: iso(-3),
      round: 1,
      venue: club.stadium,
    }
    return {
      mode: 'demo',
      source: 'demo',
      season: 2026,
      fetchedAt: now,
      teams: [club],
      standings: [
        {
          rank: 1,
          team: club,
          points: 1,
          played: 1,
          wins: 0,
          draws: 1,
          losses: 0,
          goalsFor: 1,
          goalsAgainst: 1,
          difference: 0,
          form: 'D',
          liveMatchId: null,
        },
      ],
      matches: [match],
      matchDetails: {
        9001: {
          fixture: match,
          events: [{ minute: 42, extra: null, teamId: 81, player: 'Jo', type: 'Goal', detail: 'Normal Goal' }],
          stats: [{ label: 'Possession', home: '51%', away: '49%' }],
        },
      },
      clubDetails: {
        81: {
          club,
          squad: [{ id: 1, name: 'Jo', number: 1, age: 21, position: 'Attaquant', photo: null }],
          honours: { known: true, seasons: ['1980–1981'], source: 'https://example.test/palmares' },
          fetchedAt: now,
          stale: false,
          squadSource: 'Démo',
          clubSource: 'Démo',
        },
      },
      scorers: [{ id: 1, name: 'Jo', team: club, goals: 1, assists: 1 }],
      assists: [{ id: 1, name: 'Jo', team: club, goals: 1, assists: 1 }],
      news: [
        {
          id: 'one-news',
          title: 'Un seul titre de Ligue 1 à afficher',
          source: 'Source Test',
          publishedAt: iso(-1),
          url: 'https://example.test/actualites/1',
        },
      ],
    }
  }

  // Preset 'worst' : valeurs réalistes issues du catalogue break-ui
  const teams = [
    {
      id: 81,
      name: 'Olympique Gymnaste Club de Nice Côte d’Azur',
      fullName: 'Olympique Gymnaste Club de Nice Côte d’Azur Officiel',
      code: 'OGCN',
      color: '#b52e36',
      stadium: 'Grand Stade Métropolitain de la Plaine du Var et des Alpes-Maritimes',
      city: 'Nice',
      founded: 1904,
      logo: 'https://example.test/broken-crest-404.png',
    },
    {
      id: 85,
      name: 'Association Sportive de Saint-Étienne Loire Forez',
      fullName: 'Association Sportive de Saint-Étienne Loire Forez 1919',
      code: 'ASSE',
      color: '#183b68',
      stadium: null,
      city: null,
      founded: null,
      logo: null,
    },
    {
      id: 91,
      name: 'Đặng Thị Ngọc Hân Sporting',
      fullName: 'Đặng Thị Ngọc Hân Sporting Union',
      code: 'ĐTN',
      color: '#cf2438',
      stadium: 'Stade Hoàng Diệu',
      city: 'Lyon',
      founded: 1924,
      logo: null,
    },
    {
      id: 94,
      name: 'FC',
      fullName: 'FC',
      code: 'FC',
      color: '#009bd7',
      stadium: '',
      city: '',
      founded: 1899,
      logo: null,
    },
    {
      id: 95,
      name: 'نور الهدى عبد الرحمن <b>FC</b>',
      fullName: 'نور الهدى عبد الرحمن <b>Football Club</b>',
      code: 'NOR',
      color: '#2780bd',
      stadium: 'Stade de la Meinau-Nord',
      city: 'Strasbourg',
      founded: 1906,
      logo: null,
    },
    {
      id: 96,
      name: 'SupercalifragilisticexpialidociousFootballClubUnbreakableName',
      fullName: 'SupercalifragilisticexpialidociousFootballClubUnbreakableName',
      code: 'SUPERCALIFRAGILISTIC',
      color: '#7151a1',
      stadium: 'https://example.test/stade/unbreakable-path-identifier-very-long',
      city: 'Toulouse',
      founded: 1970,
      logo: null,
    },
  ]

  const standings = [
    { rank: 1, team: teams[0], points: 108, played: 34, wins: 34, draws: 6, losses: 0, goalsFor: 124, goalsAgainst: 22, difference: 102, form: 'WWWWW', liveMatchId: 9001 },
    { rank: 2, team: teams[1], points: 1002, played: 38, wins: 31, draws: 4, losses: 3, goalsFor: 98, goalsAgainst: 31, difference: 67, form: 'WDWWL', liveMatchId: 9001 },
    { rank: 3, team: teams[2], points: 1, played: 1, wins: 0, draws: 1, losses: 0, goalsFor: 1, goalsAgainst: 1, difference: 0, form: 'D' },
    { rank: 4, team: teams[3], points: 0, played: 0, wins: 0, draws: 0, losses: 0, goalsFor: 0, goalsAgainst: 0, difference: 0, form: '' },
    { rank: 5, team: teams[4], points: 44, played: 28, wins: 12, draws: 8, losses: 8, goalsFor: 41, goalsAgainst: 35, difference: 6, form: 'LDWWD' },
    { rank: 6, team: teams[5], points: 0, played: 34, wins: 0, draws: 0, losses: 34, goalsFor: 4, goalsAgainst: 88, difference: -84, form: 'LLLLL' },
  ]

  const matches = [
    {
      id: 9001,
      home: teams[0],
      away: teams[1],
      status: '2H',
      elapsed: 90,
      homeGoals: 12,
      awayGoals: 11,
      date: iso(-0.5),
      round: 9,
      venue: teams[0].stadium,
    },
    {
      id: 9002,
      home: teams[3],
      away: teams[2],
      status: 'NS',
      elapsed: null,
      homeGoals: null,
      awayGoals: null,
      date: iso(4),
      round: 9,
      venue: null,
    },
    {
      id: 9003,
      home: teams[4],
      away: teams[5],
      status: 'FT',
      elapsed: null,
      homeGoals: 0,
      awayGoals: 0,
      date: iso(-28),
      round: 9,
      venue: 'Stade de la Meinau-Nord',
    },
    {
      id: 8001,
      home: teams[1],
      away: teams[0],
      status: 'FT',
      elapsed: null,
      homeGoals: 3,
      awayGoals: 4,
      date: iso(-240),
      round: 1,
      venue: 'Stade Geoffroy-Guichard',
    },
  ]

  const matchDetails = {
    9001: {
      fixture: matches[0],
      events: [
        { minute: 90, extra: 14, teamId: 81, player: 'Aleksandra Wiśniewska-Kowalczyk', type: 'Goal', detail: 'Normal Goal' },
        { minute: 76, extra: null, teamId: 85, player: '🦊 Fox', type: 'Card', detail: 'Red Card' },
        { minute: 54, extra: null, teamId: 81, player: 'Đặng Thị Ngọc Hân', type: 'subst', detail: 'Substitution 1' },
        { minute: 12, extra: null, teamId: 85, player: 'J', type: 'Goal', detail: 'Own Goal' },
      ],
      stats: [
        { label: 'Possession de balle', home: '99%', away: '1%' },
        { label: 'Tirs cadrés sur le but adverse', home: 0, away: 0 },
        { label: 'Expected Goals cumulés sur le match', home: 14.8, away: null },
      ],
    },
    9002: { fixture: matches[1], events: [], stats: [] },
    9003: { fixture: matches[2], events: [], stats: [] },
    8001: { fixture: matches[3], events: [], stats: [] },
  }

  const squad = [
    { id: 101, name: 'Aleksandra Wiśniewska-Kowalczyk', number: 99, age: 29, position: 'Attaquant', photo: 'https://example.test/broken-avatar.png' },
    { id: 102, name: 'Đặng Thị Ngọc Hân', number: null, age: 22, position: 'Milieu', photo: null },
    { id: 103, name: '🦊 Fox', number: 1, age: 24, position: 'Gardien', photo: null },
    { id: 104, name: '  Sam   Lee ', number: 10, age: 25, position: 'Défenseur', photo: null },
    { id: 105, name: 'J', number: 7, age: 18, position: 'Milieu', photo: null },
    { id: 106, name: '王秀英', number: 42, age: 31, position: 'Attaquant', photo: null },
  ]

  const clubDetails = Object.fromEntries(teams.map(team => [
    team.id,
    {
      club: team,
      squad,
      honours: { known: true, seasons: ['2025–2026', '2024–2025', '2023–2024', '2022–2023', '2021–2022', '2020–2021'], source: 'https://example.test/palmares' },
      fetchedAt: now,
      stale: false,
      squadSource: 'BreakUI',
      clubSource: 'BreakUI',
    },
  ]))

  const scorers = [
    { id: 101, name: 'Aleksandra Wiśniewska-Kowalczyk', team: teams[0], goals: 1284, assists: 1 },
    { id: 103, name: '🦊 Fox', team: teams[3], goals: 1, assists: 0 },
    { id: 104, name: '  Sam   Lee ', team: teams[4], goals: 0, assists: 1 },
    { id: 105, name: 'Christopher Alexander Montgomery III', team: teams[5], goals: 42, assists: 12 },
  ]

  const assists = [
    { id: 102, name: 'Đặng Thị Ngọc Hân', team: teams[2], goals: 3, assists: 104 },
    { id: 103, name: '🦊 Fox', team: teams[3], goals: 0, assists: 1 },
    { id: 106, name: '王秀英', team: teams[1], goals: 2, assists: 1 },
  ]

  const news = [
    {
      id: 'worst-news-1',
      title: 'Paramètres de confidentialité et de sécurité — Benachrichtigungseinstellungen &amp; <script>alert(1)</script> — بارتولوميو',
      source: 'bartholomew.fitzgerald@northwind-industries-holdings.example.com',
      publishedAt: iso(-0.2),
      url: 'https://example.test/workspaces/acme/projects/q3-launch/docs/9f8e7d6c5b4a?tab=comments',
    },
    {
      id: 'worst-news-2',
      title: 'Đặng Thị Ngọc Hân & Aleksandra Wiśniewska-Kowalczyk signent un quadruplé historique en Ligue 1',
      source: 'Rédac',
      publishedAt: iso(-5),
      url: 'https://example.test/actualites/2',
    },
  ]

  return {
    mode: 'demo',
    source: 'demo',
    season: 2026,
    fetchedAt: now,
    teams,
    standings,
    matches,
    matchDetails,
    clubDetails,
    scorers,
    assists,
    news,
  }
}
