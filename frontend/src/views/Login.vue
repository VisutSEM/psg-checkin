<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { clearSession } from '../session'

const router = useRouter()
const loginId = ref('')
const password = ref('')
const showPassword = ref(false)
const loading = ref(false)
const error = ref('')

async function login() {
  if (loading.value) return
  error.value = ''
  loading.value = true
  try {
    const { token, role } = await api('/login', {
      method: 'POST',
      body: { login: loginId.value.trim(), password: password.value },
    })
    localStorage.setItem('token', token)
    clearSession()
    router.push(role === 'staff' ? '/' : '/admin')
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="mobile-shell login-shell">
    <div class="mobile-inner login-wrap">
      <div class="brand-header">
        <div class="brand-mark" aria-hidden="true">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <path d="M14 14h3v3h-3zM18 18h3v3h-3zM14 20h2M20 14v2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
        <h1>PSG-Checkin</h1>
        <p>Branch Attendance &amp; Shift Verification</p>
      </div>

      <section class="card login-card">
        <div class="card-head">
          <h2>Sign In</h2>
          <p>Use your company email or phone number and password.</p>
        </div>

        <form class="login-form" @submit.prevent="login">
          <div class="field">
            <label for="login-id">Email or Phone number</label>
            <input
              id="login-id"
              v-model="loginId"
              type="text"
              autocomplete="username"
              placeholder="name@company.com or 012345678"
              required
            />
          </div>

          <div class="field">
            <label for="password">Password</label>
            <div class="password-wrap">
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                placeholder="Enter your password"
                required
              />
              <button
                type="button"
                class="toggle-pw"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                @click="showPassword = !showPassword"
              >
                {{ showPassword ? 'Hide' : 'Show' }}
              </button>
            </div>
          </div>

          <div v-if="error" class="alert alert-error" role="alert">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <circle cx="12" cy="12" r="10" />
              <line x1="12" y1="8" x2="12" y2="12" />
              <line x1="12" y1="16" x2="12.01" y2="16" />
            </svg>
            <span>{{ error }}</span>
          </div>

          <button class="btn btn-primary" type="submit" :disabled="loading">
            <span v-if="loading" class="spinner" aria-hidden="true"></span>
            <span>{{ loading ? 'Signing in...' : 'Log in' }}</span>
          </button>
        </form>
      </section>

      <p class="login-foot">
        <span class="dot" aria-hidden="true"></span>
        QR + GPS verified attendance
      </p>
    </div>
  </div>
</template>

<style scoped>
.login-shell {
  justify-content: center;
}

.login-wrap {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.brand-header {
  text-align: center;
}

.brand-mark {
  width: 52px;
  height: 52px;
  margin: 0 auto 12px;
  border-radius: 14px;
  background: linear-gradient(135deg, #1d4ed8, #1e40af);
  color: #ffffff;
  display: grid;
  place-items: center;
  box-shadow: 0 10px 22px -8px rgba(29, 78, 216, 0.55);
}

.brand-header h1 {
  margin: 0;
  font-size: 24px;
  font-weight: 700;
  letter-spacing: -0.02em;
}

.brand-header p {
  margin: 4px 0 0;
  font-size: 14px;
  color: var(--text-muted);
}

.login-card {
  padding: 24px;
}

.card-head {
  margin-bottom: 18px;
}

.card-head h2 {
  margin: 0;
  font-size: 18px;
  font-weight: 600;
}

.card-head p {
  margin: 4px 0 0;
  font-size: 13px;
  color: var(--text-muted);
}

.login-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  text-align: left;
}

.field label {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-secondary);
}

.field input {
  width: 100%;
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--surface-subtle);
  color: var(--text);
  font-size: 15px;
  outline: none;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.field input:focus {
  background: var(--surface);
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.14);
}

.password-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.password-wrap input {
  padding-right: 64px;
}

.toggle-pw {
  position: absolute;
  right: 8px;
  padding: 6px 10px;
  border: none;
  background: transparent;
  color: var(--text-muted);
  font-size: 12px;
  font-weight: 600;
  border-radius: 8px;
  cursor: pointer;
}

.toggle-pw:hover {
  color: var(--text);
  background: var(--border);
}

.login-foot {
  margin: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 12px;
  color: var(--text-muted);
}

.dot {
  width: 6px;
  height: 6px;
  border-radius: 999px;
  background: #10b981;
}
</style>
