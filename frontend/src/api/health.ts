export interface HealthResponse {
  application: string
  status: 'operational' | 'degraded'
  services: {
    api: boolean
    database: boolean
  }
  timestamp: string
}

export async function fetchHealth(): Promise<HealthResponse> {
  const response = await fetch('/api/health', {
    headers: {
      Accept: 'application/json',
    },
    cache: 'no-store',
    signal: AbortSignal.timeout(5000),
  })

  if (!response.ok && response.status !== 503) {
    throw new Error('Le serveur est indisponible.')
  }

  return response.json()
}
