<script setup lang="ts">
import type { Analysis, Server } from '@/types'
import LatestAnalysis from '@/Components/Dashboard/LatestAnalysis.vue'
import HealthOverview from '@/Components/Dashboard/HealthOverview.vue'
import ServerCard from '@/Components/Server/ServerCard.vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { Plus, Server as ServerIcon } from 'lucide-vue-next'

defineProps<{
  servers: (Server & { reports_count: number; latest_report: any })[]
  latestAnalysis: Analysis | null
}>()
</script>

<template>
  <Head title="Dashboard" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-xl font-semibold leading-tight text-gray-800">
        Dashboard
      </h2>
    </template>

    <div class="py-12">
      <div class="mx-auto max-w-7xl sm:px-6 lg:px-8 space-y-8">
        <!-- Health Overview -->
        <HealthOverview :servers="servers" />

        <!-- Latest Analysis -->
        <LatestAnalysis :analysis="latestAnalysis" />

        <!-- Server Grid -->
        <div>
          <div class="mb-3 flex items-center justify-between">
            <h3 class="text-lg font-semibold">
              Your Servers
            </h3>
            <Link
              :href="route('servers.create')"
              class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
            >
              <Plus class="h-4 w-4" />
              Add Server
            </Link>
          </div>

          <div v-if="servers.length > 0" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <ServerCard
              v-for="server in servers"
              :key="server.id"
              :server="server"
            />
          </div>

          <div v-else class="rounded-lg border border-dashed p-12 text-center">
            <ServerIcon class="mx-auto h-12 w-12 text-muted-foreground" />
            <h3 class="mt-4 text-lg font-medium">
              No servers yet
            </h3>
            <p class="mt-2 text-sm text-muted-foreground">
              Add your first server to start monitoring.
            </p>
            <Link
              :href="route('servers.create')"
              class="mt-4 inline-flex items-center gap-1 rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground hover:bg-primary/90"
            >
              <Plus class="h-4 w-4" />
              Add Server
            </Link>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
