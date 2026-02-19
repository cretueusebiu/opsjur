<script setup lang="ts">
import { Button } from '@/Components/ui/button'
import { useClipboard } from '@vueuse/core'
import { Check, Copy, Terminal } from 'lucide-vue-next'
import { ref } from 'vue'
import { toast } from 'vue-sonner'

const props = defineProps<{
  serverId: number
}>()

const expanded = ref(false)
const { copy, copied } = useClipboard()

function getOrigin(): string {
  return typeof window !== 'undefined' ? window.location.origin : ''
}

function copyCommand() {
  const command = `curl -sf ${getOrigin()}/api/agent/bootstrap -H "Authorization: Bearer YOUR_API_KEY" | sudo bash`
  copy(command)
  toast.success('Bootstrap command copied')
}
</script>

<template>
  <div>
    <button
      class="flex w-full items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground"
      @click="expanded = !expanded"
    >
      <Terminal class="h-4 w-4" />
      Bootstrap Command
      <span class="ml-auto text-xs">{{ expanded ? 'Hide' : 'Show' }}</span>
    </button>
    <div v-if="expanded" class="mt-2">
      <div class="relative rounded-md bg-muted p-4">
        <pre class="overflow-x-auto text-xs"><code>curl -sf {{ getOrigin() }}/api/agent/bootstrap \
  -H "Authorization: Bearer YOUR_API_KEY" | sudo bash</code></pre>
        <Button
          variant="ghost"
          size="sm"
          class="absolute right-2 top-2"
          @click="copyCommand"
        >
          <Check v-if="copied" class="h-4 w-4" />
          <Copy v-else class="h-4 w-4" />
        </Button>
      </div>
      <p class="mt-1 text-xs text-muted-foreground">
        Replace YOUR_API_KEY with the key shown above.
      </p>
    </div>
  </div>
</template>
