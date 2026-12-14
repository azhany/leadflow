export interface SessionUser {
  id: number
  name: string
  email?: string
  role: string
}

export interface SessionResponse {
  authenticated: boolean
  user: SessionUser | null
  csrf_token: string
}

export interface HandoffSummary {
  id: string
  conversation_id: string
  reason: string
  status: string
  created_at: string | null
  claimed_at: string | null
  claimed_by: string | null
  customer_ref: string
  conversation_status: string
  ownership: string
  summary: string
}

export interface TranscriptMessage {
  id: string
  direction: 'inbound' | 'outbound'
  body: string
  received_at: string | null
  source_event_id: string | null
}

export interface ConversationDetail {
  conversation: {
    id: string
    customer_ref: string
    channel: string
    status: string
    owner: string
    version: number
    updated_at: string | null
  }
  handoff: {
    id: string
    reason: string
    status: string
    summary: string
    suggested_next_action: string
    created_at: string | null
    claimed_by: string | null
    claimed_at: string | null
    closed_at: string | null
  } | null
  can_reply: boolean
  deliveries: { message_id: string; status: string; body: string; type: string }[]
  transcript: TranscriptMessage[]
}

export interface ActionResult {
  result: string
  version?: number | null
  current_version?: number | null
}
