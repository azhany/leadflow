import type {
  ActionResult,
  ConversationDetail,
  HandoffSummary,
  SessionResponse,
} from './types'

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    public readonly currentVersion?: number | null,
  ) {
    super(code)
    this.name = 'ApiError'
  }
}

let csrfToken = ''

export function setCsrfToken(token: string): void {
  csrfToken = token
}

export async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers ?? {})
  headers.set('Accept', 'application/json')

  if (options.method && options.method !== 'GET') {
    headers.set('Content-Type', 'application/json')
    if (csrfToken && options.credentials !== 'omit') {
      headers.set('X-CSRF-TOKEN', csrfToken)
    }
  }

  const response = await fetch(path, {
    credentials: 'same-origin',
    ...options,
    headers,
  })

  const text = await response.text()
  const body = text ? (JSON.parse(text) as Record<string, unknown>) : {}

  if (!response.ok) {
    throw new ApiError(
      response.status,
      String(body.error ?? body.result ?? 'request_failed'),
      typeof body.current_version === 'number' ? body.current_version : null,
    )
  }

  return body as T
}

export async function fetchSession(): Promise<SessionResponse> {
  const session = await request<SessionResponse>('/sales/api/session')
  setCsrfToken(session.csrf_token)
  return session
}

export async function login(email: string, password: string): Promise<SessionResponse> {
  const session = await request<SessionResponse>('/sales/api/login', {
    method: 'POST',
    body: JSON.stringify({ email, password }),
  })
  setCsrfToken(session.csrf_token)
  return session
}

export async function logout(): Promise<void> {
  try {
    await request('/sales/api/logout', { method: 'POST' })
  } finally {
    setCsrfToken('')
  }
}

export async function listHandoffs(status = ''): Promise<HandoffSummary[]> {
  const query = status ? `?status=${encodeURIComponent(status)}` : ''
  const body = await request<{ handoffs: HandoffSummary[] }>(`/sales/api/handoffs${query}`)
  return body.handoffs
}

export async function getConversation(id: string): Promise<ConversationDetail> {
  return request<ConversationDetail>(`/sales/api/conversations/${encodeURIComponent(id)}`)
}

export async function claimHandoff(
  handoffId: string,
  expectedVersion: number,
): Promise<ActionResult> {
  return request<ActionResult>(`/sales/api/handoffs/${encodeURIComponent(handoffId)}/claim`, {
    method: 'POST',
    body: JSON.stringify({ expected_conversation_version: expectedVersion }),
  })
}

export async function closeHandoff(
  handoffId: string,
  expectedVersion: number,
): Promise<ActionResult> {
  return request<ActionResult>(`/sales/api/handoffs/${encodeURIComponent(handoffId)}/close`, {
    method: 'POST',
    body: JSON.stringify({ expected_conversation_version: expectedVersion }),
  })
}
