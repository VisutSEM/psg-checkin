<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, assetUrl } from '../api'
import { clearSession, loadSession, session } from '../session'

const router = useRouter()
const error = ref('')
const loggingOut = ref(false)

const me = computed(() => session.user)
const loading = computed(() => !session.user)

const todayLabel = computed(() =>
  new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }),
)

const time = (value) =>
  value ? new Date(value).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '--:--'

const initials = computed(() => {
  const name = me.value?.name?.trim()
  if (!name) return '?'
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('')
})

const roleLabel = computed(() => {
  if (me.value?.role === 'admin') return 'Administrator'
  if (me.value?.role === 'hr') return 'HR'
  return 'Staff'
})

const positionLabel = computed(() => {
  if (me.value?.position?.trim()) return me.value.position.trim()
  if (me.value?.role === 'hr') return 'HR'
  if (me.value?.role === 'admin') return 'Admin'
  return me.value ? 'Staff' : ''
})

const shiftState = computed(() => {
  const today = me.value?.today
  if (today?.check_out_at) return { key: 'done', label: 'Shift completed' }
  if (today?.check_in_at) return { key: 'active', label: 'On shift' }
  return { key: 'idle', label: 'Not checked in' }
})

async function logout() {
  if (loggingOut.value) return
  loggingOut.value = true
  try {
    await api('/logout', { method: 'POST' }).catch(() => {})
    localStorage.removeItem('token')
    clearSession()
    await router.push('/login')
  } finally {
    loggingOut.value = false
  }
}

onMounted(async () => {
  try {
    await loadSession()
  } catch (e) {
    error.value = e.message
  }
})
</script>

<template>
  <div class="mobile-shell account-shell">
    <div class="mobile-inner account-layout">
      <header class="account-topbar">
        <div class="topbar-brand">
          <span class="mini-mark" aria-hidden="true">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <rect x="3" y="3" width="7" height="7" rx="1.5" />
              <rect x="14" y="3" width="7" height="7" rx="1.5" />
              <rect x="3" y="14" width="7" height="7" rx="1.5" />
              <path d="M14 14h7v7h-7z" />
            </svg>
          </span>
          <div class="brand-copy">
            <span class="brand-name">PSG-Checkin</span>
            <span class="page-label">Account</span>
          </div>
        </div>
        <span class="role-chip">{{ roleLabel }}</span>
      </header>

      <div v-if="error" class="alert alert-error" role="alert">{{ error }}</div>

      <section class="card profile-card">
        <div class="profile-avatar">
          <img v-if="me?.avatar_url" :src="assetUrl(me.avatar_url)" :alt="me?.name || 'Profile'" />
          <span v-else>{{ loading ? '…' : initials }}</span>
        </div>
        <h1>{{ loading ? 'Loading...' : me?.name || 'Staff' }}</h1>
        <p v-if="!loading && positionLabel" class="profile-position">{{ positionLabel }}</p>
        <span v-if="!loading" class="profile-role">{{ roleLabel }}</span>
      </section>

      <section class="card today-card">
        <div class="today-head">
          <div>
            <p class="eyebrow">Today</p>
            <h2>{{ todayLabel }}</h2>
          </div>
          <span class="pill" :class="`pill-${shiftState.key}`">
            <span class="pill-dot" aria-hidden="true"></span>
            {{ shiftState.label }}
          </span>
        </div>

        <div class="time-grid">
          <div class="time-box">
            <div class="time-top">
              <span class="time-label">Check-in</span>
              <span
                v-if="me?.status"
                class="punctuality"
                :class="me.status === 'late' ? 'punctuality-orange' : me.status === 'good' ? 'punctuality-blue' : 'punctuality-ok'"
              >
                {{ me.status === 'good' ? 'GOOD' : me.status }}
              </span>
            </div>
            <strong class="time-value">{{ time(me?.today?.check_in_at) }}</strong>
          </div>
          <div class="time-box">
            <div class="time-top">
              <span class="time-label">Check-out</span>
              <span
                v-if="me?.check_out_status"
                class="punctuality"
                :class="me.check_out_status === 'early' ? 'punctuality-orange' : 'punctuality-blue'"
              >
                {{ me.check_out_status === 'good' ? 'GOOD' : me.check_out_status }}
              </span>
            </div>
            <strong class="time-value">{{ time(me?.today?.check_out_at) }}</strong>
          </div>
        </div>
      </section>

      <button type="button" class="btn btn-logout account-logout" :disabled="loggingOut" @click="logout">
        <span v-if="loggingOut" class="spinner" aria-hidden="true"></span>
        <span>{{ loggingOut ? 'Logging out...' : 'Log out' }}</span>
      </button>

      <p class="account-foot">QR + GPS verified attendance</p>
    </div>
  </div>
</template>

<style scoped>
.account-shell {
  overscroll-behavior-y: contain;
}

.account-layout {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.account-topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  min-height: 56px;
  padding: 8px 2px;
}

.topbar-brand {
  display: flex;
  align-items: center;
  gap: 10px;
}

.mini-mark {
  width: 38px;
  height: 38px;
  border-radius: 11px;
  background: var(--primary);
  color: #ffffff;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.brand-copy {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.brand-name {
  font-size: 17px;
  font-weight: 700;
  letter-spacing: -0.01em;
  line-height: 1.15;
}

.page-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
}

.role-chip {
  padding: 6px 11px;
  border-radius: 999px;
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
}

.profile-card {
  padding: 26px 18px 22px;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.profile-avatar {
  width: 86px;
  height: 86px;
  border-radius: 999px;
  background: linear-gradient(145deg, #eff6ff, #dbeafe);
  border: 3px solid #ffffff;
  box-shadow:
    0 0 0 1px var(--primary-border),
    0 14px 28px -12px rgba(29, 78, 216, 0.42);
  color: var(--primary);
  font-size: 26px;
  font-weight: 800;
  display: grid;
  place-items: center;
  overflow: hidden;
}

.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.profile-card h1 {
  margin: 14px 0 0;
  font-size: 22px;
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.25;
}

.profile-position {
  margin: 4px 0 0;
  font-size: 14px;
  font-weight: 500;
  color: var(--text-muted);
  line-height: 1.4;
}

.profile-role {
  margin-top: 12px;
  padding: 4px 11px;
  border-radius: 999px;
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  color: var(--text-secondary);
  font-size: 12px;
  font-weight: 600;
}

.today-card {
  padding: 18px;
}

.today-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
}

.eyebrow {
  margin: 0;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--text-muted);
}

.today-head h2 {
  margin: 3px 0 0;
  font-size: 15px;
  font-weight: 600;
  line-height: 1.35;
}

.pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.pill-dot {
  width: 7px;
  height: 7px;
  border-radius: 999px;
  background: currentColor;
}

.pill-idle {
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  color: var(--text-secondary);
}

.pill-active {
  background: var(--ok-bg);
  border: 1px solid var(--ok-border);
  color: var(--ok);
}

.pill-done {
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
}

.time-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.time-box {
  padding: 12px 14px;
  border-radius: var(--radius-md);
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.time-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.time-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
}

.time-value {
  font-size: 22px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.02em;
}

.punctuality {
  padding: 2px 7px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  text-transform: capitalize;
}

.punctuality-ok {
  background: var(--ok-bg);
  border: 1px solid var(--ok-border);
  color: var(--ok);
}

.punctuality-orange {
  background: #fff7ed;
  border: 1px solid #fed7aa;
  color: #c2410c;
}

.punctuality-blue {
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
}

.account-logout {
  width: 100%;
  padding: 14px 18px;
  font-size: 15px;
  border-radius: var(--radius-md);
}

.account-foot {
  margin: 0;
  text-align: center;
  font-size: 12px;
  color: var(--text-muted);
}
</style>
