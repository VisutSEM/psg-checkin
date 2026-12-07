<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { QrcodeStream } from 'vue-qrcode-reader'
import { api, assetUrl } from '../api'

const router = useRouter()
const me = ref(null)
const loadingProfile = ref(true)
const scanning = ref(false)
const busy = ref(false)
const message = ref('')
const failed = ref(false)
const reason = ref('')
const askingReason = ref(false)
const reasonInput = ref(null)
const nowTick = ref(Date.now())
const pullDistance = ref(0)
const isDragging = ref(false)
const refreshing = ref(false)
const PULL_THRESHOLD = 52
const MAX_PULL = 84
let clockTimer
let touchStartY = null
let wheelTimer = null

const pullProgress = computed(() => Math.min(1, pullDistance.value / PULL_THRESHOLD))
const pullReady = computed(() => pullDistance.value >= PULL_THRESHOLD)

const load = async (silent = false) => {
  if (!silent) loadingProfile.value = true
  try {
    me.value = await api('/me')
  } finally {
    if (!silent) loadingProfile.value = false
  }
}

async function triggerRefresh() {
  if (refreshing.value) return
  refreshing.value = true
  pullDistance.value = PULL_THRESHOLD
  nowTick.value = Date.now()
  try {
    await Promise.all([load(true), new Promise((r) => setTimeout(r, 350))])
  } catch (e) {
    show(e.message, true)
  } finally {
    refreshing.value = false
    pullDistance.value = 0
  }
}

function canPull() {
  return window.scrollY <= 0 && !refreshing.value && !scanning.value && !askingReason.value && !busy.value
}

function onTouchStart(e) {
  if (!canPull() || e.touches.length !== 1) {
    touchStartY = null
    return
  }
  touchStartY = e.touches[0].clientY
  isDragging.value = true
}

function onTouchMove(e) {
  if (touchStartY === null || e.touches.length !== 1) return
  if (window.scrollY > 0) {
    touchStartY = null
    isDragging.value = false
    pullDistance.value = 0
    return
  }
  const dy = e.touches[0].clientY - touchStartY
  if (dy <= 0) {
    pullDistance.value = 0
    return
  }
  if (dy > 8 && e.cancelable) e.preventDefault()
  pullDistance.value = Math.min(MAX_PULL, dy * 0.45)
}

function onTouchEnd() {
  if (touchStartY === null) return
  touchStartY = null
  isDragging.value = false
  if (pullDistance.value >= PULL_THRESHOLD) {
    triggerRefresh()
  } else {
    pullDistance.value = 0
  }
}

function onWheel(e) {
  if (!canPull() || e.deltaY >= 0) {
    if (e.deltaY > 0 && pullDistance.value > 0) pullDistance.value = 0
    return
  }
  pullDistance.value = Math.min(MAX_PULL, pullDistance.value + Math.abs(e.deltaY) * 0.3)
  clearTimeout(wheelTimer)
  wheelTimer = setTimeout(() => {
    if (pullDistance.value >= PULL_THRESHOLD) {
      triggerRefresh()
    } else {
      pullDistance.value = 0
    }
  }, 180)
}

const time = (v) => (v ? new Date(v).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '--:--')

const todayLabel = computed(() =>
  new Date().toLocaleDateString('en-GB', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }),
)

const initials = computed(() => {
  const name = me.value?.name?.trim()
  if (!name) return '?'
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('')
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

const localMinutes = computed(() => {
  const d = new Date(nowTick.value)
  return d.getHours() * 60 + d.getMinutes()
})

const formatDiff = (mins) => {
  const abs = Math.abs(mins)
  const h = Math.floor(abs / 60)
  const m = abs % 60
  if (h > 0 && m > 0) return `${h}h ${m}m`
  return h > 0 ? `${h}h` : `${m}m`
}

const isLateNow = computed(() => localMinutes.value >= 8 * 60 + 16)
const needsReason = computed(() => shiftState.value.key === 'idle' && isLateNow.value)

const buttonState = computed(() => {
  if (busy.value) return { label: 'Verifying GPS & QR...', cls: 'btn-blue' }
  if (scanning.value) return { label: 'Cancel Camera', cls: 'btn-secondary' }

  const mins = localMinutes.value

  if (shiftState.value.key === 'active') {
    const workEnd = 17 * 60
    if (mins < workEnd) {
      return { label: `Check Out • Early ${formatDiff(workEnd - mins)}`, cls: 'btn-orange' }
    }
    return { label: 'Check Out • GOOD', cls: 'btn-blue' }
  }

  const workStart = 8 * 60
  const lateAt = 8 * 60 + 16

  if (mins < workStart) {
    return { label: `Check In • Early ${formatDiff(workStart - mins)}`, cls: 'btn-green' }
  }
  if (mins < lateAt) {
    return { label: 'Check In • GOOD', cls: 'btn-blue' }
  }
  return { label: `Check In • Late ${formatDiff(mins - workStart)}`, cls: 'btn-orange' }
})

async function handleMainClick() {
  show('')
  if (scanning.value) {
    scanning.value = false
    return
  }
  if (needsReason.value && !askingReason.value) {
    askingReason.value = true
    await nextTick()
    reasonInput.value?.focus()
    return
  }
  scanning.value = true
}

function submitReasonAndScan() {
  askingReason.value = false
  scanning.value = true
  show('')
}

function cancelReason() {
  askingReason.value = false
  reason.value = ''
}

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
  if (busy.value || !codes?.length) return
  busy.value = true
  scanning.value = false
  show('Checking location...')
  try {
    const { coords } = await position()
    const result = await api('/attendance/scan', {
      method: 'POST',
      body: {
        qr: codes[0].rawValue,
        latitude: coords.latitude,
        longitude: coords.longitude,
        accuracy: coords.accuracy,
        reason: reason.value.trim() || null,
      },
    })
    const statusLabel = result.status ? ` (${result.status[0].toUpperCase()}${result.status.slice(1)})` : ''
    show(`${result.action === 'check_in' ? 'Checked in' : 'Checked out'}${statusLabel} at ${result.branch}`, result.status === 'late')
    reason.value = ''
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

onMounted(() => {
  load().catch((e) => show(e.message, true))
  clockTimer = setInterval(() => {
    nowTick.value = Date.now()
  }, 1000)
})

onUnmounted(() => {
  clearInterval(clockTimer)
  clearTimeout(wheelTimer)
})
</script>

<template>
  <div
    class="mobile-shell scan-shell"
    @touchstart.passive="onTouchStart"
    @touchmove="onTouchMove"
    @touchend="onTouchEnd"
    @touchcancel="onTouchEnd"
    @wheel.passive="onWheel"
  >
    <div
      class="pull-indicator"
      :class="{ visible: pullDistance > 4 || refreshing, ready: pullReady, spinning: refreshing, dragging: isDragging }"
      :style="{ height: refreshing ? '52px' : `${Math.round(pullDistance)}px` }"
      aria-live="polite"
    >
      <div class="pull-bubble">
        <span v-if="refreshing" class="spinner pull-spinner" aria-hidden="true"></span>
        <svg
          v-else
          class="pull-arrow"
          :style="{ transform: `rotate(${pullReady ? 180 : Math.round(pullProgress * 160)}deg)` }"
          width="15"
          height="15"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2.4"
          aria-hidden="true"
        >
          <path d="M12 5v14M19 12l-7 7-7-7" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        <span class="pull-text">
          {{ refreshing ? 'Refreshing...' : pullReady ? 'Release to refresh' : 'Pull to refresh' }}
        </span>
      </div>
    </div>

    <div class="mobile-inner scan-layout">
      <header class="topbar">
        <div class="topbar-brand">
          <span class="mini-mark" aria-hidden="true">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <rect x="3" y="3" width="7" height="7" rx="1.5" />
              <rect x="14" y="3" width="7" height="7" rx="1.5" />
              <rect x="3" y="14" width="7" height="7" rx="1.5" />
              <path d="M14 14h7v7h-7z" />
            </svg>
          </span>
          <span class="brand-name">PSG-Checkin</span>
        </div>

        <div class="topbar-user">
          <button
            v-if="me?.role && me.role !== 'staff'"
            type="button"
            class="btn btn-ghost"
            @click="router.push('/admin')"
          >
            Admin
          </button>
          <div class="avatar" :title="me?.name">
            <img v-if="me?.avatar_url" :src="assetUrl(me.avatar_url)" :alt="me?.name || 'Profile'" />
            <span v-else>{{ initials }}</span>
          </div>
          <button type="button" class="btn btn-logout" @click="logout">Log out</button>
        </div>
      </header>

      <section class="card status-card">
        <div class="status-head">
          <div class="staff-identity">
            <p class="date-label">{{ todayLabel }}</p>
            <h1 class="staff-name">{{ loadingProfile ? 'Loading...' : me?.name || 'Staff' }}</h1>
            <p v-if="!loadingProfile && positionLabel" class="staff-position">{{ positionLabel }}</p>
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
                :class="me.status === 'late' ? 'punctuality-late' : me.status === 'good' ? 'punctuality-blue' : 'punctuality-ok'"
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

      <section class="card scanner-card">
        <div v-if="shiftState.key === 'done'" class="completed-stage">
          <div class="sticker-wrap" aria-hidden="true">
            <span class="sticker-halo"></span>
            <span class="sticker-sparkle s1">✦</span>
            <span class="sticker-sparkle s2">✦</span>
            <span class="sticker-sparkle s3">✦</span>
            <div class="sticker-badge">
              <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">
                <path class="sticker-check" d="M5 13l4.5 4.5L19 7.5" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </div>
          </div>
          <div class="completed-copy">
            <h2>Completed Today</h2>
            <p>Your check-in and check-out are recorded. See you next shift!</p>
          </div>
        </div>

        <div v-else-if="scanning" class="camera-stage">
          <QrcodeStream @detect="onDetect" @error="cameraError" />
          <div class="reticle" aria-hidden="true">
            <span class="corner tl"></span>
            <span class="corner tr"></span>
            <span class="corner bl"></span>
            <span class="corner br"></span>
          </div>
          <p class="camera-caption">Align the branch kiosk QR code inside the frame</p>
        </div>

        <form v-else-if="askingReason" class="reason-form" @submit.prevent="submitReasonAndScan">
          <div class="reason-box">
            <label for="late-reason">Late reason (after 08:15)</label>
            <input
              id="late-reason"
              ref="reasonInput"
              v-model="reason"
              type="text"
              maxlength="500"
              placeholder="Enter reason for late check-in..."
              required
            />
          </div>
          <div class="reason-actions">
            <button type="submit" class="btn btn-orange">Continue to Scan</button>
            <button type="button" class="btn btn-secondary" @click="cancelReason">Cancel</button>
          </div>
        </form>

        <div v-else class="scanner-ready">
          <div class="ready-icon" aria-hidden="true">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
              <path d="M4 7V5a1 1 0 0 1 1-1h2M20 7V5a1 1 0 0 0-1-1h-2M4 17v2a1 1 0 0 0 1 1h2M20 17v2a1 1 0 0 1-1 1h-2" />
              <rect x="7" y="7" width="4" height="4" rx="0.5" />
              <rect x="13" y="7" width="4" height="4" rx="0.5" />
              <rect x="7" y="13" width="4" height="4" rx="0.5" />
              <path d="M13 13h4v4h-4z" />
            </svg>
          </div>
          <div class="ready-copy">
            <h2>Ready to verify attendance</h2>
            <p>Scan the branch QR code. GPS location will be verified automatically.</p>
          </div>
        </div>

        <button
          v-if="shiftState.key !== 'done' && !askingReason"
          type="button"
          class="btn time-now-btn"
          :class="buttonState.cls"
          :disabled="busy"
          @click="handleMainClick"
        >
          <span v-if="busy" class="spinner" aria-hidden="true"></span>
          <span>{{ buttonState.label }}</span>
        </button>

        <div
          v-if="message"
          class="alert"
          :class="failed ? 'alert-error' : busy ? 'alert-info' : 'alert-ok'"
          role="status"
          aria-live="polite"
        >
          <span v-if="busy" class="spinner" aria-hidden="true"></span>
          <svg
            v-else-if="failed"
            width="18"
            height="18"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            aria-hidden="true"
          >
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          <svg
            v-else
            width="18"
            height="18"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2.2"
            aria-hidden="true"
          >
            <path d="M20 6 9 17l-5-5" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
          <span>{{ message }}</span>
        </div>
      </section>

      <footer class="scan-footer">
        <span>Camera access</span>
        <span>•</span>
        <span>High-accuracy GPS</span>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.scan-shell {
  overscroll-behavior-y: contain;
}

.pull-indicator {
  width: 100%;
  max-width: 440px;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  opacity: 0;
  transition: height 0.22s ease, opacity 0.18s ease;
  pointer-events: none;
}

.pull-indicator.dragging {
  transition: opacity 0.12s ease;
}

.pull-indicator.visible {
  opacity: 1;
}

.pull-bubble {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 14px;
  border-radius: 999px;
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: 0 4px 14px -4px rgba(15, 23, 42, 0.12);
  color: var(--text-secondary);
  font-size: 12px;
  font-weight: 600;
}

.pull-indicator.ready .pull-bubble,
.pull-indicator.spinning .pull-bubble {
  color: var(--primary);
  border-color: var(--primary-border);
  background: var(--primary-soft);
}

.pull-arrow {
  transition: transform 0.15s ease;
  flex-shrink: 0;
}

.pull-spinner {
  width: 14px;
  height: 14px;
}

.scan-layout {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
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

.brand-name {
  font-size: 18px;
  font-weight: 700;
  letter-spacing: -0.01em;
}

.topbar-user {
  display: flex;
  align-items: center;
  gap: 10px;
}

.avatar {
  width: 38px;
  height: 38px;
  border-radius: 999px;
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
  font-size: 13px;
  font-weight: 700;
  display: grid;
  place-items: center;
  overflow: hidden;
  flex-shrink: 0;
}

.topbar .btn-ghost,
.topbar .btn-logout {
  padding: 9px 14px;
  font-size: 14px;
  border-radius: 11px;
}

.avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.status-card {
  padding: 18px;
}

.status-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 16px;
}

.staff-identity {
  min-width: 0;
}

.date-label {
  margin: 0;
  font-size: 12px;
  font-weight: 600;
  color: var(--text-muted);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.staff-name {
  margin: 3px 0 0;
  font-size: 20px;
  font-weight: 700;
  letter-spacing: -0.01em;
  line-height: 1.25;
}

.staff-position {
  margin: 2px 0 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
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

.punctuality-late,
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

.time-now-btn {
  font-variant-numeric: tabular-nums;
}

.btn-green {
  background: #059669;
  color: #ffffff;
  box-shadow: 0 1px 2px rgba(5, 150, 105, 0.2), 0 6px 16px -6px rgba(5, 150, 105, 0.5);
}

.btn-green:hover:not(:disabled) {
  background: #047857;
}

.btn-orange {
  background: #ea580c;
  color: #ffffff;
  box-shadow: 0 1px 2px rgba(234, 88, 12, 0.2), 0 6px 16px -6px rgba(234, 88, 12, 0.5);
}

.btn-orange:hover:not(:disabled) {
  background: #c2410c;
}

.btn-blue {
  background: #1d4ed8;
  color: #ffffff;
  box-shadow: 0 1px 2px rgba(29, 78, 216, 0.2), 0 6px 16px -6px rgba(29, 78, 216, 0.5);
}

.btn-blue:hover:not(:disabled) {
  background: #1e40af;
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

.scanner-card {
  padding: 18px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.camera-stage {
  position: relative;
  width: 100%;
  aspect-ratio: 1 / 1;
  border-radius: 14px;
  overflow: hidden;
  background: #0f172a;
}

.camera-stage :deep(video),
.camera-stage :deep(canvas) {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.reticle {
  pointer-events: none;
  position: absolute;
  inset: 16%;
}

.corner {
  position: absolute;
  width: 24px;
  height: 24px;
  border-color: #ffffff;
  border-style: solid;
  border-width: 0;
}

.tl {
  top: 0;
  left: 0;
  border-top-width: 3px;
  border-left-width: 3px;
  border-top-left-radius: 8px;
}

.tr {
  top: 0;
  right: 0;
  border-top-width: 3px;
  border-right-width: 3px;
  border-top-right-radius: 8px;
}

.bl {
  bottom: 0;
  left: 0;
  border-bottom-width: 3px;
  border-left-width: 3px;
  border-bottom-left-radius: 8px;
}

.br {
  bottom: 0;
  right: 0;
  border-bottom-width: 3px;
  border-right-width: 3px;
  border-bottom-right-radius: 8px;
}

.camera-caption {
  position: absolute;
  left: 12px;
  right: 12px;
  bottom: 10px;
  margin: 0;
  padding: 6px 10px;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.72);
  color: #f8fafc;
  font-size: 12px;
  font-weight: 500;
  text-align: center;
  backdrop-filter: blur(4px);
}

.scanner-ready {
  padding: 18px 14px;
  border-radius: 14px;
  background: var(--surface-subtle);
  border: 1px dashed #cbd5e1;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 10px;
}

.ready-icon {
  width: 48px;
  height: 48px;
  border-radius: 12px;
  background: var(--primary-soft);
  color: var(--primary);
  display: grid;
  place-items: center;
}

.ready-copy h2 {
  margin: 0;
  font-size: 15px;
  font-weight: 600;
}

.ready-copy p {
  margin: 4px 0 0;
  font-size: 13px;
  line-height: 1.45;
  color: var(--text-muted);
}

.scan-footer {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 12px;
  color: var(--text-muted);
  padding-top: 2px;
}

.reason-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.reason-actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.reason-box {
  display: flex;
  flex-direction: column;
  gap: 6px;
  text-align: left;
}

.reason-box label {
  font-size: 13px;
  font-weight: 600;
  color: #c2410c;
}

.reason-box input {
  width: 100%;
  padding: 11px 13px;
  border: 1px solid #fed7aa;
  border-radius: var(--radius-md);
  background: #fff7ed;
  color: var(--text);
  font-size: 14px;
  outline: none;
}

.reason-box input:focus {
  background: var(--surface);
  border-color: #ea580c;
  box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.14);
}

.completed-stage {
  padding: 26px 16px 20px;
  border-radius: 14px;
  background: linear-gradient(180deg, #ecfdf5 0%, #eff6ff 100%);
  border: 1px solid #bbf7d0;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 16px;
}

.sticker-wrap {
  position: relative;
  width: 96px;
  height: 96px;
  display: grid;
  place-items: center;
}

.sticker-halo {
  position: absolute;
  inset: 4px;
  border-radius: 999px;
  background: rgba(16, 185, 129, 0.22);
  animation: stickerPulse 2.2s ease-in-out infinite;
}

.sticker-badge {
  position: relative;
  width: 78px;
  height: 78px;
  border-radius: 999px;
  background: linear-gradient(135deg, #10b981, #059669);
  color: #ffffff;
  display: grid;
  place-items: center;
  box-shadow: 0 12px 26px -8px rgba(5, 150, 105, 0.55);
  animation: stickerPop 0.55s cubic-bezier(0.22, 1.35, 0.36, 1) both, stickerFloat 3s ease-in-out 0.6s infinite;
}

.sticker-check {
  stroke-dasharray: 30;
  stroke-dashoffset: 30;
  animation: stickerDraw 0.45s ease-out 0.22s forwards;
}

.sticker-sparkle {
  position: absolute;
  font-size: 14px;
  color: #059669;
  animation: sparkleTwinkle 2.4s ease-in-out infinite;
}

.sticker-sparkle.s1 {
  top: 4px;
  right: 8px;
  animation-delay: 0s;
}

.sticker-sparkle.s2 {
  bottom: 8px;
  left: 4px;
  font-size: 12px;
  color: #1d4ed8;
  animation-delay: 0.7s;
}

.sticker-sparkle.s3 {
  top: 14px;
  left: 6px;
  font-size: 10px;
  color: #10b981;
  animation-delay: 1.3s;
}

.completed-copy h2 {
  margin: 0;
  font-size: 19px;
  font-weight: 700;
  color: #065f46;
}

.completed-copy p {
  margin: 5px 0 0;
  font-size: 13px;
  line-height: 1.45;
  color: #047857;
}

@keyframes stickerPop {
  0% {
    transform: scale(0.5);
    opacity: 0;
  }
  100% {
    transform: scale(1);
    opacity: 1;
  }
}

@keyframes stickerFloat {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-4px);
  }
}

@keyframes stickerPulse {
  0%,
  100% {
    transform: scale(0.95);
    opacity: 0.55;
  }
  50% {
    transform: scale(1.1);
    opacity: 0.15;
  }
}

@keyframes stickerDraw {
  to {
    stroke-dashoffset: 0;
  }
}

@keyframes sparkleTwinkle {
  0%,
  100% {
    transform: scale(0.75) rotate(0deg);
    opacity: 0.4;
  }
  50% {
    transform: scale(1.2) rotate(18deg);
    opacity: 1;
  }
}
</style>
