<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { api, assetUrl } from '../../api'

const props = defineProps({ role: { type: String, required: true } })
const users = ref([])
const branches = ref([])
const form = ref(null)
const avatarFile = ref(null)
const previewUrl = ref('')
const removeAvatar = ref(false)
const search = ref('')
const loading = ref(true)
const saving = ref(false)
const error = ref('')

const title = computed(() => (props.role === 'hr' ? 'HR Accounts' : 'Staff Directory'))
const subtitle = computed(() =>
  props.role === 'hr'
    ? 'HR users can manage staff accounts, branch assignments, and attendance corrections.'
    : 'Create staff accounts, assign permitted branches, or deactivate former employees.',
)

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  if (!q) return users.value
  return users.value.filter((u) => `${u.name} ${u.email} ${u.phone ?? ''} ${u.position ?? ''}`.toLowerCase().includes(q))
})

const displayAvatar = computed(() => {
  if (previewUrl.value) return previewUrl.value
  if (removeAvatar.value) return null
  return assetUrl(form.value?.avatar_url)
})

function initials(name) {
  return (name || '?')
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase() ?? '')
    .join('')
}

function clearPreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
}

async function load() {
  loading.value = true
  try {
    const [u, b] = await Promise.all([api('/admin/users'), api('/admin/branches')])
    users.value = u.filter((x) => x.role === props.role)
    branches.value = b
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

function edit(user) {
  error.value = ''
  clearPreview()
  avatarFile.value = null
  removeAvatar.value = false
  form.value = user
    ? {
        ...user,
        phone: user.phone ?? '',
        position: user.position ?? '',
        password: '',
        branch_ids: user.branches.map((b) => b.id),
      }
    : {
        name: '',
        email: '',
        phone: '',
        position: '',
        password: '',
        role: props.role,
        is_active: true,
        branch_ids: [],
        avatar_url: null,
      }
}

function onFileChange(event) {
  const file = event.target.files?.[0]
  if (!file) return
  clearPreview()
  avatarFile.value = file
  removeAvatar.value = false
  previewUrl.value = URL.createObjectURL(file)
}

function clearAvatar() {
  clearPreview()
  avatarFile.value = null
  removeAvatar.value = true
}

async function save() {
  if (saving.value) return
  saving.value = true
  error.value = ''
  const { id } = form.value
  const fd = new FormData()
  fd.append('name', form.value.name)
  fd.append('email', form.value.email)
  fd.append('phone', form.value.phone ?? '')
  fd.append('position', form.value.position ?? '')
  fd.append('role', form.value.role)
  fd.append('is_active', form.value.is_active ? '1' : '0')
  if (form.value.password) fd.append('password', form.value.password)
  for (const branchId of form.value.branch_ids) {
    fd.append('branch_ids[]', String(branchId))
  }
  if (avatarFile.value) {
    fd.append('avatar', avatarFile.value)
  } else if (removeAvatar.value) {
    fd.append('remove_avatar', '1')
  }
  if (id) {
    fd.append('_method', 'PUT')
  }

  try {
    await api(id ? `/admin/users/${id}` : '/admin/users', { method: 'POST', body: fd })
    clearPreview()
    avatarFile.value = null
    removeAvatar.value = false
    form.value = null
    await load()
  } catch (e) {
    error.value = e.message
  } finally {
    saving.value = false
  }
}

onMounted(load)
onUnmounted(clearPreview)
</script>

<template>
  <section class="card panel">
    <div class="panel-head">
      <div>
        <div class="heading-row">
          <h2>{{ title }}</h2>
          <span class="count-pill">{{ users.length }}</span>
        </div>
        <p class="panel-sub">{{ subtitle }}</p>
      </div>

      <button v-if="!form" type="button" class="btn btn-primary btn-compact" @click="edit()">
        + Add {{ role === 'hr' ? 'HR' : 'staff' }}
      </button>
    </div>

    <div v-if="error" class="alert alert-error" role="alert">
      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <circle cx="12" cy="12" r="10" />
        <line x1="12" y1="8" x2="12" y2="12" />
        <line x1="12" y1="16" x2="12.01" y2="16" />
      </svg>
      <span>{{ error }}</span>
    </div>

    <form v-if="form" class="editor-form" @submit.prevent="save">
      <h3 class="form-title">{{ form.id ? `Edit ${form.name}` : `New ${role === 'hr' ? 'HR' : 'staff'} account` }}</h3>

      <div class="avatar-editor">
        <div class="avatar-preview">
          <img v-if="displayAvatar" :src="displayAvatar" :alt="form.name || 'Profile picture'" />
          <span v-else>{{ initials(form.name) }}</span>
        </div>
        <div class="avatar-controls">
          <label class="section-label" for="user-avatar">Profile picture (optional, max 2MB)</label>
          <div class="avatar-buttons">
            <label class="btn btn-secondary btn-compact file-btn" for="user-avatar">Choose image</label>
            <input
              id="user-avatar"
              type="file"
              accept="image/png,image/jpeg,image/webp"
              class="sr-only"
              @change="onFileChange"
            />
            <button v-if="displayAvatar" type="button" class="btn btn-ghost" @click="clearAvatar">Remove</button>
          </div>
        </div>
      </div>

      <div class="form-grid">
        <div class="field">
          <label for="user-name">Full name</label>
          <input id="user-name" v-model="form.name" placeholder="e.g. Somchai Jaidee" required />
        </div>

        <div class="field">
          <label for="user-email">Email address</label>
          <input id="user-email" v-model="form.email" type="email" placeholder="staff@company.com" required />
        </div>

        <div class="field">
          <label for="user-phone">Phone number (optional, can log in)</label>
          <input id="user-phone" v-model="form.phone" type="tel" placeholder="e.g. 012345678" />
        </div>

        <div class="field">
          <label for="user-position">Position (optional)</label>
          <input id="user-position" v-model="form.position" placeholder="e.g. Software Developer" />
        </div>

        <div class="field field-full">
          <label for="user-password">
            {{ form.id ? 'New password (leave blank to keep current)' : 'Password (minimum 8 characters)' }}
          </label>
          <input
            id="user-password"
            v-model="form.password"
            type="password"
            minlength="8"
            autocomplete="new-password"
            :placeholder="form.id ? 'Leave empty to keep unchanged' : 'At least 8 characters'"
            :required="!form.id"
          />
        </div>
      </div>

      <div class="field">
        <span class="section-label">Assigned branches</span>
        <div v-if="branches.length" class="branch-grid">
          <label v-for="b in branches" :key="b.id" class="check-chip" :class="{ checked: form.branch_ids.includes(b.id) }">
            <input v-model="form.branch_ids" type="checkbox" :value="b.id" />
            <span>{{ b.name }}</span>
          </label>
        </div>
        <p v-else class="hint-text">No branches created yet.</p>
      </div>

      <label class="active-toggle">
        <input v-model="form.is_active" type="checkbox" />
        <div>
          <strong>Active account</strong>
          <span>Inactive accounts cannot log in, while attendance history is preserved.</span>
        </div>
      </label>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary btn-compact" :disabled="saving">
          <span v-if="saving" class="spinner" aria-hidden="true"></span>
          <span>{{ saving ? 'Saving...' : 'Save account' }}</span>
        </button>
        <button type="button" class="btn btn-secondary btn-compact" @click="form = null; error = ''; clearPreview()">
          Cancel
        </button>
      </div>
    </form>

    <template v-else>
      <div class="toolbar">
        <div class="search-wrap">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="11" cy="11" r="8" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
          </svg>
          <input v-model="search" type="search" placeholder="Search by name, email, or phone..." aria-label="Search users" />
        </div>
      </div>

      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Staff</th>
              <th>Position</th>
              <th>Contact</th>
              <th>Branches</th>
              <th>Status</th>
              <th class="col-action"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="loading">
              <td colspan="6" class="empty-cell">Loading accounts...</td>
            </tr>
            <tr v-else-if="!filtered.length">
              <td colspan="6" class="empty-cell">
                {{ users.length ? 'No matching accounts.' : `No ${role === 'hr' ? 'HR' : 'staff'} accounts yet.` }}
              </td>
            </tr>
            <tr v-for="u in filtered" :key="u.id">
              <td>
                <div class="user-cell">
                  <div class="row-avatar">
                    <img v-if="u.avatar_url" :src="assetUrl(u.avatar_url)" :alt="u.name" />
                    <span v-else>{{ initials(u.name) }}</span>
                  </div>
                  <span class="cell-name">{{ u.name }}</span>
                </div>
              </td>
              <td class="cell-muted">{{ u.position || '-' }}</td>
              <td>
                <div class="contact-cell">
                  <span>{{ u.email }}</span>
                  <span v-if="u.phone" class="phone-sub">{{ u.phone }}</span>
                </div>
              </td>
              <td>
                <div v-if="u.branches.length" class="chip-list">
                  <span v-for="b in u.branches" :key="b.id" class="branch-pill">{{ b.name }}</span>
                </div>
                <span v-else class="cell-muted">Unassigned</span>
              </td>
              <td>
                <span class="status-pill" :class="u.is_active ? 'status-active' : 'status-inactive'">
                  {{ u.is_active ? 'Active' : 'Inactive' }}
                </span>
              </td>
              <td class="col-action">
                <button type="button" class="btn btn-ghost" @click="edit(u)">Edit</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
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

.toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
}

.search-wrap {
  position: relative;
  flex: 1;
  max-width: 360px;
  display: flex;
  align-items: center;
  color: var(--text-muted);
}

.search-wrap svg {
  position: absolute;
  left: 12px;
  pointer-events: none;
}

.search-wrap input {
  width: 100%;
  padding: 10px 12px 10px 36px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface-subtle);
  color: var(--text);
  font-size: 14px;
  outline: none;
}

.search-wrap input:focus {
  background: var(--surface);
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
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

.user-cell {
  display: flex;
  align-items: center;
  gap: 10px;
}

.row-avatar,
.avatar-preview {
  border-radius: 999px;
  background: var(--primary-soft);
  border: 1px solid var(--primary-border);
  color: var(--primary);
  font-weight: 700;
  display: grid;
  place-items: center;
  overflow: hidden;
  flex-shrink: 0;
}

.row-avatar {
  width: 34px;
  height: 34px;
  font-size: 12px;
}

.avatar-preview {
  width: 60px;
  height: 60px;
  font-size: 18px;
}

.row-avatar img,
.avatar-preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.contact-cell {
  display: flex;
  flex-direction: column;
  gap: 2px;
  color: var(--text-muted);
}

.phone-sub {
  font-size: 12px;
  font-variant-numeric: tabular-nums;
  color: var(--text-secondary);
}

.cell-name {
  font-weight: 600;
  color: var(--text);
  white-space: nowrap;
}

.cell-muted {
  color: var(--text-muted);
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

.chip-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.branch-pill {
  padding: 3px 9px;
  border-radius: 999px;
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  color: var(--text-secondary);
  font-size: 12px;
  font-weight: 500;
}

.status-pill {
  display: inline-flex;
  align-items: center;
  padding: 3px 9px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
}

.status-active {
  background: var(--ok-bg);
  border: 1px solid var(--ok-border);
  color: var(--ok);
}

.status-inactive {
  background: var(--surface-subtle);
  border: 1px solid var(--border);
  color: var(--text-muted);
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

.avatar-editor {
  display: flex;
  align-items: center;
  gap: 14px;
}

.avatar-controls {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.avatar-buttons {
  display: flex;
  align-items: center;
  gap: 8px;
}

.file-btn {
  display: inline-flex;
  padding: 8px 14px;
  font-size: 13px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  border: 0;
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

.field label,
.section-label {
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

.branch-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.check-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-radius: 10px;
  background: var(--surface);
  border: 1px solid var(--border);
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
  user-select: none;
}

.check-chip.checked {
  background: var(--primary-soft);
  border-color: var(--primary-border);
  color: var(--primary);
  font-weight: 600;
}

.check-chip input {
  width: auto;
  margin: 0;
}

.hint-text {
  margin: 0;
  font-size: 13px;
  color: var(--text-muted);
}

.active-toggle {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--surface);
  border: 1px solid var(--border);
  cursor: pointer;
}

.active-toggle input {
  width: auto;
  margin-top: 3px;
}

.active-toggle div {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.active-toggle strong {
  font-size: 14px;
}

.active-toggle span {
  font-size: 12px;
  color: var(--text-muted);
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
