<script setup>
import { onMounted, ref } from 'vue'
import QRCode from 'qrcode'
import { api } from '../../api'

const branches = ref([])
const form = ref(null)
const loading = ref(true)
const saving = ref(false)
const message = ref('')
const isError = ref(false)

const load = async () => {
  loading.value = true
  try {
    branches.value = await api('/admin/branches')
  } finally {
    loading.value = false
  }
}

const kioskUrl = (b) => `${location.origin}/kiosk/${b.id}#${b.kiosk_key}`

async function run(task) {
  message.value = ''
  isError.value = false
  try {
    await task()
  } catch (e) {
    isError.value = true
    message.value = e.message
  }
}

function edit(branch) {
  message.value = ''
  isError.value = false
  form.value = branch ? { ...branch } : { name: '', latitude: '', longitude: '', radius_m: 100, telegram_chat_id: '' }
}

const useMyLocation = () =>
  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      form.value.latitude = coords.latitude.toFixed(7)
      form.value.longitude = coords.longitude.toFixed(7)
    },
    () => {
      isError.value = true
      message.value = 'Please allow location access'
    },
    { enableHighAccuracy: true },
  )

const save = () =>
  run(async () => {
    if (saving.value) return
    saving.value = true
    try {
      const { id } = form.value
      await api(id ? `/admin/branches/${id}` : '/admin/branches', { method: id ? 'PUT' : 'POST', body: form.value })
      form.value = null
      await load()
      message.value = id ? 'Branch updated' : 'Branch created'
    } finally {
      saving.value = false
    }
  })

const copy = (b) =>
  run(async () => {
    await navigator.clipboard.writeText(kioskUrl(b))
    message.value = `Kiosk link copied for ${b.name}`
  })

const downloadQr = (b) =>
  run(async () => {
    const data = await api(`/kiosk/${b.id}/qr`, { headers: { 'X-Kiosk-Key': b.kiosk_key } })
    const url = await QRCode.toDataURL(data.qr, { width: 512, margin: 2 })
    const link = document.createElement('a')
    link.href = url
    link.download = `psg-checkin-branch-${b.id}.png`
    link.click()
    message.value = `QR PNG downloaded for ${b.name}`
  })

const reset = (b) =>
  run(async () => {
    if (!confirm(`Reset QR for ${b.name}? The old kiosk link and printed QR will stop working.`)) return
    await api(`/admin/branches/${b.id}/reset-kiosk`, { method: 'POST' })
    await load()
    message.value = `Branch QR and kiosk link rotated for ${b.name}`
  })

onMounted(() => run(load))
</script>

<template>
  <section class="card panel">
    <div class="panel-head">
      <div>
        <div class="heading-row">
          <h2>Branches</h2>
          <span class="count-pill">{{ branches.length }}</span>
        </div>
        <p class="panel-sub">Configure branch coordinates, GPS geofence radius, Telegram chat IDs, and permanent branch QR codes.</p>
      </div>

      <button v-if="!form" type="button" class="btn btn-primary btn-compact" @click="edit()">+ Add branch</button>
    </div>

    <div v-if="message" class="alert" :class="isError ? 'alert-error' : 'alert-ok'" role="status">
      <span>{{ message }}</span>
    </div>

    <form v-if="form" class="editor-form" @submit.prevent="save">
      <h3 class="form-title">{{ form.id ? `Edit ${form.name}` : 'New branch' }}</h3>

      <div class="form-grid">
        <div class="field field-full">
          <label for="branch-name">Branch name</label>
          <input id="branch-name" v-model="form.name" placeholder="e.g. Head Office" required />
        </div>

        <div class="field">
          <label for="branch-lat">Latitude</label>
          <input id="branch-lat" v-model="form.latitude" type="number" step="any" placeholder="13.7563" required />
        </div>

        <div class="field">
          <label for="branch-lng">Longitude</label>
          <input id="branch-lng" v-model="form.longitude" type="number" step="any" placeholder="100.5018" required />
        </div>

        <div class="field field-full">
          <button type="button" class="btn btn-secondary btn-compact" @click="useMyLocation">
            Use my current location
          </button>
        </div>

        <div class="field">
          <label for="branch-radius">Allowed radius (meters, 20–1000)</label>
          <input id="branch-radius" v-model.number="form.radius_m" type="number" min="20" max="1000" required />
        </div>

        <div class="field">
          <label for="branch-tg">Telegram chat ID</label>
          <input id="branch-tg" v-model="form.telegram_chat_id" placeholder="-100..." required />
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-compact" :disabled="saving">
          <span v-if="saving" class="spinner" aria-hidden="true"></span>
          <span>{{ saving ? 'Saving...' : 'Save branch' }}</span>
        </button>
        <button type="button" class="btn btn-secondary btn-compact" @click="form = null; message = ''">Cancel</button>
      </div>
    </form>

    <div v-else class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Branch</th>
            <th>Coordinates</th>
            <th>Radius</th>
            <th>Telegram ID</th>
            <th>Branch QR</th>
            <th class="col-action"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="loading">
            <td colspan="6" class="empty-cell">Loading branches...</td>
          </tr>
          <tr v-else-if="!branches.length">
            <td colspan="6" class="empty-cell">No branches configured yet.</td>
          </tr>
          <tr v-for="b in branches" :key="b.id">
            <td class="cell-name">{{ b.name }}</td>
            <td class="cell-mono">{{ Number(b.latitude).toFixed(5) }}, {{ Number(b.longitude).toFixed(5) }}</td>
            <td class="cell-mono">{{ b.radius_m }} m</td>
            <td class="cell-mono">{{ b.telegram_chat_id }}</td>
            <td>
              <div class="kiosk-actions">
                <a class="btn btn-ghost link-btn" :href="kioskUrl(b)" target="_blank" rel="noopener">Open</a>
                <button type="button" class="btn btn-ghost" @click="downloadQr(b)">Download QR</button>
                <button type="button" class="btn btn-ghost" @click="copy(b)">Copy link</button>
                <button type="button" class="btn btn-ghost btn-danger-ghost" @click="reset(b)">Reset</button>
              </div>
            </td>
            <td class="col-action">
              <button type="button" class="btn btn-ghost" @click="edit(b)">Edit</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.panel {
  padding: 22px;
  display: flex;
  flex-direction: column;
  gap: 18px;
}

.panel-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 14px;
}

.heading-row {
  display: flex;
  align-items: center;
  gap: 10px;
}

.panel-head h2 {
  margin: 0;
  font-size: 19px;
  font-weight: 700;
  letter-spacing: -0.01em;
}

.count-pill {
  padding: 2px 9px;
  border-radius: 999px;
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  color: var(--text-secondary);
  font-size: 12px;
  font-weight: 700;
}

.panel-sub {
  margin: 4px 0 0;
  font-size: 13px;
  color: var(--text-muted);
}

.btn-compact {
  width: auto;
  padding: 10px 16px;
  font-size: 14px;
}

.table-scroll {
  overflow-x: auto;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}

table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
  font-size: 14px;
}

th {
  background: var(--surface-subtle);
  color: var(--text-muted);
  font-size: 12px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 11px 14px;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}

td {
  padding: 12px 14px;
  border-bottom: 1px solid var(--border);
  vertical-align: middle;
}

tr:last-child td {
  border-bottom: none;
}

.cell-name {
  font-weight: 600;
  color: var(--text);
  white-space: nowrap;
}

.cell-mono {
  font-variant-numeric: tabular-nums;
  color: var(--text-secondary);
  font-size: 13px;
  white-space: nowrap;
}

.col-action {
  text-align: right;
  white-space: nowrap;
}

.empty-cell {
  text-align: center;
  color: var(--text-muted);
  padding: 28px 14px;
}

.kiosk-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.link-btn {
  text-decoration: none;
  color: var(--primary);
  border-color: var(--primary-border);
  background: var(--primary-soft);
}

.link-btn:hover {
  background: #dbeafe;
  color: var(--primary-hover);
}

.btn-danger-ghost:hover {
  color: var(--err);
  border-color: var(--err-border);
  background: var(--err-bg);
}

.editor-form {
  padding: 20px;
  border-radius: var(--radius-md);
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.form-title {
  margin: 0;
  font-size: 16px;
  font-weight: 700;
}

.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.field-full {
  grid-column: 1 / -1;
}

.field label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-secondary);
}

.field input {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface);
  color: var(--text);
  font-size: 14px;
  outline: none;
}

.field input:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
}

.form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

@media (max-width: 640px) {
  .form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
