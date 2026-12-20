<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { session } from '../session'

const route = useRoute()
const router = useRouter()

const rootEl = ref(null)
const itemEls = ref([])
const itemRects = ref([])
const ready = ref(false)
const dragging = ref(false)
const dragPos = ref(0)
const previewIndex = ref(0)
const overrideIndex = ref(null)

let pointerState = null
let overrideTimer = null
let suppressClick = false
let suppressTimer = null
let measureRaf = 0
let resizeObserver = null

const homeItem = { id: 'home', label: 'Check In', to: '/' }
const accountItem = { id: 'account', label: 'Account', to: '/account' }
const staffItem = { id: 'staff', label: 'Staff', to: '/admin' }
const hrItem = { id: 'hr', label: 'HR', to: { path: '/admin', query: { tab: 'hr' } } }
const branchesItem = { id: 'branches', label: 'Branches', to: { path: '/admin', query: { tab: 'branches' } } }

const items = computed(() => {
  const role = session.user?.role
  if (role === 'admin') return [homeItem, staffItem, hrItem, branchesItem, accountItem]
  if (role === 'hr') return [homeItem, staffItem, accountItem]
  return [homeItem, accountItem]
})

const activeIndex = computed(() => {
  const list = items.value
  if (route.path === '/') return 0
  if (route.path === '/account') return Math.max(0, list.findIndex((item) => item.id === 'account'))
  if (route.path === '/admin') {
    const requested = typeof route.query.tab === 'string' ? route.query.tab : 'staff'
    const index = list.findIndex((item) => item.id === requested)
    if (index >= 0) return index
    return Math.max(0, list.findIndex((item) => item.id === 'staff'))
  }
  return 0
})

const lensIndex = computed(() => (dragging.value ? dragPos.value : (overrideIndex.value ?? activeIndex.value)))
const visualIndex = computed(() => {
  const index = dragging.value ? previewIndex.value : (overrideIndex.value ?? activeIndex.value)
  return Math.max(0, Math.min(items.value.length - 1, Math.round(index)))
})

function setItemRef(el, index) {
  if (el) itemEls.value[index] = el
}

function clampPosition(value) {
  return Math.max(0, Math.min(items.value.length - 1, value))
}

function centerAt(index) {
  const rect = itemRects.value[index]
  return rect.left + rect.width / 2
}

function geometryAt(position) {
  const rects = itemRects.value
  if (!rects.length) return { x: 0, y: 0, width: 0, height: 0 }

  const p = Math.max(0, Math.min(rects.length - 1, position))
  const i = Math.floor(p)
  const j = Math.min(i + 1, rects.length - 1)
  const t = p - i
  const center = centerAt(i) + (centerAt(j) - centerAt(i)) * t
  let width = rects[i].width + (rects[j].width - rects[i].width) * t
  if (dragging.value) width += Math.sin(Math.PI * t) * 7

  return {
    x: center - width / 2,
    y: rects[i].top,
    width,
    height: rects[i].height,
  }
}

const lensStyle = computed(() => {
  const geometry = geometryAt(lensIndex.value)
  return {
    width: `${geometry.width}px`,
    height: `${geometry.height}px`,
    transform: `translate3d(${geometry.x}px, ${geometry.y}px, 0)`,
    opacity: ready.value && itemRects.value.length ? 1 : 0,
  }
})

function measure() {
  const root = rootEl.value
  if (!root) return
  const rootRect = root.getBoundingClientRect()
  const els = itemEls.value.slice(0, items.value.length)
  itemRects.value = els.map((el) => {
    const rect = el.getBoundingClientRect()
    return {
      left: rect.left - rootRect.left,
      top: rect.top - rootRect.top,
      width: rect.width,
      height: rect.height,
    }
  })
  if (!ready.value && itemRects.value.length) {
    requestAnimationFrame(() => {
      ready.value = true
    })
  }
}

function scheduleMeasure() {
  cancelAnimationFrame(measureRaf)
  measureRaf = requestAnimationFrame(measure)
}

function positionFromClientX(clientX) {
  const root = rootEl.value
  const rects = itemRects.value
  if (!root || !rects.length) return activeIndex.value
  if (rects.length === 1) return 0

  const x = clientX - root.getBoundingClientRect().left
  if (x <= centerAt(0)) return 0
  for (let i = 0; i < rects.length - 1; i += 1) {
    const start = centerAt(i)
    const end = centerAt(i + 1)
    if (x <= end) return i + Math.max(0, Math.min(1, (x - start) / (end - start)))
  }
  return rects.length - 1
}

function vibrate(duration) {
  if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
    try {
      navigator.vibrate(duration)
    } catch {
      // Vibration is a progressive enhancement only.
    }
  }
}

function updateDrag(clientX) {
  dragPos.value = clampPosition(positionFromClientX(clientX))
  const nextIndex = Math.round(dragPos.value)
  if (nextIndex !== previewIndex.value) {
    previewIndex.value = nextIndex
    vibrate(4)
  }
}

function select(index) {
  const list = items.value
  const next = Math.max(0, Math.min(list.length - 1, index))
  const target = list[next]
  if (!target) return

  if (next === activeIndex.value) {
    overrideIndex.value = null
    return
  }

  overrideIndex.value = next
  clearTimeout(overrideTimer)
  overrideTimer = setTimeout(() => {
    if (overrideIndex.value === next && activeIndex.value !== next) overrideIndex.value = null
  }, 900)
  vibrate(6)
  router.push(target.to).catch(() => {})
}

function onPointerDown(event, index) {
  if (event.pointerType === 'mouse' && event.button !== 0) return
  if (pointerState) return

  suppressClick = false
  clearTimeout(suppressTimer)
  pointerState = {
    id: event.pointerId,
    el: event.currentTarget,
    startX: event.clientX,
    startY: event.clientY,
    moved: false,
  }
  dragPos.value = index
  previewIndex.value = index
  try {
    event.currentTarget.setPointerCapture(event.pointerId)
  } catch {
    // Pointer capture is not available in every browser.
  }
}

function onPointerMove(event) {
  const state = pointerState
  if (!state || state.id !== event.pointerId) return

  const dx = event.clientX - state.startX
  const dy = event.clientY - state.startY
  if (!state.moved) {
    if (Math.abs(dx) < 5) return
    if (Math.abs(dy) > Math.abs(dx) * 1.25) return
    state.moved = true
    dragging.value = true
  }
  if (event.cancelable) event.preventDefault()
  updateDrag(event.clientX)
}

function finishPointer(event, cancelled) {
  const state = pointerState
  if (!state || state.id !== event.pointerId) return
  pointerState = null
  try {
    state.el.releasePointerCapture(event.pointerId)
  } catch {
    // Already released by the browser.
  }
  if (!state.moved) return

  suppressClick = true
  clearTimeout(suppressTimer)
  suppressTimer = setTimeout(() => {
    suppressClick = false
  }, 400)

  if (cancelled) {
    dragging.value = false
    dragPos.value = activeIndex.value
    previewIndex.value = activeIndex.value
    return
  }

  const target = previewIndex.value
  dragPos.value = positionFromClientX(event.clientX)
  dragging.value = false
  select(target)
}

function onPointerCancel(event) {
  finishPointer(event, true)
}

function onClick(event, index) {
  if (suppressClick) {
    event.preventDefault()
    event.stopPropagation()
    return
  }
  select(index)
}

function onKeydown(event) {
  if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return
  const count = items.value.length
  if (count < 2) return
  event.preventDefault()

  let next = activeIndex.value
  if (event.key === 'ArrowLeft') next = (next - 1 + count) % count
  if (event.key === 'ArrowRight') next = (next + 1) % count
  if (event.key === 'Home') next = 0
  if (event.key === 'End') next = count - 1

  select(next)
  nextTick(() => itemEls.value[next]?.focus())
}

watch(activeIndex, (next, previous) => {
  if (next !== previous) overrideIndex.value = null
  nextTick(scheduleMeasure)
})

watch(
  () => items.value.map((item) => item.id).join(','),
  async () => {
    await nextTick()
    itemEls.value = itemEls.value.slice(0, items.value.length)
    dragPos.value = activeIndex.value
    previewIndex.value = activeIndex.value
    overrideIndex.value = null
    scheduleMeasure()
  },
)

onMounted(async () => {
  await nextTick()
  measure()
  if (typeof ResizeObserver !== 'undefined' && rootEl.value) {
    resizeObserver = new ResizeObserver(scheduleMeasure)
    resizeObserver.observe(rootEl.value)
  }
  window.addEventListener('resize', scheduleMeasure)
  window.addEventListener('orientationchange', scheduleMeasure)
  document.fonts?.ready.then(scheduleMeasure)
})

onUnmounted(() => {
  cancelAnimationFrame(measureRaf)
  clearTimeout(overrideTimer)
  clearTimeout(suppressTimer)
  resizeObserver?.disconnect()
  window.removeEventListener('resize', scheduleMeasure)
  window.removeEventListener('orientationchange', scheduleMeasure)
})
</script>

<template>
  <nav
    ref="rootEl"
    class="glass-nav"
    :class="{ 'is-dragging': dragging }"
    aria-label="Primary navigation"
    @keydown="onKeydown"
  >
    <span class="glass-nav__glow" aria-hidden="true"></span>

    <span class="glass-nav__lens" :style="lensStyle" aria-hidden="true"></span>

    <div class="glass-nav__track">
      <button
        v-for="(item, index) in items"
        :key="item.id"
        :ref="(el) => setItemRef(el, index)"
        type="button"
        class="glass-tab"
        :class="{ active: visualIndex === index }"
        :aria-current="activeIndex === index ? 'page' : undefined"
        :aria-label="item.label"
        :data-tab="item.id"
        @pointerdown="onPointerDown($event, index)"
        @pointermove="onPointerMove"
        @pointerup="finishPointer($event, false)"
        @pointercancel="onPointerCancel"
        @click="onClick($event, index)"
      >
        <span class="glass-tab__icon" aria-hidden="true">
          <svg
            v-if="item.id === 'home'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16" />
            <rect x="8" y="8" width="3" height="3" rx=".6" />
            <rect x="13" y="8" width="3" height="3" rx=".6" />
            <rect x="8" y="13" width="3" height="3" rx=".6" />
            <path d="M13 13h3v3h-3z" />
          </svg>

          <svg
            v-else-if="item.id === 'staff'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="9" cy="8" r="3.2" />
            <path d="M3.5 19.5c.4-3.2 2.5-5 5.5-5s5.1 1.8 5.5 5" />
            <path d="M16 5.2a3 3 0 0 1 0 5.8M17.5 14.8c1.7.6 2.8 2.1 3 4.2" />
          </svg>

          <svg
            v-else-if="item.id === 'hr'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <rect x="3" y="5" width="18" height="14" rx="3" />
            <circle cx="9" cy="11" r="2.2" />
            <path d="M5.8 16.2c.5-1.5 1.7-2.3 3.2-2.3s2.7.8 3.2 2.3M14.5 10h3.5M14.5 13.5h2.5" />
          </svg>

          <svg
            v-else-if="item.id === 'branches'"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <path d="M4 21V6.3L12 3v18M12 9h7a1 1 0 0 1 1 1v11M3 21h18" />
            <path d="M7.5 8.5h1M7.5 12h1M7.5 15.5h1M15.5 13h1M15.5 16.5h1M9.5 21v-3h2.5v3" />
          </svg>

          <svg
            v-else
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.9"
            stroke-linecap="round"
            stroke-linejoin="round"
          >
            <circle cx="12" cy="8" r="3.6" />
            <path d="M4.8 20c.5-3.7 3.2-5.8 7.2-5.8s6.7 2.1 7.2 5.8" />
          </svg>
        </span>
        <span class="glass-tab__label">{{ item.label }}</span>
      </button>
    </div>
  </nav>
</template>

<style scoped>
.glass-nav {
  position: fixed;
  left: 50%;
  bottom: calc(12px + env(safe-area-inset-bottom, 0px));
  z-index: 900;
  width: min(calc(100vw - 24px), 440px);
  padding: 5px;
  border-radius: 999px;
  transform: translateX(-50%);
  isolation: isolate;
  background:
    linear-gradient(180deg, rgba(255, 255, 255, 0.68) 0%, rgba(255, 255, 255, 0.36) 48%, rgba(255, 255, 255, 0.5) 100%);
  border: 1px solid rgba(255, 255, 255, 0.72);
  box-shadow:
    0 22px 48px -16px rgba(15, 23, 42, 0.42),
    0 8px 24px -10px rgba(29, 78, 216, 0.24),
    inset 0 1px 0 rgba(255, 255, 255, 0.96),
    inset 0 -1px 0 rgba(255, 255, 255, 0.42),
    inset 0 0 0 1px rgba(255, 255, 255, 0.22);
  -webkit-backdrop-filter: blur(26px) saturate(190%) brightness(1.05);
  backdrop-filter: blur(26px) saturate(190%) brightness(1.05);
  touch-action: pan-y;
  user-select: none;
  -webkit-user-select: none;
  -webkit-touch-callout: none;
  -webkit-tap-highlight-color: transparent;
  animation: glassNavEnter 0.5s cubic-bezier(0.22, 1, 0.36, 1) both;
}

.glass-nav::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 3;
  padding: 1px;
  border-radius: inherit;
  background: linear-gradient(
    135deg,
    rgba(255, 255, 255, 0.98) 0%,
    rgba(255, 255, 255, 0.12) 34%,
    rgba(147, 197, 253, 0.64) 68%,
    rgba(255, 255, 255, 0.88) 100%
  );
  -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
  -webkit-mask-composite: xor;
  mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
  mask-composite: exclude;
  pointer-events: none;
  opacity: 0.86;
}

.glass-nav::after {
  content: '';
  position: absolute;
  top: 1px;
  left: 20px;
  right: 20px;
  z-index: 3;
  height: 1px;
  border-radius: 999px;
  background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.98) 22%, rgba(255, 255, 255, 0.96) 78%, transparent);
  pointer-events: none;
  opacity: 0.92;
}

.glass-nav__glow {
  position: absolute;
  inset: 8px -18px -20px;
  z-index: 0;
  border-radius: 999px;
  background: radial-gradient(60% 65% at 50% 55%, rgba(59, 130, 246, 0.3), rgba(255, 255, 255, 0) 72%);
  filter: blur(20px);
  pointer-events: none;
}

.glass-nav__lens {
  position: absolute;
  top: 0;
  left: 0;
  z-index: 1;
  border-radius: 999px;
  pointer-events: none;
  opacity: 0;
  background:
    radial-gradient(
      120% 150% at 18% 0%,
      rgba(255, 255, 255, 0.98) 0%,
      rgba(255, 255, 255, 0.48) 38%,
      rgba(255, 255, 255, 0.12) 66%,
      rgba(255, 255, 255, 0.36) 100%
    ),
    linear-gradient(180deg, rgba(219, 234, 254, 0.8) 0%, rgba(255, 255, 255, 0.46) 48%, rgba(191, 219, 254, 0.58) 100%);
  box-shadow:
    0 12px 24px -10px rgba(29, 78, 216, 0.44),
    0 3px 8px rgba(15, 23, 42, 0.1),
    inset 0 1.5px 0 rgba(255, 255, 255, 0.98),
    inset 0 -1.5px 2px rgba(255, 255, 255, 0.42),
    inset 0 0 0 1px rgba(255, 255, 255, 0.56);
  -webkit-backdrop-filter: blur(14px) saturate(190%) brightness(1.08);
  backdrop-filter: blur(14px) saturate(190%) brightness(1.08);
  transition:
    transform 0.48s cubic-bezier(0.22, 1.3, 0.36, 1),
    width 0.48s cubic-bezier(0.22, 1.3, 0.36, 1),
    opacity 0.2s ease;
  will-change: transform, width;
}

.glass-nav__lens::before {
  content: '';
  position: absolute;
  inset: 1px 3px auto;
  height: 48%;
  border-radius: 999px 999px 50% 50% / 999px 999px 100% 100%;
  background: linear-gradient(180deg, rgba(255, 255, 255, 0.95) 0%, rgba(255, 255, 255, 0.14) 72%, rgba(255, 255, 255, 0) 100%);
  pointer-events: none;
}

.glass-nav__lens::after {
  content: '';
  position: absolute;
  inset: auto 14px 2px;
  height: 38%;
  border-radius: 999px;
  background: linear-gradient(180deg, rgba(255, 255, 255, 0), rgba(255, 255, 255, 0.52));
  filter: blur(2px);
  pointer-events: none;
}

.glass-nav.is-dragging .glass-nav__lens {
  transition: opacity 0.2s ease;
  -webkit-backdrop-filter: blur(12px) saturate(200%) brightness(1.12);
  backdrop-filter: blur(12px) saturate(200%) brightness(1.12);
  box-shadow:
    0 14px 28px -10px rgba(29, 78, 216, 0.5),
    0 4px 10px rgba(15, 23, 42, 0.12),
    inset 0 1.5px 0 rgba(255, 255, 255, 1),
    inset 0 -1.5px 2px rgba(255, 255, 255, 0.5),
    inset 0 0 0 1px rgba(255, 255, 255, 0.65);
}

.glass-nav__track {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: stretch;
}

.glass-tab {
  position: relative;
  z-index: 2;
  flex: 1 1 0;
  min-width: 0;
  height: 56px;
  margin: 0;
  padding: 7px 2px 6px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #475569;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  font-size: 10.5px;
  font-weight: 600;
  line-height: 1;
  letter-spacing: -0.01em;
  cursor: pointer;
  outline: none;
  touch-action: pan-y;
  -webkit-tap-highlight-color: transparent;
  transition: color 0.24s ease;
}

.glass-tab:hover {
  color: #1e293b;
}

.glass-tab.active {
  color: var(--primary);
}

.glass-tab:focus-visible {
  box-shadow: inset 0 0 0 2px rgba(29, 78, 216, 0.55);
}

.glass-tab__icon {
  width: 24px;
  height: 24px;
  display: grid;
  place-items: center;
  transition: transform 0.32s cubic-bezier(0.22, 1.3, 0.36, 1);
}

.glass-tab__icon svg {
  width: 22px;
  height: 22px;
  display: block;
}

.glass-tab.active .glass-tab__icon {
  transform: translateY(-1px) scale(1.06);
}

.glass-tab__label {
  display: block;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  transition: transform 0.32s cubic-bezier(0.22, 1.3, 0.36, 1);
}

.glass-tab.active .glass-tab__label {
  font-weight: 700;
}

@keyframes glassNavEnter {
  from {
    opacity: 0;
    transform: translateX(-50%) translateY(16px) scale(0.96);
  }
  to {
    opacity: 1;
    transform: translateX(-50%) translateY(0) scale(1);
  }
}

@supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
  .glass-nav {
    background: rgba(255, 255, 255, 0.96);
  }

  .glass-nav__lens {
    background: linear-gradient(180deg, #ffffff, #dbeafe);
  }
}

@media (prefers-reduced-motion: reduce) {
  .glass-nav {
    animation: none;
  }

  .glass-nav__lens,
  .glass-tab,
  .glass-tab__icon,
  .glass-tab__label {
    transition-duration: 0.01ms !important;
  }
}

@media print {
  .glass-nav {
    display: none !important;
  }
}
</style>
