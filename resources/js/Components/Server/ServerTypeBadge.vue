<script setup lang="ts">
import type { Server } from '@/types'
import { Badge } from '@/Components/ui/badge'
import { useServer } from '@/Composables/useServer'
import { Database, Globe, Hammer, Server as ServerIcon } from 'lucide-vue-next'

const props = defineProps<{
  type: Server['type']
}>()

const { typeLabel } = useServer()

const icons: Record<Server['type'], any> = {
  web: Globe,
  db: Database,
  worker: Hammer,
  custom: ServerIcon,
}
</script>

<template>
  <Badge variant="outline">
    <component :is="icons[props.type]" class="mr-1 h-3 w-3" />
    {{ typeLabel(props.type) }}
  </Badge>
</template>
