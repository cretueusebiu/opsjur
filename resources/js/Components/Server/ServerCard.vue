<script setup lang="ts">
import type { Server } from '@/types'
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/ui/card'
import { useServer } from '@/Composables/useServer'
import { Link } from '@inertiajs/vue3'
import { Clock, Wifi } from 'lucide-vue-next'
import ServerStatusBadge from './ServerStatusBadge.vue'
import ServerTypeBadge from './ServerTypeBadge.vue'

const props = defineProps<{
  server: Server
}>()

const { timeAgo } = useServer()
</script>

<template>
  <Link :href="route('servers.show', props.server.id)">
    <Card class="transition-shadow hover:shadow-md">
      <CardHeader class="flex flex-row items-center justify-between pb-2">
        <CardTitle class="text-base font-medium">
          {{ props.server.name }}
        </CardTitle>
        <ServerStatusBadge :status="props.server.status" />
      </CardHeader>
      <CardContent>
        <div class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
          <ServerTypeBadge :type="props.server.type" />
          <span v-if="props.server.ip_address">{{ props.server.ip_address }}</span>
        </div>
        <div class="mt-3 flex items-center gap-4 text-xs text-muted-foreground">
          <span class="flex items-center gap-1">
            <Clock class="h-3 w-3" />
            {{ timeAgo(props.server.last_report_at) }}
          </span>
          <span v-if="props.server.reports_count" class="flex items-center gap-1">
            <Wifi class="h-3 w-3" />
            {{ props.server.reports_count }} reports
          </span>
        </div>
      </CardContent>
    </Card>
  </Link>
</template>
