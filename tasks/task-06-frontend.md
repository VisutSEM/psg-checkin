# Task 6: Frontend development

All paths are inside `frontend/`. Delete the sample `src/components/HelloWorld.vue` and `src/style.css`.
Add any 192px and 512px PNG icons as `public/icon-192.png` and `public/icon-512.png`.

**vite.config.js**
```js
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    vue(),
    VitePWA({
      registerType: 'autoUpdate',
      workbox: { navigateFallbackDenylist: [/^\/api/] },
      manifest: {
        name: 'PSG-Checkin',
        short_name: 'PSG-Checkin',
        display: 'standalone',
        start_url: '/',
        theme_color: '#1d4ed8',
        background_color: '#ffffff',
        icons: [
          { src: 'icon-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'icon-512.png', sizes: '512x512', type: 'image/png' },
        ],
      },
    }),
  ],
  server: { proxy: { '/api': 'http://127.0.0.1:8000' } },
})
```

**src/api.js**
```js
export async function api(path, { method = 'GET', body, headers = {} } = {}) {
  const token = localStorage.getItem('token')
  const res = await fetch(`/api${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token && { Authorization: `Bearer ${token}` }),
      ...headers,
    },
    body: body && JSON.stringify(body),
  })
  const data = res.status === 204 ? null : await res.json().catch(() => null)
  if (!res.ok) {
    if (res.status === 401) {
      localStorage.removeItem('token')
      location.assign('/login')
    }
    throw new Error(data?.message ?? 'Request failed')
  }
  return data
}
```

**src/main.js**
```js
import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import Login from './views/Login.vue'
import Scan from './views/Scan.vue'
import Kiosk from './views/Kiosk.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: Scan, meta: { auth: true } },
    { path: '/login', component: Login },
    { path: '/kiosk/:id', component: Kiosk },
  ],
})

router.beforeEach((to) => (to.meta.auth && !localStorage.getItem('token') ? '/login' : true))

createApp(App).use(router).mount('#app')
```

**src/App.vue**
```vue
<template>
  <main><RouterView /></main>
</template>

<style>
body { margin: 0; font-family: system-ui, sans-serif; }
main { max-width: 420px; margin: auto; padding: 16px; text-align: center; }
input, button { box-sizing: border-box; width: 100%; padding: 14px; margin: 6px 0; font-size: 16px; }
.error { color: #b91c1c; }
.ok { color: #15803d; }
</style>
```

**src/views/Login.vue**
```vue
<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'

const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref('')

async function login() {
  error.value = ''
  try {
    const { token } = await api('/login', { method: 'POST', body: { email: email.value, password: password.value } })
    localStorage.setItem('token', token)
    router.push('/')
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <h1>PSG-Checkin</h1>
  <form @submit.prevent="login">
    <input v-model="email" type="email" placeholder="Email" required />
    <input v-model="password" type="password" placeholder="Password" required />
    <button>Log in</button>
  </form>
  <p class="error">{{ error }}</p>
</template>
```

**src/views/Scan.vue**
```vue
<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { QrcodeStream } from 'vue-qrcode-reader'
import { api } from '../api'

const router = useRouter()
const me = ref(null)
const scanning = ref(false)
const busy = ref(false)
const message = ref('')
const failed = ref(false)

const load = async () => (me.value = await api('/me'))
const time = (v) => (v ? new Date(v).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' }) : '-')

const position = () =>
  new Promise((resolve, reject) =>
    navigator.geolocation.getCurrentPosition(resolve, () => reject(new Error('Please allow location access')), {
      enableHighAccuracy: true,
      timeout: 15000,
      maximumAge: 0,
    }),
  )

function show(text, isError = false) {
  message.value = text
  failed.value = isError
}

function cameraError() {
  scanning.value = false
  show('Cannot open camera. Allow camera access and use HTTPS.', true)
}

async function onDetect(codes) {
  if (busy.value) return
  busy.value = true
  scanning.value = false
  show('Checking location...')
  try {
    const { coords } = await position()
    const result = await api('/attendance/scan', {
      method: 'POST',
      body: { qr: codes[0].rawValue, latitude: coords.latitude, longitude: coords.longitude, accuracy: coords.accuracy },
    })
    show(`${result.action === 'check_in' ? 'Checked in' : 'Checked out'} at ${result.branch}`)
    await load()
  } catch (e) {
    show(e.message, true)
  } finally {
    busy.value = false
  }
}

async function logout() {
  await api('/logout', { method: 'POST' }).catch(() => {})
  localStorage.removeItem('token')
  router.push('/login')
}

onMounted(() => load().catch((e) => show(e.message, true)))
</script>

<template>
  <h2>{{ me?.name }}</h2>
  <p>In: {{ time(me?.today?.check_in_at) }} | Out: {{ time(me?.today?.check_out_at) }}</p>

  <QrcodeStream v-if="scanning" @detect="onDetect" @error="cameraError" />

  <button :disabled="busy" @click="scanning = !scanning; show('')">{{ scanning ? 'Cancel' : 'Scan QR' }}</button>
  <p :class="failed ? 'error' : 'ok'">{{ message }}</p>
  <button @click="logout">Log out</button>
</template>
```

**src/views/Kiosk.vue**
```vue
<script setup>
import { nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import QRCode from 'qrcode'
import { api } from '../api'

const route = useRoute()
const canvas = ref(null)
const branch = ref('')
const error = ref('')
let timer

async function refresh() {
  try {
    const data = await api(`/kiosk/${route.params.id}/qr`, { headers: { 'X-Kiosk-Key': route.hash.slice(1) } })
    branch.value = data.branch
    error.value = ''
    await nextTick()
    await QRCode.toCanvas(canvas.value, data.qr, { width: 360 })
  } catch (e) {
    error.value = e.message
  }
}

onMounted(() => {
  refresh()
  timer = setInterval(refresh, 10000)
})
onUnmounted(() => clearInterval(timer))
</script>

<template>
  <h1>{{ branch }}</h1>
  <canvas ref="canvas"></canvas>
  <p class="error">{{ error }}</p>
</template>
```

Camera and GPS need HTTPS. `localhost` works on your computer; to test on a phone use a staging server or an HTTPS tunnel (add its host to `server.allowedHosts`).
