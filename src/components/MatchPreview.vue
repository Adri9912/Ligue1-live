<script setup>
import { computed } from 'vue'
import { state, day } from '../state'
import { clubPath, matchPath } from '../slugs.js'
import { headToHeadSummary } from '../teamMatches.js'
import TeamForm from './TeamForm.vue'
import Badge from './Badge.vue'

const props = defineProps({
  fixture: { type: Object, required: true },
  embedded: Boolean,
})

const before = computed(() => {
  const parsed = Date.parse(props.fixture.date)
  return Number.isFinite(parsed) ? Math.min(Date.now(), parsed) : Date.now()
})
const h2h = computed(() => headToHeadSummary(state.matches, props.fixture))
const totalMeetings = computed(() => h2h.value.homeWins + h2h.value.draws + h2h.value.awayWins)

function rank(id) {
  return state.standings.find(row => row.team.id === id)
}

function segmentWidth(count) {
  return totalMeetings.value ? `${(count / totalMeetings.value) * 100}%` : '0%'
}

function meetingOutcomeLabel(item) {
  if (item.winner === 'home') return `Victoire ${props.fixture.home.code || props.fixture.home.name}`
  if (item.winner === 'away') return `Victoire ${props.fixture.away.code || props.fixture.away.name}`
  return 'Match nul'
}
</script>

<template>
  <section class="match-preview" :class="embedded ? 'is-embedded' : 'panel'" aria-labelledby="match-preview-title">
    <div v-if="!embedded" class="panel-title">
      <div>
        <span class="eyebrow">AVANT LE COUP D’ENVOI</span>
        <h2 id="match-preview-title">Les repères du match</h2>
      </div>
      <span class="data-pill">LIGUE 1</span>
    </div>

    <div class="h2h-summary">
      <div class="h2h-summary-head">
        <div>
          <span class="eyebrow">FACE-À-FACE</span>
          <h2 :id="embedded ? 'match-preview-title' : undefined">Bilan de la saison</h2>
        </div>
        <span v-if="totalMeetings" class="h2h-total-pill">
          {{ totalMeetings }} duel{{ totalMeetings > 1 ? 's' : '' }} terminé{{ totalMeetings > 1 ? 's' : '' }}
        </span>
      </div>

      <template v-if="h2h.meetings.length">
        <div class="h2h-sides">
          <div class="h2h-side is-home">
            <Badge :team="fixture.home" size="small" />
            <div class="h2h-side-meta">
              <strong class="h2h-count">{{ h2h.homeWins }}</strong>
              <span>{{ fixture.home.name }}</span>
            </div>
          </div>
          <div class="h2h-side is-draw">
            <strong class="h2h-count">{{ h2h.draws }}</strong>
            <span>Nul{{ h2h.draws > 1 ? 's' : '' }}</span>
          </div>
          <div class="h2h-side is-away">
            <div class="h2h-side-meta">
              <strong class="h2h-count">{{ h2h.awayWins }}</strong>
              <span>{{ fixture.away.name }}</span>
            </div>
            <Badge :team="fixture.away" size="small" />
          </div>
        </div>

        <div
          class="h2h-bar"
          role="img"
          :aria-label="`Bilan : ${h2h.homeWins} victoire(s) ${fixture.home.name}, ${h2h.draws} nul(s), ${h2h.awayWins} victoire(s) ${fixture.away.name}`"
        >
          <span v-if="h2h.homeWins" class="h2h-bar-home" :style="{ width: segmentWidth(h2h.homeWins) }"></span>
          <span v-if="h2h.draws" class="h2h-bar-draw" :style="{ width: segmentWidth(h2h.draws) }"></span>
          <span v-if="h2h.awayWins" class="h2h-bar-away" :style="{ width: segmentWidth(h2h.awayWins) }"></span>
        </div>

        <div class="h2h-goals">
          <span class="h2h-goals-side is-home">
            <i class="h2h-dot" aria-hidden="true"></i>
            <b>{{ h2h.homeGoals }}</b>
          </span>
          <span class="h2h-goals-label">Buts marqués sur les confrontations</span>
          <span class="h2h-goals-side is-away">
            <b>{{ h2h.awayGoals }}</b>
            <i class="h2h-dot" aria-hidden="true"></i>
          </span>
        </div>
      </template>

      <p v-else class="h2h-empty">Aucune confrontation terminée n’est disponible entre ces deux clubs cette saison.</p>
    </div>

    <div class="preview-teams">
      <div
        v-for="(team, index) in [fixture.home, fixture.away]"
        :key="team.id"
        class="preview-team"
        :class="index === 0 ? 'is-home' : 'is-away'"
      >
        <RouterLink :to="clubPath(team)" class="preview-team-name">
          <Badge :team="team" size="small" />
          <h3>{{ team.name }}</h3>
        </RouterLink>
        <template v-if="rank(team.id)">
          <p class="preview-rank">
            {{ rank(team.id).rank }}{{ rank(team.id).rank === 1 ? 'er' : 'e' }} au classement actuel · {{ rank(team.id).points }} point{{ rank(team.id).points > 1 ? 's' : '' }}
          </p>
          <div class="preview-stats-grid" aria-label="Repères au classement">
            <span><small>Rang</small><b>{{ rank(team.id).rank }}{{ rank(team.id).rank === 1 ? 'er' : 'e' }}</b></span>
            <span><small>Pts</small><b>{{ rank(team.id).points }}</b></span>
            <span><small>Diff.</small><b>{{ rank(team.id).difference > 0 ? '+' : '' }}{{ rank(team.id).difference }}</b></span>
            <span><small>BP / BC</small><b>{{ rank(team.id).goalsFor }} / {{ rank(team.id).goalsAgainst }}</b></span>
          </div>
        </template>
        <p v-else class="preview-rank">Classement indisponible</p>
        <h4>La forme récente</h4>
        <TeamForm :team-id="team.id" :matches="state.matches" :before="before" />
      </div>
    </div>

    <div class="preview-meetings">
      <div class="preview-meetings-head">
        <h3>Les confrontations disponibles</h3>
        <p class="muted small-text">Cette saison de Ligue 1 uniquement.</p>
      </div>
      <div v-if="h2h.meetings.length" class="preview-meetings-list">
        <RouterLink
          v-for="item in h2h.meetings"
          :key="item.match.id"
          :to="matchPath(item.match)"
          class="preview-meeting"
          :class="`is-${item.winner}`"
        >
          <span class="preview-meeting-date">
            {{ day(item.match.date, { month: 'short', year: 'numeric' }) }}<template v-if="item.match.round"> · J{{ item.match.round }}</template>
          </span>
          <span class="preview-meeting-score">
            {{ item.match.home.name }} <strong>{{ item.match.homeGoals }}–{{ item.match.awayGoals }}</strong> {{ item.match.away.name }}
          </span>
          <span
            class="preview-meeting-outcome"
            :class="`is-${item.winner}`"
            :title="`${fixture.home.code || fixture.home.name} ${item.homeGoalsForFixtureHome}–${item.awayGoalsForFixtureAway} ${fixture.away.code || fixture.away.name}`"
          >
            {{ meetingOutcomeLabel(item) }}<template v-if="item.match.home.id !== fixture.home.id"> ({{ item.homeGoalsForFixtureHome }}–{{ item.awayGoalsForFixtureAway }})</template>
          </span>
        </RouterLink>
      </div>
      <p v-else class="preview-no-meetings">Aucune confrontation terminée disponible cette saison.</p>
    </div>

    <p class="preview-note">Repères calculés à partir des matchs disponibles de cette saison. Les résultats absents ne sont pas reconstitués.</p>
  </section>
</template>
