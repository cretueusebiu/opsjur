<script setup lang="ts">
import type { Server } from '@/types'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { computed } from 'vue'

const props = defineProps<{
  servers: Server[]
}>()

const stats = computed(() => ({
  total: props.servers.length,
  online: props.servers.filter(s => s.status === 'online').length,
  warning: props.servers.filter(s => s.status === 'warning').length,
  critical: props.servers.filter(s => s.status === 'critical').length,
  offline: props.servers.filter(s => s.status === 'offline').length,
}))
</script>

<template>
  <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <Card>
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
        <CardTitle class="text-sm font-medium">
          Total Servers
        </CardTitle>
      </CardHeader>
      <CardContent>
        <div class="text-2xl font-bold">
          {{ stats.total }}
        </div>
      </CardContent>
    </Card>
    <Card>
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
        <CardTitle class="text-sm font-medium">
          Online
        </CardTitle>
        <span class="h-2 w-2 rounded-full bg-green-500" />
      </CardHeader>
      <CardContent>
        <div class="text-2xl font-bold text-green-600">
          {{ stats.online }}
        </div>
      </CardContent>
    </Card>
    <Card>
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
        <CardTitle class="text-sm font-medium">
          Warning
        </CardTitle>
        <span class="h-2 w-2 rounded-full bg-yellow-500" />
      </CardHeader>
      <CardContent>
        <div class="text-2xl font-bold text-yellow-600">
          {{ stats.warning }}
        </div>
      </CardContent>
    </Card>
    <Card>
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
        <CardTitle class="text-sm font-medium">
          Critical
        </CardTitle>
        <span class="h-2 w-2 rounded-full bg-red-500" />
      </CardHeader>
      <CardContent>
        <div class="text-2xl font-bold text-red-600">
          {{ stats.critical }}
        </div>
      </CardContent>
    </Card>
  </div>
</template>
