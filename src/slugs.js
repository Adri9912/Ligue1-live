export const CLUB_COLORS = {
  PSG: '#183b68', OM: '#009bd7', ASM: '#cf2438', LOSC: '#c52c48', OL: '#264da0',
  RCL: '#b78215', RCSA: '#2780bd', OGCN: '#b52e36', SRFC: '#bd2939', TFC: '#7151a1',
  SB29: '#c33b45', FCL: '#dd7838', FCN: '#c9a612', AJA: '#3172a3', PFC: '#30496b',
  HAC: '#4195b6', SCO: '#5c6471', FCM: '#8d3047',
}

export function clubAccent(team, fallback = '#0047ff') {
  if (team?.color && team.color !== '#365d88') return team.color
  return CLUB_COLORS[team?.code] || team?.color || fallback
}

export function slugify(value) {
  return String(value ?? '')
    .replace(/[œŒ]/g, 'oe')
    .replace(/[æÆ]/g, 'ae')
    .replace(/ß/g, 'ss')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-|-$/g, '')
}

export function clubSlug(team) {
  if (typeof team !== 'object') return String(team ?? '')
  const id = team?.id ?? team?.providerId ?? ''
  if (id === '') return ''
  const name = slugify(team.name || team.fullName)
  return name ? `${name}-${id}` : String(id)
}

export function clubPath(teamOrId) {
  const slug = clubSlug(teamOrId)
  return slug ? `/clubs/${slug}` : '/clubs'
}

function numericId(param) {
  const match = String(param ?? '').match(/(?:^|-)(\d+)$/)
  return match ? Number(match[1]) : null
}

export function resolveClubId(param, teams = []) {
  const raw = String(param ?? '').trim()
  if (!raw) return null
  if (/^\d+$/.test(raw)) return Number(raw)
  const slug = slugify(raw)
  if (slug && teams.length) {
    const found = teams.find(team => [team.name, team.fullName, team.code].some(value => slugify(value) === slug))
    if (found?.id != null) return found.id
  }
  const match = raw.match(/-(\d+)$/)
  return match ? Number(match[1]) : null
}

export function matchSlug(match) {
  if (typeof match !== 'object') return String(match ?? '')
  if (!match?.home?.name || !match?.away?.name || !match.id) return String(match?.id ?? '')
  return `${slugify(match.home.name)}-${slugify(match.away.name)}-${match.id}`
}

export function matchPath(matchOrId) {
  return `/matchs/${typeof matchOrId === 'object' ? matchSlug(matchOrId) : matchOrId}`
}

export function resolveMatchId(param) {
  return numericId(param)
}
