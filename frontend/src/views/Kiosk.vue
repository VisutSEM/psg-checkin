<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import QRCode from 'qrcode'
import { api } from '../api'

const route = useRoute()
const canvas = ref(null)
const branch = ref('')
const qrValue = ref('')
const error = ref('')
const now = ref(new Date())

let refreshTimer
let clockTimer

const localTime = computed(() =>
  now.value.toLocaleTimeString('en-GB', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
  }),
)

const localDate = computed(() =>
  now.value.toLocaleDateString('en-GB', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }),
)

async function refresh() {
  try {
    const data = await api(`/kiosk/${route.params.id}/qr`, { headers: { 'X-Kiosk-Key': route.hash.slice(1) } })
    branch.value = data.branch
    error.value = ''
    if (data.qr !== qrValue.value) {
      qrValue.value = data.qr
      await nextTick()
      if (canvas.value) {
        await QRCode.toCanvas(canvas.value, data.qr, { width: 320, margin: 2 })
      }
    }
  } catch (e) {
    error.value = e.message
  }
}

function downloadPng() {
  if (!canvas.value) return
  const link = document.createElement('a')
  link.href = canvas.value.toDataURL('image/png')
  link.download = `psg-checkin-branch-${route.params.id}.png`
  link.click()
}

function printPoster() {
  window.print()
}

onMounted(() => {
  refresh()
  refreshTimer = setInterval(refresh, 60000)
  clockTimer = setInterval(() => {
    now.value = new Date()
  }, 1000)
})

onUnmounted(() => {
  clearInterval(refreshTimer)
  clearInterval(clockTimer)
})
</script>

<template>
  <div class="kiosk-shell">
    <div class="kiosk-container">
      <header class="kiosk-header">
        <div class="kiosk-branch">
          <div class="kiosk-badge-row">
            <span class="kiosk-brand">PSG-Checkin</span>
            <span class="live-pill" :class="{ offline: !!error }">
              <span class="live-dot" aria-hidden="true"></span>
              {{ error ? 'Check Kiosk Key' : 'Branch QR' }}
            </span>
          </div>
          <h1>{{ branch || 'Branch Check-in Kiosk' }}</h1>
        </div>

        <div class="kiosk-clock">
          <div class="clock-time">{{ localTime }}</div>
          <div class="clock-date">{{ localDate }}</div>
        </div>
      </header>

      <main class="kiosk-stage">
        <div v-if="error" class="alert alert-error kiosk-error" role="alert">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="8" x2="12" y2="12" />
            <line x1="12" y1="16" x2="12.01" y2="16" />
          </svg>
          <span>{{ error }}</span>
        </div>

        <div class="qr-card">
          <div class="qr-frame">
            <canvas ref="canvas"></canvas>
          </div>

          <p class="static-label">Permanent branch QR • Does not expire</p>

          <div v-if="qrValue" class="poster-actions no-print">
            <button type="button" class="btn btn-secondary btn-sm" @click="downloadPng">Download PNG</button>
            <button type="button" class="btn btn-primary btn-sm" @click="printPoster">Print Poster</button>
          </div>

          <div class="steps-strip">
            <span><strong>1.</strong> Open PSG-Checkin</span>
            <span><strong>2.</strong> Tap Scan QR</span>
            <span><strong>3.</strong> Allow GPS location</span>
          </div>
        </div>
      </main>
    </div>
  </div>
</template>

<style scoped>
.kiosk-shell {
  min-height: 100dvh;
  background:
    radial-gradient(circle at 50% 0%, rgba(37, 99, 235, 0.24), transparent 55%),
    #0f172a;
  color: #f8fafc;
  padding: 24px 20px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.kiosk-container {
  width: 100%;
  max-width: 720px;
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.kiosk-header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 16px;
}

.kiosk-badge-row {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 6px;
}

.kiosk-brand {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #93c5fd;
}

.live-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: 999px;
  background: rgba(16, 185, 129, 0.14);
  border: 1px solid rgba(52, 211, 153, 0.35);
  color: #6ee7b7;
  font-size: 12px;
  font-weight: 600;
}

.live-pill.offline {
  background: rgba(239, 68, 68, 0.16);
  border-color: rgba(248, 113, 113, 0.4);
  color: #fca5a5;
}

.live-dot {
  width: 7px;
  height: 7px;
  border-radius: 999px;
  background: currentColor;
}

.kiosk-branch h1 {
  margin: 0;
  font-size: clamp(24px, 4vw, 34px);
  font-weight: 700;
  letter-spacing: -0.02em;
}

.kiosk-clock {
  text-align: right;
}

.clock-time {
  font-size: clamp(26px, 4vw, 36px);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.02em;
  line-height: 1.05;
}

.clock-date {
  margin-top: 4px;
  font-size: 13px;
  color: #94a3b8;
}

.kiosk-stage {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 14px;
}

.kiosk-error {
  width: 100%;
  max-width: 440px;
}

.qr-card {
  width: 100%;
  max-width: 440px;
  background: #ffffff;
  color: var(--text);
  border-radius: 24px;
  padding: 28px 24px 22px;
  box-shadow: 0 24px 54px -18px rgba(0, 0, 0, 0.55);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
}

.qr-frame {
  padding: 12px;
  border-radius: 18px;
  border: 1px solid var(--border);
  background: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
}

.qr-frame canvas {
  display: block;
  max-width: 100%;
  height: auto !important;
}

.static-label {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-muted);
}

.poster-actions {
  display: flex;
  gap: 10px;
  width: 100%;
}

.btn-sm {
  padding: 10px 14px;
  font-size: 13px;
}

.steps-strip {
  width: 100%;
  padding-top: 14px;
  border-top: 1px solid var(--border);
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px 16px;
  font-size: 12px;
  color: var(--text-secondary);
}

@media (max-width: 560px) {
  .kiosk-clock {
    text-align: left;
  }
}

@media print {
  .kiosk-shell {
    background: #ffffff;
    color: #0f172a;
    padding: 0;
  }
  .kiosk-clock,
  .live-pill,
  .no-print {
    display: none;
  }
  .kiosk-brand {
    color: #1d4ed8;
  }
  .qr-card {
    box-shadow: none;
    border: 2px solid #e2e8f0;
  }
}
</style>
