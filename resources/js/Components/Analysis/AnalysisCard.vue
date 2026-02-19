<script setup lang="ts">
import type { Analysis } from '@/types'
import { Badge } from '@/Components/ui/badge'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Link } from '@inertiajs/vue3'
import { AlertTriangle, FileText, Info, ShieldAlert } from 'lucide-vue-next'

const props = defineProps<{
  analysis: Analysis
}>()

function severityVariant(severity: Analysis['severity']): 'default' | 'secondary' | 'destructive' {
  const map: Record<Analysis['severity'], 'default' | 'secondary' | 'destructive'> = {
    info: 'default',
    warning: 'secondary',
    critical: 'destructive',
  }
  return map[severity]
}

function severityLabel(severity: Analysis['severity']): string {
  return severity.charAt(0).toUpperCase() + severity.slice(1)
}

function typeLabel(type: Analysis['type']): string {
  return type === 'daily_digest' ? 'Daily Digest' : 'Anomaly Alert'
}

function formatDate(dateString: string): string {
  return new Date(dateString).toLocaleDateString('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

function preview(text: string): string {
  // Strip the SEVERITY line and get first 200 chars
  const lines = text.split('\n').filter(l => !l.startsWith('SEVERITY:'))
  return lines.join(' ').trim().substring(0, 200) + (lines.join(' ').length > 200 ? '...' : '')
}
</script>

<template>
  <Link :href="route('analyses.show', analysis.id)">
    <Card class="transition-colors hover:border-foreground/20">
      <CardHeader class="pb-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <component
              :is="analysis.type === 'daily_digest' ? FileText : ShieldAlert"
              class="h-4 w-4 text-muted-foreground"
            />
            <CardTitle class="text-sm font-medium">
              {{ typeLabel(analysis.type) }}
            </CardTitle>
          </div>
          <Badge :variant="severityVariant(analysis.severity)">
            <component
              :is="analysis.severity === 'critical' ? AlertTriangle : Info"
              class="mr-1 h-3 w-3"
            />
            {{ severityLabel(analysis.severity) }}
          </Badge>
        </div>
      </CardHeader>
      <CardContent>
        <p class="text-sm text-muted-foreground line-clamp-3">
          {{ preview(analysis.result) }}
        </p>
        <p class="mt-2 text-xs text-muted-foreground">
          {{ formatDate(analysis.created_at) }}
        </p>
      </CardContent>
    </Card>
  </Link>
</template>
