export interface User {
    id: number
    name: string
    email: string
    email_verified_at?: string
    notification_preferences?: {
        email_notifications?: boolean
        slack_webhook_url?: string
    }
}

export interface Server {
    id: number
    name: string
    hostname: string | null
    ip_address: string | null
    type: 'web' | 'db' | 'worker' | 'custom'
    status: 'online' | 'warning' | 'critical' | 'offline'
    agent_version: string | null
    modules: string[]
    report_frequency: number
    last_report_at: string | null
    registered_at: string | null
    created_at: string
    reports_count?: number
    latest_report?: AgentReport
}

export interface AgentReport {
    id: number
    server_id: number
    data: Record<string, any>
    reported_at: string
    created_at: string
}

export interface Analysis {
    id: number
    type: 'daily_digest' | 'anomaly_alert'
    input_summary: string
    result: string
    severity: 'info' | 'warning' | 'critical'
    servers: number[]
    created_at: string
}

export type PageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & {
    auth: {
        user: User
    }
    flash?: {
        success?: string
        error?: string
        api_key?: string
    }
}
