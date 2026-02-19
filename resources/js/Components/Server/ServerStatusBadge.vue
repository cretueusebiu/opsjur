<script setup lang="ts">
import type { Server } from '@/types'
import { Badge } from '@/Components/ui/badge'
import { useServer } from '@/Composables/useServer'

const props = defineProps<{
  status: Server['status']
}>()

const { statusVariant, statusLabel } = useServer()
</script>

<template>
  <Badge :variant="statusVariant(props.status)">
    <span class="mr-1.5 inline-block h-2 w-2 rounded-full" :class="{
      'bg-green-400': props.status === 'online',
      'bg-yellow-400': props.status === 'warning',
      'bg-red-400': props.status === 'critical',
      'bg-gray-400': props.status === 'offline',
    }" />
    {{ statusLabel(props.status) }}
  </Badge>
</template>
