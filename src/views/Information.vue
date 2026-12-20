<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import Icon from '../components/Icon.vue'

const route = useRoute()
const isContact = computed(() => route.path === '/contact')

// Coordonnées publiques à renseigner ultérieurement par le propriétaire.
const contactConfig = {
  email: '',
  socialLabel: '',
  socialUrl: '',
  partners: '',
}

const copied = ref(false)
let copyTimer = null

const contactTopics = [
  {
    icon: 'matches',
    title: 'Score, horaire ou fiche incomplète',
    detail: 'Précisez la journée, l’affiche ou le club concerné pour que nous puissions vérifier la source et le cache.',
  },
  {
    icon: 'info',
    title: 'Bug ou souci d’affichage',
    detail: 'Indiquez l’adresse de la page, votre appareil (mobile ou ordinateur), votre navigateur et le thème utilisé.',
  },
  {
    icon: 'ball',
    title: 'Idée ou nouvelle statistique',
    detail: 'Proposez un indicateur, un filtre ou une amélioration de lecture pour suivre le championnat.',
  },
  {
    icon: 'bell',
    title: 'Compte, favoris & rappels',
    detail: 'Questions liées à la vérification d’e-mail, aux rappels avant match ou à la confidentialité.',
  },
]

function copyEmail() {
  if (!contactConfig.email || typeof navigator === 'undefined' || !navigator.clipboard?.writeText) return
  navigator.clipboard.writeText(contactConfig.email).then(() => {
    copied.value = true
    clearTimeout(copyTimer)
    copyTimer = setTimeout(() => { copied.value = false }, 2200)
  }).catch(() => {})
}
</script>
<template>
  <div class="page-heading">
    <span class="eyebrow">LIGUE 1 LIVE · PROJET INDÉPENDANT</span>
    <h1>{{ isContact ? 'Contact' : 'À propos' }}<span class="heading-dot">.</span></h1>
    <p>{{ isContact ? 'Une remarque, une anomalie sur une rencontre ou une idée d’amélioration ?' : 'Le championnat, au plus près.' }}</p>
  </div>

  <div v-if="isContact" class="contact-layout">
    <div class="contact-main">
      <section class="panel information-panel contact-primary-card" aria-labelledby="contact-direct-title">
        <div class="contact-card-head">
          <span class="eyebrow">CANAL DIRECT</span>
          <span class="contact-status-pill" :class="{ ready: Boolean(contactConfig.email) }">
            {{ contactConfig.email ? 'Messagerie ouverte' : 'Coordonnées à venir' }}
          </span>
        </div>
        <h2 id="contact-direct-title">Parlons du site</h2>
        <p>Vos retours sur la lisibilité des matchs, les fiches clubs ou d’éventuelles erreurs de données font évoluer Ligue 1 Live au fil de la saison.</p>

        <div v-if="contactConfig.email" class="contact-direct-actions">
          <a :href="`mailto:${contactConfig.email}`" class="button primary">
            Écrire un e-mail <Icon name="arrow" :size="15" />
          </a>
          <button type="button" class="button" @click="copyEmail">
            <Icon :name="copied ? 'check' : 'share'" :size="15" />
            <span>{{ copied ? 'Adresse copiée' : contactConfig.email }}</span>
          </button>
        </div>

        <div v-else class="contact-pending-box" role="status">
          <span class="contact-pending-icon" aria-hidden="true"><Icon name="info" :size="18" /></span>
          <div>
            <strong>Coordonnées directes en préparation</strong>
            <p>L’adresse e-mail et les canaux de contact seront ajoutés ici très prochainement. Aucune démarche ni formulaire ne sont encore actifs.</p>
          </div>
        </div>

        <p class="contact-footnote">Projet personnel sans affiliation officielle à la Ligue · aucun formulaire intrusif ni suivi publicitaire.</p>
      </section>

      <section class="panel information-panel contact-topics-card" aria-labelledby="contact-topics-title">
        <span class="eyebrow">MOTIFS FRÉQUENTS</span>
        <h2 id="contact-topics-title">Pour quel sujet nous écrire ?</h2>
        <div class="contact-topics-grid">
          <article v-for="topic in contactTopics" :key="topic.title" class="contact-topic-item">
            <span class="contact-topic-icon" aria-hidden="true"><Icon :name="topic.icon" :size="17" /></span>
            <div>
              <h3>{{ topic.title }}</h3>
              <p>{{ topic.detail }}</p>
            </div>
          </article>
        </div>
      </section>
    </div>

    <aside class="contact-aside" aria-label="Coordonnées et informations pratiques">
      <section class="panel information-panel contact-coords-card" aria-labelledby="contact-coords-title">
        <span class="eyebrow">INFORMATIONS PRATIQUES</span>
        <h2 id="contact-coords-title">Coordonnées</h2>
        <dl class="contact-coords-list">
          <div>
            <dt>E-mail principal</dt>
            <dd>
              <a v-if="contactConfig.email" :href="`mailto:${contactConfig.email}`">{{ contactConfig.email }}</a>
              <span v-else class="contact-slot-pending">À renseigner prochainement</span>
            </dd>
          </div>
          <div>
            <dt>Réseaux &amp; suivi</dt>
            <dd>
              <a v-if="contactConfig.socialUrl" :href="contactConfig.socialUrl" target="_blank" rel="noopener noreferrer">{{ contactConfig.socialLabel || contactConfig.socialUrl }}</a>
              <span v-else class="contact-slot-pending">À renseigner prochainement</span>
            </dd>
          </div>
          <div>
            <dt>Partenariats / presse</dt>
            <dd>
              <span v-if="contactConfig.partners">{{ contactConfig.partners }}</span>
              <span v-else class="contact-slot-pending">À renseigner prochainement</span>
            </dd>
          </div>
          <div>
            <dt>Cadre éditorial</dt>
            <dd>Projet indépendant · sans affiliation LFP</dd>
          </div>
        </dl>
      </section>

      <section class="panel information-panel contact-checklist-card" aria-labelledby="contact-checklist-title">
        <span class="eyebrow">UTILE POUR UN SIGNALEMENT</span>
        <h2 id="contact-checklist-title">Pour nous aider à vous répondre vite</h2>
        <ul class="contact-checklist">
          <li><Icon name="check" :size="14" /><span>Copier l’adresse exacte de la page concernée (match, club ou classement).</span></li>
          <li><Icon name="check" :size="14" /><span>Préciser la journée ou l’affiche en cas d’écart sur un score ou un stade.</span></li>
          <li><Icon name="check" :size="14" /><span>Indiquer votre appareil (mobile ou ordinateur) et le mode jour ou nuit.</span></li>
        </ul>
        <div class="contact-quick-links">
          <RouterLink to="/a-propos" class="button">Sources &amp; cache des données <Icon name="arrow" :size="14" /></RouterLink>
          <RouterLink to="/" class="text-button information-back"><Icon name="back" :size="14" /> Revenir aux matchs</RouterLink>
        </div>
      </section>
    </aside>
  </div>

  <template v-else>
    <div class="information-sections">
      <section class="panel information-panel"><h2>Une seule compétition. Toute votre passion.</h2><p>Ligue 1 Live est un projet personnel consacré au championnat de France : rencontres, résultats, classement, clubs et suivi de votre équipe favorite.</p><p>Le site est développé avec Vue et Laravel. Il s’agit d’un projet indépendant, sans affiliation officielle avec la Ligue ou les clubs.</p></section>
      <section class="panel information-panel"><h2>Données et sources</h2><ul><li><a href="https://highlightly.net/football-api/" target="_blank" rel="noopener noreferrer">Highlightly</a> : matchs, classement et compositions de la saison en cours.</li><li><a href="https://ligue1.balldontlie.io/" target="_blank" rel="noopener noreferrer">BALLDONTLIE</a> : effectifs et profils actuels, lorsqu’une clé est configurée. Les portraits déjà identifiés peuvent provenir du cache API-Football ; les photos absentes sont remplacées par des initiales.</li><li><a href="https://www.thesportsdb.com/" target="_blank" rel="noopener noreferrer">TheSportsDB</a> : portraits, associés par nom complet et date de naissance et chargés à l’affichage du joueur.</li><li><a href="https://www.api-football.com/" target="_blank" rel="noopener noreferrer">API-Football</a> : informations historiques des clubs et archives ; anciens effectifs et profils conservés selon les données disponibles.</li><li><a href="https://ligue1.com/en/articles/l1_article_289-le-palmares-des-champions-de-ligue-1" target="_blank" rel="noopener noreferrer">Site officiel de la Ligue</a> : source des palmarès présentés dans les fiches des clubs.</li></ul><p>Les données sont conservées en cache pour limiter les appels. Les scores et alertes peuvent donc être différés ; la date de mise à jour et les anciennes réponses sont signalées dans le site.</p><p>Lorsque le lieu d’une rencontre manque, le stade connu du club recevant peut être affiché à titre indicatif. Une précision au survol distingue ce cas d’un lieu confirmé. Les informations absentes ne sont pas inventées.</p><p>Les noms, logos et portraits affichés identifient les compétitions, clubs et joueurs concernés ; ils ne sont pas des créations de ce projet.</p></section>
      <section class="panel information-panel"><h2>Vos préférences</h2><p>Avec un compte, vos clubs suivis et vos préférences de rappels e-mail sont enregistrés sur le serveur et accessibles sur vos appareils. Le thème et les réglages des alertes navigateur restent propres à chaque navigateur. Les notifications navigateur nécessitent votre autorisation et un onglet ouvert.</p><p>Les données fictives, lorsqu’elles sont utilisées, sont explicitement signalées comme démonstration.</p></section>
    </div>
    <RouterLink to="/" class="text-button information-back">Revenir aux matchs</RouterLink>
  </template>
</template>
