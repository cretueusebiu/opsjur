<script setup lang="ts">
import type { AgentReport, Server } from '@/types'
import ApiKeyDisplay from '@/Components/Server/ApiKeyDisplay.vue'
import BootstrapCommand from '@/Components/Server/BootstrapCommand.vue'
import ServerStatusBadge from '@/Components/Server/ServerStatusBadge.vue'
import ServerTypeBadge from '@/Components/Server/ServerTypeBadge.vue'
import { Badge } from '@/Components/ui/badge'
import { Button } from '@/Components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/Components/ui/card'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/Components/ui/dialog'
import { Separator } from '@/Components/ui/separator'
import { useServer } from '@/Composables/useServer'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, router } from '@inertiajs/vue3'
import { Clock, KeyRound, Trash2 } from 'lucide-vue-next'
import { ref } from 'vue'

const props = defineProps<{
  server: Server
  reports: AgentReport[]
  apiKey?: string | null
}>()

const { timeAgo } = useServer()
const showDeleteDialog = ref(false)
const showRevokeDialog = ref(false)

function deleteServer() {
  router.delete(route('servers.destroy', props.server.id))
}

function revokeKey() {
  router.post(route('servers.revoke-key', props.server.id))
  showRevokeDialog.value = false
}
</script>

<template>
  <Head :title="server.name" />
  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
          <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ server.name }}
          </h2>
          <ServerStatusBadge :status="server.status" />
          <ServerTypeBadge :type="server.type" />
        </div>
      </div>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-4xl space-y-6 sm:px-6 lg:px-8">
        <ApiKeyDisplay v-if="apiKey" :api-key="apiKey" />

        <Card>
          <CardHeader>
            <CardTitle>Server Details</CardTitle>
          </CardHeader>
          <CardContent>
            <dl class="grid gap-4 sm:grid-cols-2">
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  Hostname
                </dt>
                <dd>{{ server.hostname || '—' }}</dd>
              </div>
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  IP Address
                </dt>
                <dd>{{ server.ip_address || '—' }}</dd>
              </div>
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  Agent Version
                </dt>
                <dd>{{ server.agent_version || 'Not registered' }}</dd>
              </div>
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  Report Frequency
                </dt>
                <dd>Every {{ server.report_frequency }} min</dd>
              </div>
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  Last Report
                </dt>
                <dd class="flex items-center gap-1">
                  <Clock class="h-3 w-3" />
                  {{ timeAgo(server.last_report_at) }}
                </dd>
              </div>
              <div>
                <dt class="text-sm font-medium text-muted-foreground">
                  Modules
                </dt>
                <dd class="flex flex-wrap gap-1">
                  <Badge v-for="mod in (server.modules || [])" :key="mod" variant="outline" class="text-xs">
                    {{ mod }}
                  </Badge>
                </dd>
              </div>
            </dl>
          </CardContent>
        </Card>

        <Card>
          <CardContent class="pt-6">
            <BootstrapCommand :server-id="server.id" />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Recent Reports</CardTitle>
            <CardDescription>Last {{ reports.length }} reports from this server</CardDescription>
          </CardHeader>
          <CardContent>
            <div v-if="reports.length > 0" class="space-y-3">
              <div v-for="report in reports" :key="report.id" class="rounded-md border p-3 text-sm">
                <div class="flex items-center justify-between">
                  <span class="text-muted-foreground">{{ new Date(report.reported_at).toLocaleString() }}</span>
                </div>
                <div v-if="report.data?.base" class="mt-2 grid grid-cols-3 gap-2 text-xs">
                  <div><span class="text-muted-foreground">Disk:</span> {{ report.data.base.disk_usage_percent }}%</div>
                  <div><span class="text-muted-foreground">Memory:</span> {{ report.data.base.memory_usage_percent }}%</div>
                  <div><span class="text-muted-foreground">CPU:</span> {{ report.data.base.cpu_usage_percent }}%</div>
                </div>
              </div>
            </div>
            <p v-else class="text-sm text-muted-foreground">
              No reports yet. Install the agent to start monitoring.
            </p>
          </CardContent>
        </Card>

        <Separator />

        <Card class="border-destructive/50">
          <CardHeader>
            <CardTitle class="text-destructive">
              Danger Zone
            </CardTitle>
          </CardHeader>
          <CardContent class="flex flex-wrap gap-4">
            <Dialog v-model:open="showRevokeDialog">
              <DialogTrigger as-child>
                <Button variant="outline">
                  <KeyRound class="mr-2 h-4 w-4" />
                  Revoke API Key
                </Button>
              </DialogTrigger>
              <DialogContent>
                <DialogHeader>
                  <DialogTitle>Revoke API Key</DialogTitle>
                  <DialogDescription>
                    This will generate a new key and immediately disconnect the agent.
                  </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                  <Button variant="outline" @click="showRevokeDialog = false">
                    Cancel
                  </Button>
                  <Button variant="destructive" @click="revokeKey">
                    Revoke Key
                  </Button>
                </DialogFooter>
              </DialogContent>
            </Dialog>

            <Dialog v-model:open="showDeleteDialog">
              <DialogTrigger as-child>
                <Button variant="destructive">
                  <Trash2 class="mr-2 h-4 w-4" />
                  Delete Server
                </Button>
              </DialogTrigger>
              <DialogContent>
                <DialogHeader>
                  <DialogTitle>Delete Server</DialogTitle>
                  <DialogDescription>
                    Are you sure? This will remove {{ server.name }} and all its report history.
                  </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                  <Button variant="outline" @click="showDeleteDialog = false">
                    Cancel
                  </Button>
                  <Button variant="destructive" @click="deleteServer">
                    Delete
                  </Button>
                </DialogFooter>
              </DialogContent>
            </Dialog>
          </CardContent>
        </Card>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
