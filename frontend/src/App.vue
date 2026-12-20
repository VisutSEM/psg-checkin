<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BottomNav from './components/BottomNav.vue'
import { clearSession, loadSession, session } from './session'

const route = useRoute()
const router = useRouter()
const showSplash = ref(true)
const showBottomNav = computed(
  () => Boolean(route.meta.nav) && Boolean(localStorage.getItem('token')) && Boolean(session.user),
)
let splashTimer = null

const preventGesture = (e) => e.preventDefault()
const preventPinchMove = (e) => {
  if (e.touches && e.touches.length > 1) e.preventDefault()
}
const preventWheelZoom = (e) => {
  if (e.ctrlKey || e.metaKey) e.preventDefault()
}
const preventKeyZoom = (e) => {
  if ((e.ctrlKey || e.metaKey) && ['+', '-', '=', '0'].includes(e.key)) e.preventDefault()
}

onMounted(async () => {
  document.addEventListener('gesturestart', preventGesture, { passive: false })
  document.addEventListener('gesturechange', preventGesture, { passive: false })
  document.addEventListener('gestureend', preventGesture, { passive: false })
  document.addEventListener('touchmove', preventPinchMove, { passive: false })
  window.addEventListener('wheel', preventWheelZoom, { passive: false })
  window.addEventListener('keydown', preventKeyZoom)

  const minDelay = new Promise((resolve) => {
    splashTimer = setTimeout(resolve, 2500)
  })
  const sessionTask = localStorage.getItem('token') ? loadSession().catch(() => {}) : Promise.resolve()
  await Promise.all([router.isReady(), sessionTask, minDelay])
  showSplash.value = false
})

watch(
  () => route.fullPath,
  () => {
    if (route.meta.auth && localStorage.getItem('token')) {
      loadSession().catch(() => {})
    } else if (!localStorage.getItem('token')) {
      clearSession()
    }
  },
)

onUnmounted(() => {
  clearTimeout(splashTimer)
  document.removeEventListener('gesturestart', preventGesture)
  document.removeEventListener('gesturechange', preventGesture)
  document.removeEventListener('gestureend', preventGesture)
  document.removeEventListener('touchmove', preventPinchMove)
  window.removeEventListener('wheel', preventWheelZoom)
  window.removeEventListener('keydown', preventKeyZoom)
})
</script>

<template>
  <Transition name="splash-fade">
    <div v-if="showSplash" class="splash-screen" role="status" aria-label="Loading PSG-Checkin">
      <div class="splash-content">
        <div class="splash-mark-wrap" aria-hidden="true">
          <span class="splash-ring"></span>
          <div class="splash-mark">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
              <rect x="3" y="3" width="7" height="7" rx="1.5" />
              <rect x="14" y="3" width="7" height="7" rx="1.5" />
              <rect x="3" y="14" width="7" height="7" rx="1.5" />
              <path d="M14 14h7v7h-7z" />
            </svg>
          </div>
        </div>

        <div class="splash-copy">
          <h1 class="splash-title">PSG-Checkin</h1>
          <p class="splash-subtitle">Branch Attendance</p>
        </div>

        <div class="splash-dots" aria-hidden="true">
          <span></span>
          <span></span>
          <span></span>
        </div>
      </div>
    </div>
  </Transition>

  <div class="app-frame" :class="{ 'with-bottom-nav': showBottomNav }">
    <RouterView />
    <BottomNav v-if="showBottomNav" />
  </div>
</template>

<style>
:root {
  --bg: #f1f5f9;
  --surface: #ffffff;
  --surface-subtle: #f8fafc;
  --border: #e2e8f0;
  --text: #0f172a;
  --text-secondary: #475569;
  --text-muted: #64748b;
  --primary: #1d4ed8;
  --primary-hover: #1e40af;
  --primary-soft: #eff6ff;
  --primary-border: #bfdbfe;
  --ok: #047857;
  --ok-bg: #ecfdf5;
  --ok-border: #a7f3d0;
  --err: #b91c1c;
  --err-bg: #fef2f2;
  --err-border: #fecaca;
  --warn: #b45309;
  --warn-bg: #fffbeb;
  --warn-border: #fde68a;
  --radius-lg: 18px;
  --radius-md: 12px;
  --shadow-card: 0 1px 2px rgba(15, 23, 42, 0.04), 0 14px 34px -14px rgba(15, 23, 42, 0.12);
}

*,
*::before,
*::after {
  box-sizing: border-box;
}

html,
body {
  margin: 0;
  min-height: 100%;
  background: var(--bg);
  color: var(--text);
  font-family: 'Inter', 'Noto Sans Thai', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
  -webkit-font-smoothing: antialiased;
  -moz-osx-font-smoothing: grayscale;
  touch-action: pan-x pan-y;
  -webkit-text-size-adjust: 100%;
}

button,
input,
a {
  touch-action: manipulation;
}

button,
input {
  font-family: inherit;
}

.mobile-shell {
  min-height: 100dvh;
  background:
    radial-gradient(circle at top center, rgba(29, 78, 216, 0.08), transparent 52%),
    var(--bg);
  padding: max(16px, env(safe-area-inset-top)) 16px max(24px, env(safe-area-inset-bottom));
  display: flex;
  flex-direction: column;
  align-items: center;
}

.mobile-inner {
  width: 100%;
  max-width: 440px;
}

.app-frame.with-bottom-nav .mobile-shell {
  padding-bottom: calc(104px + env(safe-area-inset-bottom, 0px));
}

.app-frame.with-bottom-nav .admin-shell {
  padding-bottom: calc(116px + env(safe-area-inset-bottom, 0px));
}

.card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-card);
}

.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  padding: 13px 18px;
  border-radius: var(--radius-md);
  border: 1px solid transparent;
  font-size: 15px;
  font-weight: 600;
  line-height: 1.2;
  cursor: pointer;
  transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.08s ease, box-shadow 0.15s ease;
}

.btn:active:not(:disabled) {
  transform: translateY(1px);
}

.btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.btn-primary {
  background: var(--primary);
  color: #ffffff;
  box-shadow: 0 1px 2px rgba(29, 78, 216, 0.2), 0 6px 16px -6px rgba(29, 78, 216, 0.5);
}

.btn-primary:hover:not(:disabled) {
  background: var(--primary-hover);
}

.btn-secondary {
  background: var(--surface-subtle);
  color: var(--text);
  border-color: var(--border);
}

.btn-secondary:hover:not(:disabled) {
  background: #e2e8f0;
}

.btn-ghost {
  width: auto;
  padding: 8px 12px;
  background: transparent;
  color: var(--text-secondary);
  border-color: var(--border);
  font-size: 13px;
  font-weight: 600;
  border-radius: 10px;
}

.btn-ghost:hover:not(:disabled) {
  background: var(--surface);
  color: var(--text);
}

.btn-logout {
  width: auto;
  padding: 8px 12px;
  background: #dc2626;
  color: #ffffff;
  border-color: #dc2626;
  font-size: 13px;
  font-weight: 600;
  border-radius: 10px;
}

.btn-logout:hover:not(:disabled) {
  background: #b91c1c;
  border-color: #b91c1c;
}

.alert {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border-radius: var(--radius-md);
  border: 1px solid transparent;
  font-size: 14px;
  font-weight: 500;
  line-height: 1.45;
  text-align: left;
}

.alert-error {
  background: var(--err-bg);
  border-color: var(--err-border);
  color: var(--err);
}

.alert-ok {
  background: var(--ok-bg);
  border-color: var(--ok-border);
  color: var(--ok);
}

.alert-info {
  background: var(--primary-soft);
  border-color: var(--primary-border);
  color: var(--primary);
}

.spinner {
  width: 16px;
  height: 16px;
  border-radius: 999px;
  border: 2px solid currentColor;
  border-right-color: transparent;
  animation: spin 0.7s linear infinite;
  flex-shrink: 0;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.splash-screen {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: grid;
  place-items: center;
  padding: 24px;
  background:
    radial-gradient(circle at top center, rgba(29, 78, 216, 0.14), transparent 55%),
    var(--bg);
}

.splash-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 18px;
  animation: splashEnter 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.splash-mark-wrap {
  position: relative;
  width: 88px;
  height: 88px;
  display: grid;
  place-items: center;
}

.splash-ring {
  position: absolute;
  inset: 0;
  border-radius: 26px;
  background: rgba(29, 78, 216, 0.16);
  animation: splashPulse 1.6s ease-in-out infinite;
}

.splash-mark {
  position: relative;
  width: 72px;
  height: 72px;
  border-radius: 20px;
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  color: #ffffff;
  display: grid;
  place-items: center;
  box-shadow: 0 14px 30px -10px rgba(29, 78, 216, 0.55);
}

.splash-copy {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.splash-title {
  margin: 0;
  font-size: 24px;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--text);
}

.splash-subtitle {
  margin: 0;
  font-size: 13px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--text-muted);
}

.splash-dots {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin-top: 4px;
}

.splash-dots span {
  width: 7px;
  height: 7px;
  border-radius: 999px;
  background: var(--primary);
  opacity: 0.3;
  animation: splashDot 1.1s ease-in-out infinite;
}

.splash-dots span:nth-child(2) {
  animation-delay: 0.18s;
}

.splash-dots span:nth-child(3) {
  animation-delay: 0.36s;
}

.splash-fade-leave-active {
  transition: opacity 0.32s ease, transform 0.32s ease;
}

.splash-fade-leave-to {
  opacity: 0;
  transform: scale(1.02);
}

@keyframes splashEnter {
  from {
    opacity: 0;
    transform: translateY(8px) scale(0.96);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@keyframes splashPulse {
  0%,
  100% {
    transform: scale(0.95);
    opacity: 0.55;
  }
  50% {
    transform: scale(1.08);
    opacity: 0.15;
  }
}

@keyframes splashDot {
  0%,
  80%,
  100% {
    opacity: 0.25;
    transform: scale(0.85);
  }
  40% {
    opacity: 1;
    transform: scale(1.15);
  }
}

@media (prefers-reduced-motion: reduce) {
  .splash-content,
  .splash-ring,
  .splash-dots span {
    animation: none;
  }
  .splash-fade-leave-active {
    transition: opacity 0.15s ease;
  }
}
</style>
