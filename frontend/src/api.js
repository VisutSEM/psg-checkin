const API_ORIGIN = (import.meta.env.VITE_API_URL || '').replace(/\/$/, '')

export function assetUrl(path) {
  if (!path) return null
  if (/^https?:\/\//i.test(path)) return path
  return `${API_ORIGIN}${path}`
}

export async function api(path, { method = 'GET', body, headers = {} } = {}) {
  const token = localStorage.getItem('token')
  const isForm = typeof FormData !== 'undefined' && body instanceof FormData
  const res = await fetch(`${API_ORIGIN}/api${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(!isForm && { 'Content-Type': 'application/json' }),
      ...(token && { Authorization: `Bearer ${token}` }),
      ...headers,
    },
    body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
  })
  const data = res.status === 204 ? null : await res.json().catch(() => null)
  if (!res.ok) {
    if (res.status === 401) {
      localStorage.removeItem('token')
      location.assign('/login')
    }
    const fallback = res.status === 403 ? 'Access denied — check permissions or kiosk key' : 'Request failed'
    throw new Error(data?.message || fallback)
  }
  return data
}
