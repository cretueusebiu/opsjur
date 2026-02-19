<script setup lang="ts">
import type { Analysis } from '@/types'
import AnalysisResult from '@/Components/Analysis/AnalysisResult.vue'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Separator } from '@/Components/ui/separator'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { AlertTriangle, ArrowLeft, FileText, Info, ShieldAlert } from 'lucide-vue-next'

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
    weekday: 'long',
    month: 'long',
    day: 'numeric',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}
</script>

<template>
  <Head :title="`Analysis — ${typeLabel(analysis.type)}`" />

  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center gap-4">
        <Link :href="route('analyses.index')">
          <Button variant="ghost" size="icon">
            <ArrowLeft class="h-4 w-4" />
          </Button>
        </Link>
        <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-200">
          Analysis Details
        </h2>
      </div>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
        <Card>
          <CardHeader>
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-3">
                <component
                  :is="analysis.type === 'daily_digest' ? FileText : ShieldAlert"
                  class="h-5 w-5 text-muted-foreground"
                />
                <div>
                  <CardTitle>{{ typeLabel(analysis.type) }}</CardTitle>
                  <p class="text-sm text-muted-foreground">
                    {{ formatDate(analysis.created_at) }}
                  </p>
                </div>
              </div>
              <Badge :variant="severityVariant(analysis.severity)" class="text-sm">
                <component
                  :is="analysis.severity === 'critical' ? AlertTriangle : Info"
                  class="mr-1 h-3.5 w-3.5"
                />
                {{ severityLabel(analysis.severity) }}
              </Badge>
            </div>
          </CardHeader>

          <Separator />

          <CardContent class="pt-6">
            <AnalysisResult :analysis="analysis" />
          </CardContent>
        </Card>

        <!-- Input Summary -->
        <Card v-if="analysis.input_summary" class="mt-6">
          <CardHeader>
            <CardTitle class="text-sm font-medium text-muted-foreground">
              Input Data Summary
            </CardTitle>
          </CardHeader>
          <CardContent>
            <pre class="max-h-96 overflow-auto whitespace-pre-wrap rounded-md bg-muted p-4 text-xs">{{ analysis.input_summary }}</pre>
          </CardContent>
        </Card>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
