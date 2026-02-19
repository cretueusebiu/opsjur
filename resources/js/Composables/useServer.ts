import type { Server } from '@/types'

export function useServer() {
  function statusColor(status: Server['status']): string {
    const colors: Record<Server['status'], string> = {
      online: 'bg-green-500',
      warning: 'bg-yellow-500',
      critical: 'bg-red-500',
      offline: 'bg-gray-400',
    }
    return colors[status]
  }

  function statusVariant(status: Server['status']): 'default' | 'secondary' | 'destructive' | 'outline' {
    const variants: Record<Server['status'], 'default' | 'secondary' | 'destructive' | 'outline'> = {
      online: 'default',
      warning: 'secondary',
      critical: 'destructive',
      offline: 'outline',
    }
    return variants[status]
  }

  function statusLabel(status: Server['status']): string {
    const labels: Record<Server['status'], string> = {
      online: 'Online',
      warning: 'Warning',
      critical: 'Critical',
      offline: 'Offline',
    }
    return labels[status]
  }

  function typeLabel(type: Server['type']): string {
    const labels: Record<Server['type'], string> = {
      web: 'Web',
      db: 'Database',
      worker: 'Worker',
      custom: 'Custom',
    }
    return labels[type]
  }

  function timeAgo(dateString: string | null): string {
    if (!dateString)
      return 'Never'
    const date = new Date(dateString)
    const now = new Date()
    const seconds = Math.floor((now.getTime() - date.getTime()) / 1000)

    if (seconds < 60)
      return 'Just now'
    if (seconds < 3600)
      return `${Math.floor(seconds / 60)}m ago`
    if (seconds < 86400)
      return `${Math.floor(seconds / 3600)}h ago`
    return `${Math.floor(seconds / 86400)}d ago`
  }

  return {
    statusColor,
    statusVariant,
    statusLabel,
    typeLabel,
    timeAgo,
  }
}
