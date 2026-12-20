<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { clearSession, loadSession, session } from '../../session'
import Users from './Users.vue'
import Branches from './Branches.vue'

const route = useRoute()
const router = useRouter()
const loadError = ref('')

const role = computed(() => session.user?.role || '')
const userName = computed(() => session.user?.name || '')
const allowedTabs = computed(() => (role.value === 'admin' ? ['staff', 'hr', 'branches'] : ['staff']))

const tab = computed(() => {
  const requested = typeof route.query.tab === 'string' ? route.query.tab : 'staff'
  return allowedTabs.value.includes(requested) ? requested : 'staff'
})

function selectTab(next) {
  if (!allowedTabs.value.includes(next)) return
  router.replace({ path: '/admin', query: next === 'staff' ? {} : { tab: next } })
}

onMounted(async () => {
  try {
    const me = await loadSession()
    if (!me) return
    if (me.role === 'staff') return router.replace('/')
  } catch (e) {
    loadError.value = e.message
  }
})

async function logout() {
  await api('/logout', { method: 'POST' }).catch(() => {})
  localStorage.removeItem('token')
  clearSession()
  router.push('/login')
}
</script>

<template>
  <div class="admin-shell">
    <div v-if="loadError" class="admin-container">
      <div class="alert alert-error" role="alert">{{ loadError }}</div>
    </div>

    <div v-else-if="!role || role === 'staff'" class="admin-loading">
      <span class="spinner" aria-hidden="true"></span>
      <span>Loading workspace...</span>
    </div>

    <div v-else class="admin-container admin">
      <header class="admin-header card">
        <div class="header-left">
          <div class="brand-group">
            <span class="mini-mark" aria-hidden="true">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <rect x="3" y="3" width="7" height="7" rx="1.5" />
                <rect x="14" y="3" width="7" height="7" rx="1.5" />
                <rect x="3" y="14" width="7" height="7" rx="1.5" />
                <path d="M14 14h7v7h-7z" />
              </svg>
            </span>
            <div>
              <div class="title-row">
                <span class="brand-name">PSG-Checkin</span>
                <span class="role-badge">{{ role === 'admin' ? 'Admin' : 'HR' }}</span>
              </div>
              <p class="sub-name">{{ userName }}</p>
            </div>
          </div>

          <nav class="tabs" aria-label="Admin sections">
            <button
              type="button"
              class="tab-btn"
              :class="{ active: tab === 'staff' }"
              @click="selectTab('staff')"
            >
              Staff
            </button>
            <button
              v-if="role === 'admin'"
              type="button"
              class="tab-btn"
              :class="{ active: tab === 'hr' }"
              @click="selectTab('hr')"
            >
              HR
            </button>
            <button
              v-if="role === 'admin'"
              type="button"
              class="tab-btn"
              :class="{ active: tab === 'branches' }"
              @click="selectTab('branches')"
            >
              Branches
            </button>
          </nav>
        </div>

        <div class="header-actions">
          <button v-if="role === 'hr'" type="button" class="btn btn-ghost" @click="router.push('/')">
            My check-in
          </button>
          <button type="button" class="btn btn-logout" @click="logout">Log out</button>
        </div>
      </header>

      <main class="admin-main">
        <Branches v-if="tab === 'branches'" />
        <Users v-else :key="tab" :role="tab" />
      </main>
    </div>
  </div>
</template>

<style scoped>
.admin-shell {
  min-height: 100dvh;
  background:
    radial-gradient(circle at top center, rgba(29, 78, 216, 0.06), transparent 46%),
    var(--bg);
  padding: 20px 16px 40px;
}

.admin-container {
  width: 100%;
  max-width: 1040px;
  margin: 0 auto;
  display: flex;
  flex-direction: column;
  gap: 18px;
}

.admin-loading {
  min-height: 60dvh;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: var(--text-muted);
  font-size: 14px;
  font-weight: 500;
}

.admin-header {
  padding: 14px 18px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.header-left {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 18px;
}

.brand-group {
  display: flex;
  align-items: center;
  gap: 10px;
}

.mini-mark {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  background: var(--primary);
  color: #ffffff;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.title-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.brand-name {
  font-size: 16px;
  font-weight: 700;
  letter-spacing: -0.01em;
}

.role-badge {
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.sub-name {
  margin: 1px 0 0;
  font-size: 12px;
  color: var(--text-muted);
}

.tabs {
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: var(--surface-subtle);
  border: 1px solid var(--border);
}

.tab-btn {
  padding: 7px 14px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--text-secondary);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
}

.tab-btn:hover {
  color: var(--text);
}

.tab-btn.active {
  background: var(--surface);
  color: var(--primary);
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.admin-main {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

@media (max-width: 720px) {
  .tabs {
    display: none;
  }
}
</style>
