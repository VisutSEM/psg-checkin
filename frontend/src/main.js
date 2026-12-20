import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import Login from './views/Login.vue'
import Scan from './views/Scan.vue'
import Kiosk from './views/Kiosk.vue'
import Account from './views/Account.vue'
import Admin from './views/admin/Admin.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: Scan, meta: { auth: true, nav: true } },
    { path: '/admin', component: Admin, meta: { auth: true, nav: true } },
    { path: '/account', component: Account, meta: { auth: true, nav: true } },
    { path: '/login', component: Login, meta: { nav: false } },
    { path: '/kiosk/:id', component: Kiosk, meta: { nav: false } },
  ],
})

router.beforeEach((to) => (to.meta.auth && !localStorage.getItem('token') ? '/login' : true))

createApp(App).use(router).mount('#app')
