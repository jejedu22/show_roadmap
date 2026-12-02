import { createRouter, createWebHistory } from 'vue-router'
import { session, loadConfig, setUnauthorizedHandler, can } from './api.js'

const routes = [
  { path: '/login', component: () => import('./views/LoginView.vue'), meta: { public: true, bare: true } },
  { path: '/', component: () => import('./views/HomeView.vue') },
  { path: '/companies', component: () => import('./views/HomeView.vue'), props: { stay: true } },
  { path: '/account', component: () => import('./views/AccountView.vue') },
  { path: '/admin/users', component: () => import('./views/admin/UsersView.vue'), meta: { perm: 'users.manage' } },
  { path: '/admin/groups', component: () => import('./views/admin/GroupsView.vue'), meta: { perm: 'groups.manage' } },
  { path: '/admin/lists', component: () => import('./views/admin/ListsView.vue'), meta: { perm: 'lists.manage' } },
  { path: '/admin/appearance', component: () => import('./views/admin/AppearanceView.vue'), meta: { perm: 'theme.manage' } },
  { path: '/admin/audit', component: () => import('./views/admin/AuditView.vue'), meta: { perm: 'users.manage' } },
  { path: '/mentions-legales', component: () => import('./views/LegalNoticeView.vue'), meta: { public: true, bare: true, anyone: true } },
  { path: '/confidentialite', component: () => import('./views/PrivacyView.vue'), meta: { public: true, bare: true, anyone: true } },
  { path: '/mot-de-passe/:token', component: () => import('./views/PasswordTokenView.vue'), props: true, meta: { public: true, bare: true, anyone: true } },
  { path: '/companies/:id', component: () => import('./views/DashboardView.vue'), props: true },
  { path: '/companies/:id/calendar', component: () => import('./views/CalendarView.vue'), props: true },
  { path: '/companies/:id/shows', component: () => import('./views/ShowsView.vue'), props: true },
  { path: '/companies/:id/cessions', component: () => import('./views/CessionsView.vue'), props: true },
  { path: '/companies/:id/people', component: () => import('./views/PeopleView.vue'), props: true },
  { path: '/companies/:id/quotes', component: () => import('./views/QuotesView.vue'), props: true },
  { path: '/quotes/:id', component: () => import('./views/QuoteView.vue'), props: true },
  { path: '/companies/:id/settings', component: () => import('./views/SettingsView.vue'), props: true },
  { path: '/events/:id/print/:doc', component: () => import('./views/PrintView.vue'), props: true, meta: { bare: true } },
  {
    path: '/events/:id', component: () => import('./views/EventView.vue'), props: true,
    children: [
      { path: '', component: () => import('./views/event/OverviewTab.vue'), meta: { step: 'info' } },
      { path: 'team', component: () => import('./views/event/TeamTab.vue'), meta: { step: 'team' } },
      { path: 'stay', component: () => import('./views/event/StayTab.vue'), meta: { step: 'stay' } },
      { path: 'travel', component: () => import('./views/event/TravelTab.vue'), meta: { step: 'travel' } },
      { path: 'signed', component: () => import('./views/event/SignedQuoteTab.vue'), meta: { step: 'signed' } },
      { path: 'quote', component: () => import('./views/event/QuoteTab.vue'), meta: { step: 'quote' } },
      { path: 'invitations', component: () => import('./views/event/InvitationsTab.vue'), meta: { step: 'invitations' } },
      { path: 'roadmap', component: () => import('./views/event/RoadmapTab.vue'), meta: { step: 'roadmap' } },
    ],
  },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({ history: createWebHistory(), routes, scrollBehavior: () => ({ top: 0 }) })

router.beforeEach(async (to) => {
  if (!session.loaded) {
    // Hors connexion au lancement : l'interface (en cache) s'affiche avec un message plutôt qu'une page blanche
    try { await loadConfig(); session.unreachable = null } catch (e) { session.unreachable = e.message; return true }
  }
  if (!to.meta.public && !session.user) return { path: '/login' }
  if (to.path === '/login' && session.user) return { path: '/' }
  if (to.meta.perm && !can(to.meta.perm)) return { path: '/' }
})

setUnauthorizedHandler(() => router.push('/login'))

// Après une mise à jour, un écran pas encore chargé peut ne plus exister sur le serveur : on recharge la page
router.onError((err, to) => {
  if (/dynamically imported module|Importing a module script failed/i.test(err?.message || '') && navigator.onLine) window.location.assign(to.fullPath)
})

export default router
