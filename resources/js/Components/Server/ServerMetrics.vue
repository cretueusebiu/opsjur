<script setup lang="ts">
import type { AgentReport } from '@/types'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { Cpu, HardDrive, MemoryStick } from 'lucide-vue-next'

const props = defineProps<{
  report: AgentReport | null
}>()

function getMetric(path: string): number | null {
  if (!props.report?.data) return null
  const parts = path.split('.')
  let value: any = props.report.data
  for (const part of parts) {
    value = value?.[part]
    if (value === undefined) return null
  }
  return typeof value === 'number' ? value : null
}

function progressColor(value: number): string {
  if (value >= 95) return 'bg-red-500'
  if (value >= 80) return 'bg-yellow-500'
  return 'bg-green-500'
}
</script>

<template>
  <div v-if="report" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
    <!-- Disk -->
    <Card>
      <CardHeader class="pb-2">
        <CardTitle class="flex items-center gap-2 text-sm font-medium text-muted-foreground">
          <HardDrive class="h-4 w-4" />
          Disk Usage
        </CardTitle>
      </CardHeader>
      <CardContent>
        <div v-if="getMetric('base.disk_usage_percent') !== null" class="space-y-2">
          <div class="text-2xl font-bold">
            {{ getMetric('base.disk_usage_percent') }}%
          </div>
          <div class="h-2 w-full rounded-full bg-muted">
            <div
              class="h-2 rounded-full transition-all"
              :class="progressColor(getMetric('base.disk_usage_percent')!)"
              :style="{ width: `${Math.min(getMetric('base.disk_usage_percent')!, 100)}%` }"
            />
          </div>
        </div>
        <span v-else class="text-sm text-muted-foreground">N/A</span>
      </CardContent>
    </Card>

    <!-- Memory -->
    <Card>
      <CardHeader class="pb-2">
        <CardTitle class="flex items-center gap-2 text-sm font-medium text-muted-foreground">
          <MemoryStick class="h-4 w-4" />
          Memory Usage
        </CardTitle>
      </CardHeader>
      <CardContent>
        <div v-if="getMetric('base.memory_usage_percent') !== null" class="space-y-2">
          <div class="text-2xl font-bold">
            {{ getMetric('base.memory_usage_percent') }}%
          </div>
          <div class="h-2 w-full rounded-full bg-muted">
            <div
              class="h-2 rounded-full transition-all"
              :class="progressColor(getMetric('base.memory_usage_percent')!)"
              :style="{ width: `${Math.min(getMetric('base.memory_usage_percent')!, 100)}%` }"
            />
          </div>
        </div>
        <span v-else class="text-sm text-muted-foreground">N/A</span>
      </CardContent>
    </Card>

    <!-- CPU -->
    <Card>
      <CardHeader class="pb-2">
        <CardTitle class="flex items-center gap-2 text-sm font-medium text-muted-foreground">
          <Cpu class="h-4 w-4" />
          CPU Usage
        </CardTitle>
      </CardHeader>
      <CardContent>
        <div v-if="getMetric('base.cpu_usage_percent') !== null" class="space-y-2">
          <div class="text-2xl font-bold">
            {{ getMetric('base.cpu_usage_percent') }}%
          </div>
          <div class="h-2 w-full rounded-full bg-muted">
            <div
              class="h-2 rounded-full transition-all"
              :class="progressColor(getMetric('base.cpu_usage_percent')!)"
              :style="{ width: `${Math.min(getMetric('base.cpu_usage_percent')!, 100)}%` }"
            />
          </div>
        </div>
        <span v-else class="text-sm text-muted-foreground">N/A</span>
      </CardContent>
    </Card>
  </div>

  <div v-else class="rounded-lg border border-dashed p-6 text-center">
    <p class="text-sm text-muted-foreground">
      No report data available yet.
    </p>
  </div>
</template>
