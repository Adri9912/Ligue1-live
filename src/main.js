import { createApp, nextTick } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import { setHeadMeta } from './head.js'
import App from './App.vue'
import Matches from './views/Matches.vue'
import './style.css'
import './editorial.css'

const Account = () => import('./views/Account.vue')
const Admin = () => import('./views/Admin.vue')
const News = () => import('./views/News.vue')
const Standings = () => import('./views/Standings.vue')
const Team = () => import('./views/Team.vue')
const Match = () => import('./views/Match.vue')
const Retro = () => import('./views/Retro.vue')
const Clubs = () => import('./views/Clubs.vue')
const Information = () => import('./views/Information.vue')
const Statistics = () => import('./views/Statistics.vue')
const NotFound = () => import('./views/NotFound.vue')

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/administration', component: Admin, meta: { title: 'Administration', account: true, noindex: true, robots: 'noindex, nofollow', description: 'Administration de Ligue 1 Live.' } },
    ...[
      ['/connexion', 'login', 'Connexion'],
      ['/inscription', 'register', 'Inscription'],
      ['/mot-de-passe/oublie', 'forgot', 'Mot de passe oublié'],
      ['/mot-de-passe/reinitialiser', 'reset', 'Nouveau mot de passe'],
      ['/mon-compte', 'profile', 'Mon compte'],
    ].map(([path, accountMode, title]) => ({
      path,
      component: Account,
      meta: { account: true, accountMode, title, noindex: true, robots: 'noindex, nofollow', description: `${title} · Ligue 1 Live.` },
    })),
    {
      path: '/',
      component: Matches,
      meta: {
        title: 'Matchs',
        pageTitle: 'Ligue 1 Live — Matchs, résultats & classement en direct',
        robots: 'index, follow',
        description: 'Suivez les matchs de Ligue 1 en direct, consultez les résultats de chaque journée et retrouvez le calendrier et le classement des clubs.',
      },
    },
    { path: '/actualites', component: News, meta: { title: 'Actualités de Ligue 1', information: true, robots: 'index, follow', description: 'Retrouvez les dernières nouvelles du championnat et des clubs français publiées par Maxifoot au cours des dernières 24 heures.' } },
    { path: '/classement', component: Standings, meta: { title: 'Classement de Ligue 1', robots: 'index, follow', description: 'Consultez le classement général de Ligue 1 avec les points, les victoires, la différence de buts et la forme récente de chaque club.' } },
    { path: '/classement/:kind(attaques|defenses)', component: Standings, meta: { title: 'Classement des équipes', robots: 'index, follow', description: 'Comparez les performances offensives et défensives des clubs de Ligue 1 depuis le début de la saison.' } },
    { path: '/classement/:kind(buteurs|passeurs)', component: Standings, meta: { title: 'Classement des joueurs', robots: 'index, follow', description: 'Retrouvez le classement des meilleurs buteurs et passeurs de Ligue 1 cette saison.' } },
    { path: '/clubs/:slug([a-z0-9-]+)?', component: Clubs, meta: { title: 'Clubs de Ligue 1', dynamicSlug: true, robots: 'index, follow', description: 'Parcourez les clubs de Ligue 1 et consultez leurs effectifs, leurs stades, leurs résultats et leurs prochains matchs.' } },
    { path: '/a-propos', component: Information, meta: { title: 'À propos', information: true, robots: 'index, follow', description: 'Découvrez le projet indépendant Ligue 1 Live, ses sources de données et le fonctionnement du suivi des matchs et des clubs.' } },
    { path: '/contact', component: Information, meta: { title: 'Contact', information: true, robots: 'index, follow', description: 'Retrouvez les informations de contact de Ligue 1 Live pour proposer une idée ou signaler un problème sur le site.' } },
    { path: '/statistiques', component: Statistics, meta: { title: 'Statistiques de Ligue 1', robots: 'index, follow', description: 'Comparez les performances offensives et défensives des équipes et accédez aux classements des joueurs de Ligue 1.' } },
    { path: '/retro', component: Retro, meta: { title: 'Archives de Ligue 1', robots: 'index, follow', description: 'Revivez les saisons passées de Ligue 1 avec les classements finaux, les résultats par journée et les meilleurs joueurs.' } },
    { path: '/mon-equipe', component: Team, meta: { title: 'Mon équipe', noindex: true, robots: 'noindex, follow', description: 'Suivez les résultats et prochains rendez-vous de votre club favori sur Ligue 1 Live.' } },
    { path: '/equipes/:slug([a-z0-9-]+)', redirect: to => `/clubs/${to.params.slug}` },
    { path: '/matchs/:slug([a-z0-9-]+)', component: Match, meta: { title: 'Fiche match', dynamicSlug: true, robots: 'index, follow', description: 'Horaire, score, chronologie et statistiques du match de Ligue 1.' } },
    { path: '/:pathMatch(.*)*', component: NotFound, meta: { title: 'Page introuvable', noindex: true, robots: 'noindex, follow', description: 'La page demandée est introuvable sur Ligue 1 Live.' } },
  ],
  scrollBehavior: (to, from, savedPosition) => savedPosition || { top: 0 },
})
let finishViewTransition = null
router.beforeResolve((to, from) => {
  if (
    typeof document === 'undefined' ||
    typeof document.startViewTransition !== 'function' ||
    !from.matched.length ||
    to.path === from.path ||
    document.querySelector('dialog[open]') ||
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
  ) return
  return new Promise(resolve => {
    if (finishViewTransition) {
      const done = finishViewTransition
      finishViewTransition = null
      done()
    }
    const transition = document.startViewTransition(() => new Promise(done => {
      finishViewTransition = done
      resolve()
      setTimeout(() => { if (finishViewTransition === done) { finishViewTransition = null; done() } }, 450)
    }))
    transition?.ready?.catch(() => {})
    transition?.finished?.catch(() => {})
    transition?.updateCallbackDone?.catch(() => {})
  })
})
router.afterEach((to, from, failure) => {
  if (!failure && from.matched.length > 0 && to.path !== from.path) {
    const origin = typeof window !== 'undefined' ? window.location.origin : ''
    const isDynamicSlug = Boolean(to.meta.dynamicSlug && to.params.slug)
    const canonical = !to.meta.noindex && !isDynamicSlug && origin ? `${origin}${to.path}` : null
    setHeadMeta({
      title: to.meta.pageTitle || `${to.meta.title} · Ligue 1 Live`,
      description: to.meta.description,
      robots: to.meta.robots || 'index, follow',
      canonical,
      clearJsonLd: true,
    })
  }
  if (finishViewTransition) {
    const done = finishViewTransition
    finishViewTransition = null
    nextTick(() => done())
  }
})
createApp(App).use(router).mount('#app')
