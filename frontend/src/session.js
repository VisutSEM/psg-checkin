import { reactive } from 'vue'
import { api } from './api'

export const session = reactive({
  user: null,
  loaded: false,
  loading: null,
})

export function setSession(user) {
  session.user = user
  session.loaded = true
}

export function clearSession() {
  session.user = null
  session.loaded = false
  session.loading = null
}

export function loadSession(force = false) {
  if (!localStorage.getItem('token')) {
    clearSession()
    return Promise.resolve(null)
  }
  if (!force && session.loaded) return Promise.resolve(session.user)
  if (!force && session.loading) return session.loading

  const request = api('/me')
    .then((user) => {
      if (localStorage.getItem('token')) setSession(user)
      return user
    })
    .catch((error) => {
      session.user = null
      session.loaded = false
      throw error
    })
    .finally(() => {
      if (session.loading === request) session.loading = null
    })

  session.loading = request
  return request
}
