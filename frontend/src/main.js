import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import Login from './views/Login.vue'
import Scan from './views/Scan.vue'
import Kiosk from './views/Kiosk.vue'
import Admin from './views/admin/Admin.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: Scan, meta: { auth: true } },
    { path: '/admin', component: Admin, meta: { auth: true } },
    { path: '/login', component: Login },
    { path: '/kiosk/:id', component: Kiosk },
  ],
})

router.beforeEach((to) => (to.meta.auth && !localStorage.getItem('token') ? '/login' : true))

createApp(App).use(router).mount('#app')
