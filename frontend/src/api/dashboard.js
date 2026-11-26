import api from './http'

// Request Dashboard can be started by the router while it checks the session.
// The protected endpoint still validates the session with auth:sanctum.
const preloadedRequests = new Map()

function requestDashboard(chartPeriod = '7d') {
  return api.get('/api/dashboard', {
    params: { chart_period: chartPeriod },
  }).then((response) => response.data)
}

export function preloadDashboard(chartPeriod = '7d') {
  const existingRequest = preloadedRequests.get(chartPeriod)
  if (existingRequest) return existingRequest

  const request = requestDashboard(chartPeriod)

  // The router may redirect to Login before the component consumes this promise.
  // Attach a handler now to prevent an unhandled-rejection warning; the original
  // promise remains rejected for loadDashboard() to handle in the component.
  request.catch(() => {})

  preloadedRequests.set(chartPeriod, request)
  return request
}

export function clearPreloadedDashboard(chartPeriod = '7d') {
  preloadedRequests.delete(chartPeriod)
}

export function loadDashboard(chartPeriod = '7d') {
  const preloadedRequest = preloadedRequests.get(chartPeriod)

  if (preloadedRequest) {
    preloadedRequests.delete(chartPeriod)
    return preloadedRequest
  }

  return requestDashboard(chartPeriod)
}

// Kept as a force-refresh function for any existing callers.
export function refreshDashboard(chartPeriod = '7d') {
  return requestDashboard(chartPeriod)
}
